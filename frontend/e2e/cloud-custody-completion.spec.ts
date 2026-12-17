import { test, expect, type Page } from '@playwright/test'
import { fixtureWorkspace, readApi, writeApi } from './helpers'
import { fixtureCloud } from './cloud-helpers'

async function restrictedCash(page: Page, kind: string, id: number, label: string) {
  await page.goto('/caja')
  await page.getByRole('button', { name: 'Atender cuenta previa', exact: true }).click()
  const dialog = page.getByRole('dialog')
  await dialog.getByLabel('Tipo de obligacion').selectOption(kind)
  await dialog.getByLabel(label, { exact: true }).fill(String(id))
  await dialog.getByRole('button', { name: 'Consultar cuenta', exact: true }).click()
  await expect(dialog.getByText(/Pendiente/)).toBeVisible()
  await dialog.getByLabel('Motivo', { exact: true }).fill('Recibir custodia anterior')
  await dialog.getByLabel('Confirmo el uso exclusivo para esta cuenta.', { exact: true }).check()
  await dialog.getByLabel('Base inicial de caja', { exact: true }).fill('0')
  await dialog.getByRole('button', { name: 'Confirmar apertura', exact: true }).click()
  await expect(page.getByText(/Caja exclusiva del/)).toBeVisible()
  await expect(page.getByRole('button', { name: 'Registrar ingreso', exact: true })).toHaveCount(0)
  return Number(new URL(page.url()).pathname.split('/').at(-1))
}

async function openDeliveryTerminal(page: Page) {
  await Promise.all([
    page.waitForResponse(
      (response) =>
        new URL(response.url()).pathname === '/api/v1/deliveries' && response.status() === 200,
    ),
    page.goto('/terminal/domicilios'),
  ])
}

test('expired commercial access can receive only prior courier funds and collection', async ({
  page,
}) => {
  test.setTimeout(180_000)
  const errors: string[] = []
  page.on('pageerror', (e) => errors.push(e.message))
  await fixtureWorkspace(page, 'Continuidad custodia')
  const register = (
    await readApi<{ data: { id: number; branch_id: number }[] }>(page, 'cash/registers')
  ).data[0]
  const branch = register.branch_id
  const role = (await readApi<{ roles: { id: number; name: string }[] }>(page, 'roles')).roles.find(
    (r) => r.name === 'Repartidor',
  )!
  const courier = (
    await writeApi<{ data: { id: number } }>(page, 'POST', 'employees', {
      idempotency_key: crypto.randomUUID(),
      name: 'Repartidor previo',
      email: `prior-${crypto.randomUUID()}@example.test`,
      role_id: role.id,
      is_active: true,
      branch_ids: [branch],
      password: 'RepartidorSeguro123',
      password_confirmation: 'RepartidorSeguro123',
    })
  ).data
  const cash = (
    await writeApi<{ data: { id: number } }>(page, 'POST', `cash/registers/${register.id}/open`, {
      idempotency_key: crypto.randomUUID(),
      opening_amount: '100',
      currency: 'COP',
    })
  ).data
  await writeApi(page, 'POST', `deliveries/couriers/${courier.id}/cash`, {
    idempotency_key: crypto.randomUUID(),
    branch_id: branch,
    kind: 'advance',
    account_revision: 0,
    expected_balance: '0',
    amount: '100',
    cash_session_id: cash.id,
    cash_revision: 1,
    reason: 'Fondo entregado previamente',
    confirmed_handover: true,
  })
  await writeApi(page, 'POST', `cash/sessions/${cash.id}/close`, {
    idempotency_key: crypto.randomUUID(),
    revision: 2,
    counted_amount: '0',
  })
  const category = await writeApi<{ id: number }>(page, 'POST', 'categories', {
    name: 'Menu',
    color: '#123456',
    is_active: true,
  })
  const product = (
    await writeApi<{ data: { id: number } }>(page, 'POST', 'products', {
      name: 'Pizza previa',
      sku: 'PREVIA',
      category_id: category.id,
      sale_price: '100.01',
      currency: 'COP',
      is_active: true,
      is_available: true,
    })
  ).data
  await writeApi(page, 'PUT', 'sales/settings', {
    revision: 1,
    confirmed: true,
    tax_mode: 'none',
    tax_name: 'Sin impuesto',
    tax_rate: '0',
  })
  const order = (
    await writeApi<{ data: { id: number } }>(page, 'POST', 'orders', {
      idempotency_key: crypto.randomUUID(),
      branch_id: branch,
      channel: 'delivery',
      currency: 'COP',
      delivery: {
        recipient_name: 'Cliente previo',
        phone: '3001234567',
        address: 'Calle prueba 123',
      },
      items: [
        { product_id: product.id, product_revision: 1, quantity: 1, expected_unit_price: '100.01' },
      ],
    })
  ).data
  for (const [i, status] of ['preparing', 'ready'].entries())
    await writeApi(page, 'POST', `orders/${order.id}/status`, {
      idempotency_key: crypto.randomUUID(),
      revision: i + 1,
      status,
    })
  const delivery = (
    await readApi<{ data: { id: number; order_id: number }[] }>(
      page,
      `deliveries?branch_id=${branch}`,
    )
  ).data.find((d) => d.order_id === order.id)!
  await writeApi(page, 'POST', `deliveries/${delivery.id}/status`, {
    idempotency_key: crypto.randomUUID(),
    revision: 1,
    status: 'assigned',
    courier_id: courier.id,
  })
  await writeApi(page, 'POST', `deliveries/${delivery.id}/status`, {
    idempotency_key: crypto.randomUUID(),
    revision: 2,
    status: 'out_for_delivery',
  })
  const sale = (
    await writeApi<{ data: { id: number } }>(
      page,
      'POST',
      `deliveries/${delivery.id}/collect-courier`,
      {
        idempotency_key: crypto.randomUUID(),
        delivery_revision: 3,
        order_revision: 3,
        settings_revision: 2,
        expected_total: '100.01',
        received_amount: '100.01',
        confirmed_received: true,
        reason: 'Cobro recibido previamente',
      },
    )
  ).data
  const collection = (
    await readApi<{ data: { id: number }[] }>(page, `deliveries/collections?branch_id=${branch}`)
  ).data[0]
  await fixtureCloud((await readApi<{ company: { id: number } }>(page, 'auth/me')).company.id)
  const fundsCash = await restrictedCash(page, 'courier_return', courier.id, 'ID del repartidor')
  await openDeliveryTerminal(page)
  await expect(
    page.getByRole('button', {
      name: `Ver domicilio de Cliente previo, pedido #${order.id}`,
      exact: true,
    }),
  ).toBeVisible()
  await page.getByRole('button', { name: 'Fondos de cambio', exact: true }).click()
  let dialog = page.getByRole('dialog')
  await expect(dialog).toBeVisible()
  await dialog.getByRole('button', { name: /Repartidor previo/ }).click()
  await expect(dialog.getByLabel('Movimiento del fondo')).toHaveValue('return')
  await dialog.getByLabel('Caja que entrega o recibe').selectOption(String(fundsCash))
  await dialog.getByLabel('Importe del fondo').fill('100')
  await dialog.getByLabel('Motivo del traslado').fill('Fondo previo devuelto')
  await dialog.getByLabel('Confirmo que el efectivo se entrega o recibe físicamente').check()
  await dialog.getByRole('button', { name: 'Confirmar traslado de efectivo', exact: true }).click()
  await expect(dialog.getByRole('button', { name: /Repartidor previo/ })).toBeVisible()
  await writeApi(page, 'POST', `cash/sessions/${fundsCash}/close`, {
    idempotency_key: crypto.randomUUID(),
    revision: 2,
    counted_amount: '100',
  })
  const collectionCash = await restrictedCash(
    page,
    'courier_settle',
    collection.id,
    'ID del cobro en reparto',
  )
  await openDeliveryTerminal(page)
  await expect(
    page.getByRole('button', {
      name: `Ver domicilio de Cliente previo, pedido #${order.id}`,
      exact: true,
    }),
  ).toBeVisible()
  await page.getByRole('button', { name: 'Rendir cobros', exact: true }).click()
  dialog = page.getByRole('dialog')
  await dialog.getByRole('button', { name: /Repartidor previo/ }).click()
  await dialog.getByLabel('Caja que recibe la rendición').selectOption(String(collectionCash))
  await dialog.getByLabel('Importe recibido en caja').fill('100.01')
  await dialog.getByLabel('Motivo de la rendición').fill('Cobro previo rendido')
  await dialog.getByLabel('Confirmo que caja recibió físicamente este efectivo').check()
  await page.screenshot({ path: 'test-results/cloud-custody-completion.png' })
  await dialog.getByRole('button', { name: 'Confirmar ingreso a caja', exact: true }).click()
  await expect(dialog.getByRole('button', { name: /Repartidor previo/ })).toBeDisabled()
  const finalSale = await readApi<{ data: { payments: unknown[] } }>(page, `sales/${sale.id}`)
  expect(finalSale.data.payments).toHaveLength(1)
  expect(
    (await readApi<{ data: { expected_amount: string } }>(page, `cash/sessions/${collectionCash}`))
      .data.expected_amount,
  ).toBe('100.0100')
  expect(errors).toEqual([])
})
