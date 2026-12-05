import { test, expect } from '@playwright/test'
import { fixtureWorkspace, readApi, writeApi } from './helpers'

test('Canje en Terminal: descuento real, reintento exacto y reintegro al devolver', async ({
  page,
}) => {
  test.setTimeout(180_000)
  await fixtureWorkspace(page, 'Canje operativo')
  const context = await readApi<{ branches: { id: number }[]; timezone: string }>(
    page,
    'loyalty-policies/context',
  )
  const branch = context.branches[0].id
  const rule = await writeApi<{ data: { effective_at: string } }>(
    page,
    'POST',
    'loyalty-policies',
    {
      idempotency_key: crypto.randomUUID(),
      branch_id: branch,
      revision: 0,
      currency: 'COP',
      expected_timezone: context.timezone,
      is_enabled: true,
      step_amount: '30',
      points_per_step: 2,
      basis: 'product_net_ex_tax',
      rounding: 'floor_steps',
      redemption_enabled: true,
      redemption_points: '2',
      redemption_amount: '10',
      reason: 'Condiciones autorizadas de prueba',
    },
  )
  const customer = await writeApi<{ data: { id: number } }>(page, 'POST', 'customers', {
    idempotency_key: crypto.randomUUID(),
    branch_id: branch,
    name: 'Laura Canje',
    phone: '3001234567',
  })
  const category = await writeApi<{ id: number }>(page, 'POST', 'categories', {
    name: 'Carta',
    color: '#7258df',
    is_active: true,
  })
  const product = await writeApi<{ data: { id: number } }>(page, 'POST', 'products', {
    name: 'Pizza canje',
    sku: 'REDEEM',
    category_id: category.id,
    sale_price: '100',
    currency: 'COP',
    is_active: true,
    is_available: true,
  })
  await writeApi(page, 'PUT', 'sales/settings', {
    revision: 1,
    confirmed: true,
    tax_mode: 'none',
    tax_name: 'Prueba',
    tax_rate: '0',
    tip_enabled: false,
  })
  const registers = await readApi<{ data: { id: number }[] }>(page, 'cash/registers')
  const cash = await writeApi<{ data: { id: number } }>(
    page,
    'POST',
    `cash/registers/${registers.data[0].id}/open`,
    { idempotency_key: crypto.randomUUID(), opening_amount: '100', currency: 'COP' },
  )
  const createOrder = () =>
    writeApi<{ data: { id: number; revision: number } }>(page, 'POST', 'orders', {
      idempotency_key: crypto.randomUUID(),
      branch_id: branch,
      channel: 'takeaway',
      customer_id: customer.data.id,
      customer_revision: 1,
      currency: 'COP',
      items: [
        {
          product_id: product.data.id,
          quantity: 1,
          product_revision: 1,
          expected_unit_price: '100',
        },
      ],
    })
  const seed = await createOrder()
  await page.waitForTimeout(Math.max(0, Date.parse(rule.data.effective_at) - Date.now() + 250))
  await writeApi(page, 'POST', `orders/${seed.data.id}/collect`, {
    idempotency_key: crypto.randomUUID(),
    cash_session_id: cash.data.id,
    cash_revision: 1,
    order_revision: seed.data.revision,
    settings_revision: 2,
    discount_amount: '0',
    expected_total: '100',
    received_amount: '100',
  })
  const order = await createOrder()
  await page.goto('/terminal/recogidas')
  await page.getByRole('button', { name: 'Recogidas', exact: true }).click()
  await page
    .locator('.pos-pickup-card')
    .filter({ hasText: new RegExp(`#${order.data.id}\\b`) })
    .click()
  await page.getByRole('button', { name: 'Continuar al cobro', exact: true }).click()
  const checkout = page.getByRole('region', { name: 'Cobro en terminal', exact: true })
  await checkout.getByText('Ajustes · abono · caja', { exact: true }).click()
  const control = checkout.getByRole('region', { name: 'Canje de puntos', exact: true })
  await control.getByRole('button', { name: 'Canjear puntos', exact: true }).click()
  await expect(control.getByText('Laura Canje · Saldo: 6 puntos.', { exact: true })).toBeVisible()
  await control.getByLabel('Puntos a canjear', { exact: true }).fill('4')
  await control.getByRole('button', { name: 'Aplicar canje al total', exact: true }).click()
  await expect(control.getByText(/Canje en cotización: 4 puntos/)).toBeVisible()
  await checkout.getByLabel('Efectivo recibido', { exact: true }).fill('80')
  const bodies: string[] = []
  let lose = true
  await page.route(`**/api/v1/orders/${order.data.id}/collect`, async (route) => {
    if (route.request().method() !== 'POST') return route.continue()
    bodies.push(route.request().postData()!)
    if (lose) {
      lose = false
      await route.fetch()
      await route.abort('failed')
    } else await route.continue()
  })
  await checkout.getByRole('button', { name: 'Confirmar cobro en efectivo', exact: true }).click()
  await expect(
    checkout.getByRole('button', { name: 'Volver al pedido', exact: true }),
  ).toBeDisabled()
  await checkout.getByRole('button', { name: 'Reintentar cobro', exact: true }).click()
  await expect(checkout.getByText(/Motivo del descuento: Canje de 4 puntos/)).toBeVisible()
  expect(bodies).toHaveLength(2)
  expect(bodies[0]).toBe(bodies[1])
  expect(JSON.parse(bodies[0]).loyalty_points).toBe('4')
  const saved = await readApi<{ data: { sale_id: number } }>(page, `orders/${order.data.id}`)
  const sale = await readApi<{
    data: { revision: number; total: string; discount_amount: string }
  }>(page, `sales/${saved.data.sale_id}`)
  expect(sale.data.total).toBe('80.0000')
  expect(sale.data.discount_amount).toBe('20.0000')
  await writeApi(page, 'POST', `sales/${saved.data.sale_id}/refund`, {
    idempotency_key: crypto.randomUUID(),
    cash_session_id: cash.data.id,
    cash_revision: 3,
    sale_revision: sale.data.revision,
    reason: 'Devolución completa autorizada',
  })
  await page.goto('/admin/clientes')
  await page.getByRole('button', { name: 'Consultar', exact: true }).click()
  const points = page.getByRole('region', { name: 'Puntos del cliente', exact: true })
  await expect(points.getByText('Saldo de puntos: 6', { exact: true })).toBeVisible()
  await expect(points.getByText('Reintegro de canje', { exact: true })).toBeVisible()
})
