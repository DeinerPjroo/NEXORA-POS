import { test, expect } from '@playwright/test'
import { fixtureWorkspace, readApi, writeApi } from './helpers'

test('Reglas comerciales: tamaño, adicional por porción y desglose de pedido', async ({ page }) => {
  test.setTimeout(150_000)
  await page.setViewportSize({ width: 1440, height: 900 })
  await fixtureWorkspace(page, 'Recetas comerciales')
  const category = await writeApi<{ id: number }>(page, 'POST', 'categories', {
    name: 'Carta',
    color: '#7258df',
    is_active: true,
  })
  const { data: product } = await writeApi<{ data: { id: number } }>(page, 'POST', 'products', {
    name: 'Pizza',
    sku: 'PIZZA',
    category_id: category.id,
    sale_price: '18000',
    currency: 'COP',
    is_active: true,
    is_available: true,
  })
  const { data: variant } = await writeApi<{ data: { id: number } }>(
    page,
    'POST',
    `products/${product.id}/variants`,
    {
      product_revision: 1,
      currency: 'COP',
      name: 'Familiar',
      sku: 'FAMILIAR',
      sale_price: '30000',
      is_active: true,
      is_available: true,
    },
  )
  const { data: group } = await writeApi<{ data: { id: number } }>(
    page,
    'POST',
    `products/${product.id}/modifier-groups`,
    {
      idempotency_key: crypto.randomUUID(),
      product_revision: 2,
      currency: 'COP',
      name: 'Adicionales',
      kind: 'addon',
      min_select: 0,
      max_select: 1,
      is_active: true,
      options: [{ name: 'Extra queso', extra_price: '1000', is_active: true }],
    },
  )
  const { data: commercial } = await readApi<{ data: { options: { id: number }[] } }>(
    page,
    `recipes/product-options/${product.id}`,
  )
  await writeApi(page, 'POST', 'inventory/items', {
    idempotency_key: crypto.randomUUID(),
    name: 'Queso',
    code: 'QUESO',
    unit: 'kg',
  })
  await page.goto('/admin/recetas')
  await page.getByRole('button', { name: 'Nueva receta', exact: true }).click()
  const dialog = page.getByRole('dialog', { name: 'Nueva receta', exact: true })
  await dialog.getByRole('button', { name: 'Pizza', exact: true }).click()
  await dialog.getByLabel('Tamaño o variante', { exact: true }).selectOption(String(variant.id))
  await dialog.getByLabel('Nombre de la receta', { exact: true }).fill('Familiar con queso')
  await dialog.getByLabel('Rendimiento final', { exact: true }).fill('2')
  await dialog.getByLabel('Porciones por rendimiento', { exact: true }).fill('2')
  await dialog.getByRole('button', { name: 'Queso · Kilogramos', exact: true }).click()
  await dialog.getByLabel('Cantidad de Queso', { exact: true }).fill('500')
  await dialog.getByLabel('Unidad de Queso', { exact: true }).selectOption('g')
  await dialog
    .getByText('Reglas de adicionales y exclusiones · 0 configuradas', { exact: true })
    .click()
  await dialog
    .getByLabel('Opción comercial', { exact: true })
    .selectOption(String(commercial.options[0].id))
  await dialog.getByRole('button', { name: 'Configurar opción', exact: true }).click()
  await expect(dialog.getByRole('button', { name: 'Guardar versión', exact: true })).toBeDisabled()
  const rule = dialog.locator('.recipe-rule-card').first()
  await rule.getByRole('button', { name: 'Añadir ingrediente a la regla', exact: true }).click()
  await rule.getByRole('button', { name: 'Queso · Kilogramos', exact: true }).click()
  await rule.getByLabel('Cantidad de regla 1 efecto 1', { exact: true }).fill('50')
  await rule.getByLabel('Unidad de regla 1 efecto 1', { exact: true }).selectOption('g')
  await dialog
    .getByLabel('Motivo del cambio', { exact: true })
    .fill('Cantidades confirmadas por tamaño')
  await page.setViewportSize({ width: 390, height: 844 })
  expect(await dialog.locator('fieldset').evaluate((el) => el.scrollWidth <= el.clientWidth)).toBe(
    true,
  )
  await page.setViewportSize({ width: 1440, height: 900 })
  await rule.scrollIntoViewIfNeeded()
  await page.screenshot({ path: 'test-results/recipe-commercial-editor.png' })
  let lose = true
  const sent: string[] = []
  await page.route('**/api/v1/recipes', async (route) => {
    if (route.request().method() !== 'POST') return route.continue()
    sent.push(route.request().postData()!)
    if (lose) {
      lose = false
      await route.fetch()
      await route.abort('failed')
    } else await route.continue()
  })
  await dialog.getByRole('button', { name: 'Guardar versión', exact: true }).click()
  await dialog.getByRole('button', { name: 'Reintentar exactamente', exact: true }).click()
  await expect(dialog).not.toBeVisible()
  expect(sent).toHaveLength(2)
  expect(sent[0]).toBe(sent[1])
  const { branches } = await readApi<{ branches: { id: number }[] }>(page, 'operations/context')
  const { data: order } = await writeApi<{ data: { id: number } }>(page, 'POST', 'orders', {
    idempotency_key: crypto.randomUUID(),
    branch_id: branches[0].id,
    currency: 'COP',
    channel: 'takeaway',
    items: [
      {
        product_id: product.id,
        variant_id: variant.id,
        product_revision: 3,
        expected_unit_price: '31000',
        quantity: 2,
        modifiers: [{ group_id: group.id, option_ids: [commercial.options[0].id] }],
      },
    ],
  })
  await page.getByRole('button', { name: 'Ingredientes de un pedido', exact: true }).click()
  const preview = page.getByRole('dialog', { name: 'Ingredientes de un pedido', exact: true })
  await preview.getByLabel('Número de pedido', { exact: true }).fill(String(order.id))
  await preview.getByRole('button', { name: 'Consultar ingredientes', exact: true }).click()
  await expect(preview.getByText('Configuración completa', { exact: true })).toBeVisible()
  await expect(preview.getByRole('cell', { name: '0.6 kg', exact: true })).toBeVisible()
  const { data: recipes } = await readApi<{
    data: { current: { modifier_rules: { effects: unknown[] }[] } }[]
  }>(page, 'recipes')
  expect(recipes).toHaveLength(1)
  expect(recipes[0].current.modifier_rules[0].effects).toHaveLength(1)
})
