import { test, expect } from '@playwright/test'
import { fixtureWorkspace, readApi, writeApi } from './helpers'

test('Reporte de recetas: consulta completa, desglose y exportaciones compartidas', async ({
  page,
}) => {
  test.setTimeout(120_000)
  await fixtureWorkspace(page, 'Reporte de costos')
  const context = await readApi<{
    branches: { id: number }[]
    timezone: string
    business_date: string
  }>(page, 'recipe-costs/context')
  const branch = context.branches[0].id
  const category = await writeApi<{ id: number }>(page, 'POST', 'categories', {
    name: 'Cobertura',
    color: '#7258df',
    is_active: true,
  })
  const { data: product } = await writeApi<{ data: { id: number } }>(page, 'POST', 'products', {
    name: 'Pizza sin receta',
    sku: 'SIN-REC',
    category_id: category.id,
    sale_price: '18000',
    currency: 'COP',
    is_active: true,
    is_available: true,
  })
  await writeApi(page, 'POST', `products/${product.id}/variants`, {
    product_revision: 1,
    currency: 'COP',
    name: 'Familiar',
    sku: 'SIN-REC-FAM',
    sale_price: '30000',
    is_active: true,
    is_available: true,
  })
  const { data: item } = await writeApi<{ data: { id: number } }>(page, 'POST', 'inventory/items', {
    idempotency_key: crypto.randomUUID(),
    name: 'Harina reporte',
    code: 'HAR-REP',
    unit: 'kg',
  })
  await writeApi(page, 'POST', 'recipes', {
    idempotency_key: crypto.randomUUID(),
    kind: 'virtual',
    revision: 0,
    name: 'Masa reporte',
    yield_quantity: '2',
    yield_unit: 'kg',
    portions: 4,
    waste_percent: '0',
    is_active: true,
    reason: 'Receta de prueba',
    ingredients: [{ inventory_item_id: item.id, quantity: '1', unit: 'kg' }],
  })
  const { data: priced } = await writeApi<{ data: { id: number } }>(page, 'POST', 'products', {
    name: 'Pizza con receta',
    sku: 'CON-REC',
    category_id: category.id,
    sale_price: '18000',
    currency: 'COP',
    is_active: true,
    is_available: true,
  })
  await writeApi(page, 'POST', 'recipes', {
    idempotency_key: crypto.randomUUID(),
    kind: 'product',
    revision: 0,
    product_id: priced.id,
    product_revision: 1,
    name: 'Pizza porciones',
    yield_quantity: '2',
    yield_unit: 'unit',
    portions: 2,
    waste_percent: '0',
    is_active: true,
    reason: 'Receta de prueba',
    ingredients: [{ inventory_item_id: item.id, quantity: '1', unit: 'kg' }],
  })
  await page.goto('/admin/recetas/costos')
  await page.getByRole('link', { name: 'Reporte de costos de producción' }).click()
  await page.getByLabel('Tipo', { exact: true }).selectOption('virtual')
  await page.getByRole('button', { name: 'Consultar', exact: true }).click()
  const row = page.getByRole('row').filter({ hasText: 'Masa reporte' })
  await expect(row).toContainText('Incompleto')
  await writeApi(page, 'POST', `recipe-costs/items/${item.id}`, {
    idempotency_key: crypto.randomUUID(),
    branch_id: branch,
    revision: 0,
    currency: 'COP',
    expected_timezone: context.timezone,
    effective_on: context.business_date,
    unit_cost: '10000',
    source: 'Referencia de prueba',
    reason: 'Costo de prueba',
  })
  await page.getByRole('button', { name: 'Consultar', exact: true }).click()
  await expect(row).toContainText('10.000')
  await expect(row).toContainText('2.500')
  await row.getByText('Ver desglose (1)', { exact: true }).click()
  await expect(row.getByRole('listitem')).toContainText('Harina reporte')
  await page.getByRole('button', { name: 'Preparar reporte Excel', exact: true }).click()
  await expect(page.getByRole('button', { name: 'Descargar Excel', exact: true })).toBeVisible()
  const [download] = await Promise.all([
    page.waitForEvent('download'),
    page.getByRole('button', { name: 'Descargar Excel', exact: true }).click(),
  ])
  expect(download.suggestedFilename()).toMatch(/nexora-costos-.*\.xlsx$/)
  await page.getByRole('button', { name: 'Ver para imprimir / PDF', exact: true }).click()
  await expect(page.locator('.operational-print-root')).toContainText('10000.0000')
  await page.getByRole('button', { name: 'Cerrar vista', exact: true }).click()
  await page.getByLabel('Tipo', { exact: true }).selectOption('product')
  await page.getByRole('button', { name: 'Categoría: Todas', exact: true }).click()
  await page
    .getByRole('dialog', { name: 'Elige una categoría', exact: true })
    .getByRole('button', { name: 'Cobertura', exact: true })
    .click()
  await page.getByRole('button', { name: 'Producto: Todos', exact: true }).click()
  await page
    .getByRole('dialog', { name: 'Filtrar por producto activo', exact: true })
    .getByRole('button', { name: /Pizza con receta/ })
    .click()
  await page.getByLabel('Orden del reporte', { exact: true }).selectOption('portion_asc')
  await page.getByRole('button', { name: 'Consultar', exact: true }).click()
  await expect(page.getByRole('row').filter({ hasText: 'Pizza porciones' })).toContainText('5.000')
  await page.getByRole('button', { name: 'Preparar reporte Excel', exact: true }).click()
  await page.getByRole('button', { name: 'Ver para imprimir / PDF', exact: true }).click()
  await expect(page.locator('.operational-print-root')).toContainText('portion_asc')
  await expect(page.locator('.operational-print-root')).toContainText('Pizza con receta')
  await page.getByRole('button', { name: 'Cerrar vista', exact: true }).click()
  await page.getByRole('button', { name: 'Quitar filtro de producto', exact: true }).click()
  await page.getByLabel('Tipo', { exact: true }).selectOption('missing')
  await page.getByRole('button', { name: 'Consultar', exact: true }).click()
  const missing = page.getByRole('row').filter({ hasText: 'Pizza sin receta' })
  await expect(missing).toHaveCount(1)
  await expect(missing).toContainText('Familiar')
  await expect(missing).toContainText('Sin receta')
  await expect(missing).toContainText('Incompleto')
  await page.getByRole('button', { name: 'Preparar reporte Excel', exact: true }).click()
  await page.getByRole('button', { name: 'Ver para imprimir / PDF', exact: true }).click()
  await expect(page.locator('.operational-print-root')).toContainText('Sin receta')
  await expect(page.locator('.operational-print-root')).toContainText('Familiar')
  await page.getByRole('button', { name: 'Cerrar vista', exact: true }).click()
  await page.screenshot({ path: 'test-results/production-cost-report.png', fullPage: true })
})
