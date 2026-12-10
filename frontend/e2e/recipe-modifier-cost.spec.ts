import { test, expect } from '@playwright/test'
import { fixtureWorkspace, readApi, writeApi } from './helpers'

test('Costeo de opciones conserva base y señala reglas faltantes', async ({ page }) => {
  test.setTimeout(120_000)
  await fixtureWorkspace(page, 'Costos con modificadores')
  const context = await readApi<{
    branches: { id: number }[]
    timezone: string
    business_date: string
  }>(page, 'recipe-costs/context')
  const category = await writeApi<{ id: number }>(page, 'POST', 'categories', {
    name: 'Carta',
    color: '#7258df',
    is_active: true,
  })
  const { data: product } = await writeApi<{ data: { id: number } }>(page, 'POST', 'products', {
    name: 'Pizza con opciones',
    sku: 'OPT-PIZZA',
    category_id: category.id,
    sale_price: '18000',
    currency: 'COP',
    is_active: true,
    is_available: true,
  })
  await writeApi(page, 'POST', `products/${product.id}/modifier-groups`, {
    idempotency_key: crypto.randomUUID(),
    product_revision: 1,
    currency: 'COP',
    name: 'Extras',
    kind: 'addon',
    min_select: 0,
    max_select: 2,
    is_active: true,
    options: [
      { name: 'Extra queso', extra_price: '1000', is_active: true },
      { name: 'Sin regla', extra_price: '1000', is_active: true },
    ],
  })
  const {
    data: { options },
  } = await readApi<{ data: { options: { id: number; name: string }[] } }>(
    page,
    `recipes/product-options/${product.id}`,
  )
  const { data: item } = await writeApi<{ data: { id: number } }>(page, 'POST', 'inventory/items', {
    idempotency_key: crypto.randomUUID(),
    name: 'Queso',
    code: 'QUESO-OPT',
    unit: 'kg',
  })
  await writeApi(page, 'POST', 'recipes', {
    idempotency_key: crypto.randomUUID(),
    kind: 'product',
    revision: 0,
    product_id: product.id,
    product_revision: 2,
    name: 'Pizza base',
    yield_quantity: '2',
    yield_unit: 'unit',
    portions: 2,
    waste_percent: '0',
    is_active: true,
    reason: 'Receta de prueba',
    ingredients: [{ inventory_item_id: item.id, quantity: '500', unit: 'g' }],
    modifier_rules: [
      {
        modifier_option_id: options.find((option) => option.name === 'Extra queso')!.id,
        mode: 'effects',
        effects: [{ inventory_item_id: item.id, direction: 'add', quantity: '50', unit: 'g' }],
      },
    ],
  })
  await writeApi(page, 'POST', `recipe-costs/items/${item.id}`, {
    idempotency_key: crypto.randomUUID(),
    branch_id: context.branches[0].id,
    revision: 0,
    currency: 'COP',
    expected_timezone: context.timezone,
    effective_on: context.business_date,
    unit_cost: '10000',
    source: 'Referencia de prueba',
    reason: 'Costo de prueba',
  })
  await writeApi(page, 'PUT', 'sales/settings', {
    revision: 1,
    confirmed: true,
    tax_mode: 'none',
    tax_name: 'Sin impuesto',
    tax_rate: '0',
    tip_enabled: false,
  })
  await page.goto('/admin/recetas/costos-produccion')
  await page.getByRole('button', { name: 'Consultar', exact: true }).click()
  await page.getByRole('button', { name: 'Costear opciones', exact: true }).click()
  const dialog = page.getByRole('dialog', { name: 'Costo estimado de receta', exact: true })
  await expect(
    dialog
      .getByRole('region', { name: 'Costo base', exact: true })
      .locator('.recipe-cost-total strong'),
  ).toContainText('5.000')
  await dialog.getByRole('checkbox', { name: 'Extras · Extra queso', exact: true }).check()
  const selected = dialog.getByRole('region', { name: 'Costo con modificadores', exact: true })
  await expect(selected.locator('.recipe-cost-total strong')).toContainText('3.000')
  await expect(
    dialog
      .getByRole('region', { name: 'Costo base', exact: true })
      .locator('.recipe-cost-total strong'),
  ).toContainText('5.000')
  await dialog.getByRole('checkbox', { name: 'Comparar precio actual', exact: true }).check()
  const comparison = dialog.getByRole('region', { name: 'Precio y Food Cost', exact: true })
  await expect(comparison).toContainText('19.000')
  await expect(comparison).toContainText('16.000')
  await expect(comparison).toContainText('15.79%')
  await dialog.getByRole('button', { name: 'Preparar reporte Excel', exact: true }).click()
  await expect(dialog.getByRole('button', { name: 'Descargar Excel', exact: true })).toBeVisible()
  const [download] = await Promise.all([
    page.waitForEvent('download'),
    dialog.getByRole('button', { name: 'Descargar Excel', exact: true }).click(),
  ])
  expect(download.suggestedFilename()).toMatch(/nexora-receta-.*-version-.*\.xlsx$/)
  await dialog.getByRole('button', { name: 'Ver para imprimir / PDF', exact: true }).click()
  const printable = page.locator('.operational-print-root')
  await expect(printable).toContainText('19000.0000')
  await expect(printable).toContainText('3000.0000')
  await expect(printable).toContainText('Extra queso')
  await page.getByRole('button', { name: 'Cerrar vista', exact: true }).click()
  await dialog.getByLabel('Canal del precio', { exact: true }).selectOption('takeaway')
  await expect(comparison).toContainText('15.79%')
  await expect(dialog.getByRole('button', { name: 'Descargar Excel', exact: true })).toHaveCount(0)
  await dialog.getByRole('checkbox', { name: 'Extras · Sin regla', exact: true }).check()
  await expect(selected.locator('.recipe-cost-total strong')).toHaveText('Incompleto')
  await expect(selected).toContainText('opciones sin regla de ingredientes')
  await expect(comparison).toContainText('No disponible')
  await page.screenshot({ path: 'test-results/recipe-modifier-cost.png', fullPage: true })
})
