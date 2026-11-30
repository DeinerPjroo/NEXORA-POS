import { test, expect } from '@playwright/test'
import { fixtureWorkspace, readApi, writeApi } from './helpers'

test('Costos: registro real, reintento exacto, historial y desconocido distinto de cero', async ({
  page,
}) => {
  test.setTimeout(150_000)
  await page.setViewportSize({ width: 1440, height: 900 })
  await fixtureWorkspace(page, 'Costos de ingredientes')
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
  const { data: item } = await writeApi<{ data: { id: number } }>(page, 'POST', 'inventory/items', {
    idempotency_key: crypto.randomUUID(),
    name: 'Harina',
    code: 'HARINA',
    unit: 'kg',
  })
  const { data: recipe } = await writeApi<{ data: { recipe_id: number; id: number } }>(
    page,
    'POST',
    'recipes',
    {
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
      reason: 'Receta aprobada',
      ingredients: [{ inventory_item_id: item.id, quantity: '250', unit: 'g' }],
    },
  )
  await page.goto('/admin/recetas')
  await page.getByRole('link', { name: 'Costos de insumos', exact: true }).click()
  await expect(page.getByRole('cell', { name: 'Desconocido', exact: true })).toBeVisible()
  await page.getByRole('button', { name: 'Registrar costo', exact: true }).click()
  const editor = page.getByRole('dialog', { name: 'Registrar costo · Harina', exact: true })
  await editor.getByLabel('Costo por unidad base', { exact: true }).fill('10000')
  await editor.getByLabel('Fuente del costo', { exact: true }).fill('Compra de prueba documentada')
  await editor
    .getByLabel('Motivo del registro', { exact: true })
    .fill('Primera referencia autorizada')
  let lose = true
  const sent: string[] = []
  await page.route(`**/api/v1/recipe-costs/items/${item.id}`, async (route) => {
    if (route.request().method() !== 'POST') return route.continue()
    sent.push(route.request().postData()!)
    if (lose) {
      lose = false
      await route.fetch()
      await route.abort('failed')
    } else await route.continue()
  })
  await editor.getByRole('button', { name: 'Guardar costo', exact: true }).click()
  await expect(editor.getByLabel('Costo por unidad base', { exact: true })).toBeDisabled()
  await editor.getByRole('button', { name: 'Reintentar exactamente', exact: true }).click()
  await expect(editor).not.toBeVisible()
  expect(sent).toHaveLength(2)
  expect(sent[0]).toBe(sent[1])
  await page.getByRole('button', { name: 'Historial', exact: true }).click()
  const history = page.getByRole('dialog', { name: 'Historial de costos · Harina', exact: true })
  await expect(history.getByText(/Revisión 1/)).toBeVisible()
  await history.getByRole('button', { name: 'Cerrar', exact: true }).click()
  await page.getByRole('link', { name: 'Volver a recetas', exact: true }).click()
  await page.getByRole('button', { name: 'Calcular costo', exact: true }).click()
  const estimate = page.getByRole('dialog', { name: 'Costo estimado de receta', exact: true })
  await expect(estimate.locator('.recipe-cost-total strong')).toContainText('2.500')
  await page.screenshot({ path: 'test-results/recipe-cost-estimate.png' })
  await estimate.getByRole('button', { name: 'Cerrar', exact: true }).click()
  await page.getByRole('link', { name: 'Costos de insumos', exact: true }).click()
  for (const unknown of [true, false]) {
    await page.getByRole('button', { name: 'Registrar costo', exact: true }).click()
    await editor.getByLabel('Costo desconocido', { exact: true }).setChecked(unknown)
    if (!unknown) await editor.getByLabel('Costo por unidad base', { exact: true }).fill('0')
    await editor
      .getByLabel('Fuente del costo', { exact: true })
      .fill('Revision de fuente documentada')
    await editor
      .getByLabel('Motivo del registro', { exact: true })
      .fill(unknown ? 'Sin costo confiable' : 'Costo cero confirmado')
    await editor.getByRole('button', { name: 'Guardar costo', exact: true }).click()
    await expect(editor).not.toBeVisible()
    const { branches } = await readApi<{ branches: { id: number }[] }>(page, 'recipe-costs/context')
    const { data: cost } = await readApi<{
      data: { complete: boolean; total_cost: string | null }
    }>(
      page,
      `recipe-costs/recipes/${recipe.recipe_id}/versions/${recipe.id}?branch_id=${branches[0].id}`,
    )
    expect(cost.complete).toBe(!unknown)
    expect(cost.total_cost).toBe(unknown ? null : '0.0000')
  }
})
