import { test, expect } from '@playwright/test'
import { readFile } from 'node:fs/promises'
import { fixtureWorkspace, readApi, writeApi } from './helpers'

test('Consumos: exportar Excel y PDF sin modificar stock', async ({ page }, testInfo) => {
  test.setTimeout(120_000)
  await fixtureWorkspace(page, 'Disponibilidad operativa')
  const { branches } = await readApi<{ branches: { id: number }[] }>(
    page,
    'inventory-consumption/context',
  )
  const branch = branches[0].id
  const category = await writeApi<{ id: number }>(page, 'POST', 'categories', {
    name: 'Carta',
    color: '#7258df',
    is_active: true,
  })
  const { data: product } = await writeApi<{ data: { id: number } }>(page, 'POST', 'products', {
    name: 'Pizza ingredientes',
    sku: 'PIZZA-ING',
    category_id: category.id,
    sale_price: '18000',
    currency: 'COP',
    is_active: true,
    is_available: true,
  })
  const { data: item } = await writeApi<{ data: { id: number } }>(page, 'POST', 'inventory/items', {
    idempotency_key: crypto.randomUUID(),
    name: 'Harina',
    code: 'HARINA',
    unit: 'kg',
  })
  await writeApi(page, 'POST', 'recipes', {
    idempotency_key: crypto.randomUUID(),
    revision: 0,
    kind: 'product',
    product_id: product.id,
    product_revision: 1,
    name: 'Pizza base',
    yield_quantity: '1',
    yield_unit: 'unit',
    portions: 1,
    waste_percent: '0',
    is_active: true,
    reason: 'Receta de prueba',
    ingredients: [{ inventory_item_id: item.id, quantity: '250', unit: 'g' }],
  })
  await writeApi(page, 'PUT', 'inventory-consumption/policy', {
    idempotency_key: crypto.randomUUID(),
    branch_id: branch,
    revision: 0,
    is_enabled: true,
    allow_unassigned: true,
    reason: 'Stock autorizado de prueba',
  })
  const { data: order } = await writeApi<{ data: { id: number } }>(page, 'POST', 'orders', {
    idempotency_key: crypto.randomUUID(),
    branch_id: branch,
    channel: 'takeaway',
    customer_name: 'Cliente ingredientes',
    currency: 'COP',
    items: [
      { product_id: product.id, product_revision: 1, quantity: 2, expected_unit_price: '18000' },
    ],
  })
  await page.goto('/terminal/recogidas')
  await page.locator('.pos-actions').getByRole('button', { name: 'Recogidas', exact: true }).click()
  await page.locator('.pos-pickup-card').filter({ hasText: 'Cliente ingredientes' }).click()
  await page.getByRole('button', { name: 'Ingredientes', exact: true }).click()
  const dialog = page.getByRole('dialog', {
    name: `Ingredientes · Pedido #${order.id}`,
    exact: true,
  })
  await expect(
    dialog.getByText('Faltan ingredientes para las líneas pendientes.', { exact: true }),
  ).toBeVisible()
  await expect(dialog.getByRole('cell', { name: 'Harina (kg)', exact: true })).toBeVisible()
  await writeApi(page, 'POST', `inventory/items/${item.id}/movements`, {
    idempotency_key: crypto.randomUUID(),
    branch_id: branch,
    revision: 0,
    expected_quantity: '0',
    quantity: '1',
    direction: 'in',
    reason: 'Ingreso fisico confirmado',
  })
  const refresh = dialog.getByRole('button', {
    name: 'Comprobar disponibilidad de ingredientes',
    exact: true,
  })
  await refresh.click()
  await expect(
    dialog.getByText('Stock autorizado suficiente en esta consulta.', { exact: true }),
  ).toBeVisible()
  await page.route(`**/api/v1/inventory-consumption/orders/${order.id}/availability?*`, (route) =>
    route.fulfill({
      status: 503,
      contentType: 'application/json',
      body: JSON.stringify({ message: 'Consulta temporalmente no disponible' }),
    }),
  )
  await refresh.click()
  await expect(dialog.getByRole('alert')).toBeVisible()
  await expect(
    dialog.getByText('Stock autorizado suficiente en esta consulta.', { exact: true }),
  ).toHaveCount(0)
  await dialog.getByRole('button', { name: 'Cerrar', exact: true }).click()
  const { data: stock } = await readApi<{ data: { quantity: string } }>(
    page,
    `inventory/items/${item.id}/balance?branch_id=${branch}`,
  )
  expect(stock.quantity).toBe('1.0000')
  const { data: consumptions } = await readApi<{ data: unknown[] }>(
    page,
    `inventory-consumption?branch_id=${branch}`,
  )
  expect(consumptions).toHaveLength(0)
  const { data: station } = await writeApi<{ data: { id: number } }>(
    page,
    'POST',
    'kitchen-stations',
    {
      idempotency_key: crypto.randomUUID(),
      branch_id: branch,
      name: 'Pizzas',
      color: '#7258df',
      target_minutes: 10,
      is_active: true,
    },
  )
  await writeApi(page, 'POST', 'kitchen-routes', {
    idempotency_key: crypto.randomUUID(),
    branch_id: branch,
    product_id: product.id,
    product_revision: 1,
    kitchen_station_id: station.id,
    is_active: true,
  })
  const { data: saved } = await readApi<{ data: { revision: number } }>(page, `orders/${order.id}`)
  const { data: dispatch } = await writeApi<{
    data: { tickets: { id: number; revision: number }[] }
  }>(page, 'POST', `orders/${order.id}/kitchen-dispatch`, {
    idempotency_key: crypto.randomUUID(),
    order_revision: saved.revision,
  })
  const ticket = dispatch.tickets[0]
  await writeApi(page, 'POST', `kitchen-tickets/${ticket.id}/status`, {
    idempotency_key: crypto.randomUUID(),
    revision: ticket.revision,
    status: 'preparing',
  })
  await page.goto('/admin/recetas/reporte-consumos')
  await page.getByRole('button', { name: 'Consultar período', exact: true }).click()
  const report = page.getByRole('region', { name: 'Reporte completo de insumos', exact: true })
  await report.getByRole('button', { name: 'Preparar reporte Excel', exact: true }).click()
  await expect(report.getByText(/1 insumo/)).toBeVisible()
  const summary = report.getByRole('table', { name: 'Resumen de todas las páginas' })
  await expect(summary).toContainText('kg')
  await expect(summary).toContainText('0.5000')
  await expect(summary).not.toContainText('COP')
  const ready = page.waitForEvent('download')
  await report.getByRole('button', { name: 'Descargar Excel', exact: true }).click()
  const file = await ready
  expect(file.suggestedFilename()).toMatch(/^nexora-consumos-.*\.xlsx$/)
  const path = testInfo.outputPath('consumos.xlsx')
  await file.saveAs(path)
  expect((await readFile(path)).subarray(0, 2).toString()).toBe('PK')
  await report.getByRole('button', { name: 'Ver para imprimir / PDF', exact: true }).click()
  const preview = page.getByRole('dialog', {
    name: 'Vista para imprimir o guardar PDF',
    exact: true,
  })
  await expect(
    preview.getByRole('table', { name: 'Detalle imprimible de insumos' }).locator('tbody tr'),
  ).toHaveCount(1)
  await expect(preview).toContainText('Harina')
  const pdf = await page.pdf({ path: testInfo.outputPath('consumos.pdf'), preferCSSPageSize: true })
  expect(pdf.subarray(0, 5).toString()).toBe('%PDF-')
  const { data: after } = await readApi<{ data: { quantity: string } }>(
    page,
    `inventory/items/${item.id}/balance?branch_id=${branch}`,
  )
  expect(after.quantity).toBe('0.5000')
})
