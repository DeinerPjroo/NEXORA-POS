import { test, expect } from '@playwright/test'
import { fixtureWorkspace, readApi, writeApi } from './helpers'

test('Rentabilidad: neto sin impuesto, costos desconocidos y muestra identificada', async ({
  page,
}) => {
  test.setTimeout(150_000)
  await page.setViewportSize({ width: 1440, height: 900 })
  await fixtureWorkspace(page, 'Margen de ingredientes')
  const context = await readApi<{ branches: { id: number }[]; timezone: string }>(
    page,
    'recipe-costs/context',
  )
  const branch = context.branches[0].id
  const category = await writeApi<{ id: number }>(page, 'POST', 'categories', {
    name: 'Carta',
    color: '#7258df',
    is_active: true,
  })
  const { data: product } = await writeApi<{ data: { id: number } }>(page, 'POST', 'products', {
    name: 'Pizza de prueba',
    sku: 'PIZZA',
    sale_price: '110',
    currency: 'COP',
    category_id: category.id,
    is_active: true,
    is_available: true,
  })
  const { data: item } = await writeApi<{ data: { id: number } }>(page, 'POST', 'inventory/items', {
    idempotency_key: crypto.randomUUID(),
    name: 'Queso',
    code: 'QUESO',
    unit: 'kg',
  })
  const costBody = {
    branch_id: branch,
    revision: 0,
    unit_cost: '3000' as string | null,
    currency: 'COP',
    expected_timezone: context.timezone,
    effective_on: '2000-01-01',
    source: 'Compra documentada',
    reason: 'Costo confirmado',
  }
  await writeApi(page, 'POST', `recipe-costs/items/${item.id}`, {
    ...costBody,
    idempotency_key: crypto.randomUUID(),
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
    reason: 'Receta validada',
    ingredients: [{ inventory_item_id: item.id, quantity: '10', unit: 'g' }],
  })
  await writeApi(page, 'PUT', 'sales/settings', {
    revision: 1,
    confirmed: true,
    tax_mode: 'inclusive',
    tax_name: 'Impuesto de prueba',
    tax_rate: '10',
    tip_enabled: false,
  })
  const { data: registers } = await readApi<{ data: { id: number }[] }>(page, 'cash/registers')
  const { data: cash } = await writeApi<{ data: { id: number; revision: number } }>(
    page,
    'POST',
    `cash/registers/${registers[0].id}/open`,
    { idempotency_key: crypto.randomUUID(), opening_amount: '0', currency: 'COP' },
  )
  const { data: order } = await writeApi<{ data: { id: number } }>(page, 'POST', 'orders', {
    idempotency_key: crypto.randomUUID(),
    branch_id: branch,
    currency: 'COP',
    channel: 'takeaway',
    items: [
      { product_id: product.id, product_revision: 1, quantity: 1, expected_unit_price: '110' },
    ],
  })
  await writeApi(page, 'POST', `orders/${order.id}/collect`, {
    idempotency_key: crypto.randomUUID(),
    order_revision: 1,
    settings_revision: 2,
    cash_session_id: cash.id,
    cash_revision: cash.revision,
    discount_amount: '0',
    expected_total: '110',
    received_amount: '110',
  })
  const { data: pendingOrder } = await writeApi<{ data: { id: number } }>(page, 'POST', 'orders', {
    idempotency_key: crypto.randomUUID(),
    branch_id: branch,
    currency: 'COP',
    channel: 'takeaway',
    items: [
      { product_id: product.id, product_revision: 1, quantity: 1, expected_unit_price: '110' },
    ],
  })
  const currentCash = await readApi<{ data: { revision: number } }>(
    page,
    `cash/sessions/${cash.id}`,
  )
  const { data: pendingSale } = await writeApi<{ data: { id: number } }>(
    page,
    'POST',
    `orders/${pendingOrder.id}/collect`,
    {
      idempotency_key: crypto.randomUUID(),
      order_revision: 1,
      settings_revision: 2,
      cash_session_id: cash.id,
      cash_revision: currentCash.data.revision,
      discount_amount: '0',
      expected_total: '110',
      received_amount: '10',
      payment_amount: '10',
    },
  )
  await page.goto('/admin/recetas')
  await page.getByRole('link', { name: 'Márgenes y Food Cost', exact: true }).click()
  await expect(
    page.getByRole('heading', { name: 'Margen sobre ingredientes', exact: true }),
  ).toBeVisible()
  await expect(
    page.getByText('Margen estimado · ventas saldadas sin devoluciones del periodo completo', {
      exact: true,
    }),
  ).toBeVisible()
  const row = page.getByRole('row').filter({ hasText: 'Pizza de prueba' })
  await expect(row.getByRole('cell', { name: '30.00%', exact: true })).toBeVisible()
  const metrics = page.locator('.recipe-profit-metrics').last()
  await expect(
    page.getByRole('region', { name: 'Cobertura financiera del periodo', exact: true }),
  ).toContainText('2 ventas')
  await expect(metrics).toContainText('100,00')
  await expect(metrics).toContainText('70,00')
  await page.getByRole('button', { name: 'Categoría: Todas', exact: true }).click()
  await page
    .getByRole('dialog', { name: 'Elige una categoría', exact: true })
    .getByRole('button', { name: 'Carta', exact: true })
    .click()
  await page.getByRole('button', { name: 'Producto: Todos', exact: true }).click()
  await page
    .getByRole('dialog', { name: 'Filtrar producto o combo', exact: true })
    .getByRole('button', { name: /Pizza de prueba/ })
    .click()
  await expect(metrics).toContainText('70,00')
  await page
    .getByRole('checkbox', { name: 'Comparar otro periodo o sucursal', exact: true })
    .check()
  await page
    .getByLabel('Comparar ventas desde', { exact: true })
    .fill(await page.getByLabel('Ventas desde', { exact: true }).inputValue())
  await page
    .getByLabel('Comparar ventas hasta', { exact: true })
    .fill(await page.getByLabel('Ventas hasta', { exact: true }).inputValue())
  const comparison = page.getByRole('region', { name: 'Comparacion de periodos', exact: true })
  await expect(
    comparison.getByRole('row').filter({ hasText: 'Margen estimado' }).getByRole('cell').last(),
  ).toContainText('0,00')
  await page.getByRole('button', { name: 'Ver ventas excluidas (1)', exact: true }).click()
  await expect(
    page.getByRole('table', { name: 'Ventas excluidas del margen', exact: true }),
  ).toContainText(`#${pendingSale.id}`)
  await expect(
    page.getByRole('table', { name: 'Ventas excluidas del margen', exact: true }),
  ).toContainText('Abonada')
  await page.getByRole('button', { name: 'Preparar reporte Excel', exact: true }).click()
  const [download] = await Promise.all([
    page.waitForEvent('download'),
    page.getByRole('button', { name: 'Descargar Excel', exact: true }).click(),
  ])
  expect(download.suggestedFilename()).toMatch(/nexora-rentabilidad-.*\.xlsx$/)
  await page.getByRole('button', { name: 'Ver para imprimir / PDF', exact: true }).click()
  await expect(page.locator('.operational-print-root')).toContainText('100.0000')
  await expect(page.locator('.operational-print-root')).toContainText('70.0000')
  await expect(page.locator('.operational-print-root')).toContainText(
    'Ventas excluidas del margen estimado',
  )
  await expect(page.locator('.operational-print-root')).toContainText('Saldo distinto de cero')
  await expect(page.locator('.operational-print-root')).toContainText('Principal menos comparado')
  await page.getByRole('button', { name: 'Cerrar vista', exact: true }).click()
  await comparison.scrollIntoViewIfNeeded()
  await page.screenshot({ path: 'test-results/ingredient-profitability-desktop.png' })
  await page.setViewportSize({ width: 390, height: 844 })
  await expect
    .poll(() => page.evaluate(() => document.documentElement.scrollWidth <= innerWidth))
    .toBe(true)
  await page.setViewportSize({ width: 1440, height: 900 })
  await writeApi(page, 'POST', `recipe-costs/items/${item.id}`, {
    ...costBody,
    idempotency_key: crypto.randomUUID(),
    revision: 1,
    unit_cost: null,
    reason: 'Costo desconocido documentado',
  })
  await page.getByRole('button', { name: 'Actualizar periodo', exact: true }).click()
  await expect(
    page.getByText(
      'El costo estimado está incompleto. Revisa las recetas y los costos faltantes antes de interpretar márgenes.',
      { exact: true },
    ),
  ).toBeVisible()
  await expect(
    row.getByRole('cell', { name: 'Faltan recetas o costos', exact: true }),
  ).toBeVisible()
  await writeApi(page, 'POST', `recipe-costs/items/${item.id}`, {
    ...costBody,
    idempotency_key: crypto.randomUUID(),
    revision: 2,
    unit_cost: '0',
    reason: 'Costo cero confirmado',
  })
  await page.getByRole('button', { name: 'Actualizar periodo', exact: true }).click()
  await expect(row.getByRole('cell', { name: '0.00%', exact: true })).toBeVisible()
})
