import { test, expect } from '@playwright/test'
import { fixtureWorkspace, readApi, writeApi } from './helpers'

test('receiver and card terminal management connect to a real manual payment', async ({ page }) => {
  test.setTimeout(120_000)
  await fixtureWorkspace(page, 'Payment instruments')
  const context = await readApi<{ branches: { id: number; name: string }[] }>(
    page,
    'operations/context',
  )
  await page.goto('/ventas/instrumentos')
  await page.getByRole('button', { name: 'Nuevo instrumento', exact: true }).click()
  let dialog = page.getByRole('dialog').first()
  await dialog.getByLabel('Nombre', { exact: true }).fill('Bancolombia DEMO')
  await dialog.getByLabel('Codigo interno', { exact: true }).fill('demo-bank')
  await dialog.getByLabel('Entidad financiera', { exact: true }).fill('Bancolombia DEMO')
  await dialog.getByLabel('Titular', { exact: true }).fill('DATOS DE PRUEBA')
  await dialog.getByLabel('Numero de cuenta o billetera', { exact: true }).fill('DEMO-ACCOUNT-1234')
  await dialog.getByRole('button', { name: 'Guardar instrumento', exact: true }).click()
  await expect(page.getByRole('dialog')).toHaveCount(0)
  await page.getByRole('button', { name: 'Datafonos', exact: true }).click()
  await page.getByRole('button', { name: 'Nuevo instrumento', exact: true }).click()
  dialog = page.getByRole('dialog').first()
  await dialog.getByLabel('Nombre', { exact: true }).fill('Datafono DEMO')
  await dialog.getByLabel('Codigo interno', { exact: true }).fill('demo-card')
  await dialog.getByLabel('Proveedor', { exact: true }).fill('Proveedor DEMO')
  await dialog
    .getByLabel('Identificador comercial del dispositivo', { exact: true })
    .fill('DEMO-DEVICE-01')
  await dialog.getByLabel(context.branches[0].name, { exact: true }).check()
  await dialog.getByRole('button', { name: 'Elegir cuenta receptora', exact: true }).click()
  await page.getByRole('button', { name: /Bancolombia DEMO.*1234/ }).click()
  await dialog.getByRole('button', { name: 'Guardar instrumento', exact: true }).click()
  await expect(page.getByRole('dialog')).toHaveCount(0)
  await expect(
    page.getByRole('cell', { name: 'Datafono DEMO demo-card', exact: false }),
  ).toBeVisible()
  await writeApi<{ data: { id: number } }>(page, 'POST', 'payment-methods', {
    idempotency_key: crypto.randomUUID(),
    code: 'bank',
    name: 'Transferencia DEMO',
    kind: 'non_cash',
    is_active: true,
    configuration: {
      schema_version: 1,
      icon: 'landmark',
      color: 'emerald',
      sort_order: 0,
      branch_ids: null,
      channels: ['takeaway'],
      allow_partial: true,
      allow_mixed: true,
      require_reference: false,
      usage_permission: null,
      instrument_requirement: 'required',
      instrument_kind: 'receiver',
    },
  })
  const category = await writeApi<{ id: number }>(page, 'POST', 'categories', {
    name: 'Menu',
    color: '#123456',
    is_active: true,
  })
  const product = await writeApi<{ data: { id: number } }>(page, 'POST', 'products', {
    name: 'Pizza',
    sku: 'BANK-PIZZA',
    category_id: category.id,
    sale_price: '10',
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
  })
  const registers = await readApi<{ data: { id: number }[] }>(page, 'cash/registers')
  const cash = await writeApi<{ data: { id: number } }>(
    page,
    'POST',
    `cash/registers/${registers.data[0].id}/open`,
    { idempotency_key: crypto.randomUUID(), opening_amount: '0', currency: 'COP' },
  )
  const order = await writeApi<{ data: { id: number } }>(page, 'POST', 'orders', {
    idempotency_key: crypto.randomUUID(),
    branch_id: context.branches[0].id,
    channel: 'takeaway',
    currency: 'COP',
    items: [
      { product_id: product.data.id, product_revision: 1, quantity: 1, expected_unit_price: '10' },
    ],
  })
  await page.goto(`/pedidos/${order.data.id}/cobrar`)
  await page.getByRole('button', { name: /M\u00e9todo:/ }).click()
  await page
    .getByRole('dialog')
    .getByRole('button', { name: 'Transferencia DEMO', exact: false })
    .click()
  await page.getByRole('button', { name: 'Elegir cuenta receptora', exact: true }).click()
  await page.getByRole('button', { name: /Bancolombia DEMO.*1234/ }).click()
  await page.screenshot({ path: 'test-results/payments-instrument-checkout.png', fullPage: true })
  const collected = page.waitForResponse(
    (response) =>
      response.url().endsWith(`/orders/${order.data.id}/collect`) &&
      response.request().method() === 'POST',
  )
  await page.getByRole('button', { name: 'Confirmar pago manual', exact: true }).click()
  const response = await collected
  expect(response.status()).toBe(201)
  const sale = (await response.json()) as {
    data: { payment: { instrument_snapshot: { name: string } } }
  }
  expect(sale.data.payment.instrument_snapshot.name).toBe('Bancolombia DEMO')
  const balance = await readApi<{ data: { expected_amount: string } }>(
    page,
    `cash/sessions/${cash.data.id}`,
  )
  expect(balance.data.expected_amount).toBe('0.0000')
  await page.goto('/ventas/historial')
  const history = page.getByRole('region', { name: 'Pagos registrados', exact: true })
  await expect(history.getByText(/Cuenta receptora: Bancolombia DEMO/)).toBeVisible()
  await expect(history.getByText(/Registro directo del operador/)).toBeVisible()
  await expect(history).not.toContainText('DEMO-ACCOUNT-1234')
  await history.screenshot({ path: 'test-results/payment-reconciliation-instrument.png' })
  const reportContext = await readApi<{ timezone: string; data: { created_at: string }[] }>(
    page,
    'finance/payments',
  )
  const day = new Intl.DateTimeFormat('sv-SE', { timeZone: reportContext.timezone }).format(
    new Date(reportContext.data[0].created_at),
  )
  await page.getByLabel('Desde la fecha', { exact: true }).fill(day)
  await page.getByLabel('Hasta la fecha', { exact: true }).fill(day)
  await page.getByLabel('Nombre historico del metodo', { exact: true }).fill('Transferencia DEMO')
  await page.getByLabel('Cuenta o datafono historico', { exact: true }).fill('Bancolombia DEMO')
  await page.getByLabel('Usuario que registro el pago (nombre actual)', { exact: true }).fill('Ana')
  await page.getByLabel('Canal del pedido', { exact: true }).selectOption('takeaway')
  await page.getByLabel('Agrupar informe Excel y PDF', { exact: true }).selectOption('instrument')
  await page.getByRole('button', { name: 'Aplicar filtros', exact: true }).click()
  await page.getByRole('button', { name: 'Consultar resumen del periodo', exact: true }).click()
  const period = page.getByRole('region', { name: 'Resumen de pagos del periodo', exact: true })
  await expect(period.getByText('Neto · COP', { exact: true })).toBeVisible()
  await expect(period.getByText('$ 10,00', { exact: true })).toHaveCount(2)
  await period
    .getByText('Abonos y metodos previos del periodo (subconjuntos no sumables)', { exact: true })
    .click()
  await expect(
    period.getByRole('row').filter({ hasText: 'No completaban el total original' }),
  ).toContainText('0.0000')
  await page.getByRole('button', { name: 'Preparar reporte Excel', exact: true }).click()
  await page.getByRole('button', { name: 'Ver para imprimir / PDF', exact: true }).click()
  const preview = page.getByRole('dialog', {
    name: 'Vista para imprimir o guardar PDF',
    exact: true,
  })
  await expect(
    preview.getByRole('heading', { name: 'Instrumentos y comprobantes registrados', exact: true }),
  ).toBeVisible()
  await expect(preview.getByText(/Bancolombia DEMO/).first()).toBeVisible()
  await expect(
    preview.getByRole('heading', { name: 'Ultima revision manual (estado actual)', exact: true }),
  ).toBeVisible()
  await expect(preview).not.toContainText('DEMO-ACCOUNT-1234')
  await expect(
    preview.getByRole('heading', { name: 'Cobros agrupados · Instrumento historico', exact: true }),
  ).toBeVisible()
  await preview.screenshot({ path: 'test-results/payment-reconciliation-print.png' })
})
