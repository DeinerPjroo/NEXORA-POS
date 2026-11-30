import { test, expect } from '@playwright/test'
import { fixtureWorkspace, readApi, writeApi } from './helpers'

test('Subrecetas: rendimiento virtual y referencia fija desde producto', async ({ page }) => {
  test.setTimeout(120_000)
  await fixtureWorkspace(page, 'Subrecetas virtuales')
  const category = await writeApi<{ id: number }>(page, 'POST', 'categories', {
    name: 'Pizzas',
    color: '#7258df',
    is_active: true,
  })
  await writeApi(page, 'POST', 'products', {
    category_id: category.id,
    name: 'Pizza salsa',
    sku: 'PIZZA',
    sale_price: '18000',
    currency: 'COP',
    is_active: true,
    is_available: true,
  })
  await writeApi(page, 'POST', 'inventory/items', {
    idempotency_key: crypto.randomUUID(),
    name: 'Tomate',
    code: 'TOMATE',
    unit: 'kg',
  })
  await page.goto('/admin/recetas')
  await page.getByRole('button', { name: 'Subrecetas virtuales', exact: true }).click()
  await page.getByRole('button', { name: 'Nueva subreceta', exact: true }).click()
  const sub = page.getByRole('dialog', { name: 'Nueva subreceta', exact: true })
  await expect(sub.getByLabel('Buscar producto', { exact: true })).toHaveCount(0)
  await sub.getByLabel('Nombre de la receta', { exact: true }).fill('Salsa virtual')
  await sub.getByLabel('Rendimiento final', { exact: true }).fill('5')
  await sub.getByLabel('Unidad de rendimiento', { exact: true }).selectOption('kg')
  await sub.getByRole('button', { name: 'Tomate · Kilogramos', exact: true }).click()
  await sub.getByLabel('Cantidad de Tomate', { exact: true }).fill('10')
  await sub.getByLabel('Motivo del cambio', { exact: true }).fill('Preparacion base documentada')
  await sub.getByRole('button', { name: 'Guardar versión', exact: true }).click()
  await expect(sub).not.toBeVisible()
  await page.getByRole('button', { name: 'Recetas de productos', exact: true }).click()
  await page.getByRole('button', { name: 'Nueva receta', exact: true }).click()
  const recipe = page.getByRole('dialog', { name: 'Nueva receta', exact: true })
  await recipe.getByRole('button', { name: 'Pizza salsa', exact: true }).click()
  await recipe.getByLabel('Nombre de la receta', { exact: true }).fill('Pizza con salsa')
  await recipe.getByRole('button', { name: 'Salsa virtual · v1 · Kilogramos', exact: true }).click()
  await recipe.getByLabel('Cantidad de subreceta 1', { exact: true }).fill('80')
  await recipe.getByLabel('Unidad de subreceta 1', { exact: true }).selectOption('g')
  await recipe.getByLabel('Motivo del cambio', { exact: true }).fill('Ochenta gramos por pizza')
  await recipe.getByRole('button', { name: 'Guardar versión', exact: true }).click()
  await expect(recipe).not.toBeVisible()
  await page.getByRole('button', { name: 'Ver versiones', exact: true }).click()
  const history = page.getByRole('dialog', { name: 'Versiones · Pizza salsa', exact: true })
  await history.getByText(/Versión 1 · Pizza con salsa/).click()
  await history.getByRole('button', { name: 'Desglosar ingredientes', exact: true }).click()
  await expect(history.getByText('Tomate: 0.160000000000 kg', { exact: true })).toBeVisible()
})

test('Recetas: crear, reintentar sin duplicar, editar e historial real', async ({ page }) => {
  test.setTimeout(120_000)
  await fixtureWorkspace(page, 'Recetas base')
  const category = await writeApi<{ id: number }>(page, 'POST', 'categories', {
    name: 'Pizzas',
    color: '#7258df',
    is_active: true,
  })
  await writeApi(page, 'POST', 'products', {
    category_id: category.id,
    name: 'Pizza de prueba',
    sku: 'PIZZA',
    sale_price: '18000',
    currency: 'COP',
    is_active: true,
    is_available: true,
  })
  await writeApi(page, 'POST', 'inventory/items', {
    idempotency_key: crypto.randomUUID(),
    name: 'Harina',
    code: 'HARINA',
    unit: 'kg',
  })
  await page.goto('/admin/recetas')
  await page.getByRole('button', { name: 'Nueva receta', exact: true }).click()
  const dialog = page.getByRole('dialog', { name: 'Nueva receta', exact: true })
  await page.setViewportSize({ width: 1440, height: 900 })
  await expect(dialog.locator('.recipe-option-grid button').first()).toBeVisible()
  await expect(
    dialog.getByRole('button', { name: 'Harina · Kilogramos', exact: true }),
  ).toBeVisible()
  expect(await dialog.evaluate((el) => el.scrollWidth <= el.clientWidth)).toBe(true)
  expect((await dialog.boundingBox())!.width).toBeGreaterThan(1000)
  await page.screenshot({ path: 'test-results/recipe-editor-desktop.png' })
  await page.setViewportSize({ width: 390, height: 844 })
  expect(await dialog.evaluate((el) => el.scrollWidth <= el.clientWidth)).toBe(true)
  expect(await dialog.locator('fieldset').evaluate((el) => el.scrollWidth <= el.clientWidth)).toBe(
    true,
  )
  const saveBox = await dialog
    .getByRole('button', { name: 'Guardar versión', exact: true })
    .boundingBox()
  expect(saveBox!.y + saveBox!.height).toBeLessThanOrEqual(844)
  await page.screenshot({ path: 'test-results/recipe-editor-mobile.png' })
  await page.setViewportSize({ width: 1440, height: 900 })
  await dialog.getByRole('button', { name: 'Pizza de prueba', exact: true }).click()
  await expect(dialog.getByRole('button', { name: 'Cambiar producto', exact: true })).toBeVisible()
  await expect(dialog.getByLabel('Buscar producto', { exact: true })).toHaveCount(0)
  await dialog.getByLabel('Nombre de la receta', { exact: true }).fill('Base de pizza')
  await dialog.getByRole('button', { name: 'Harina · Kilogramos', exact: true }).click()
  await dialog.getByLabel('Cantidad de Harina', { exact: true }).fill('250')
  await dialog.getByLabel('Unidad de Harina', { exact: true }).selectOption('g')
  await dialog.getByLabel('Motivo del cambio', { exact: true }).fill('Receta de prueba aprobada')
  let first = true
  const payloads: string[] = []
  await page.route('**/api/v1/recipes', async (route) => {
    if (route.request().method() !== 'POST') return route.continue()
    payloads.push(route.request().postData()!)
    if (first) {
      first = false
      await route.fetch()
      await route.abort('failed')
    } else await route.continue()
  })
  await dialog.getByRole('button', { name: 'Guardar versión', exact: true }).click()
  await expect(
    dialog.getByRole('button', { name: 'Reintentar exactamente', exact: true }),
  ).toBeVisible()
  await expect(dialog.getByLabel('Nombre de la receta', { exact: true })).toBeDisabled()
  await dialog.getByRole('button', { name: 'Reintentar exactamente', exact: true }).click()
  await expect(dialog).not.toBeVisible()
  expect(payloads).toHaveLength(2)
  expect(payloads[0]).toBe(payloads[1])
  await page.getByRole('button', { name: 'Editar', exact: true }).click()
  const edit = page.getByRole('dialog', { name: 'Editar receta', exact: true })
  await edit.getByLabel('Cantidad de Harina', { exact: true }).fill('300')
  await edit.getByLabel('Motivo del cambio', { exact: true }).fill('Ajuste de rendimiento')
  await edit.getByRole('button', { name: 'Guardar versión', exact: true }).click()
  await expect(edit).not.toBeVisible()
  await page.getByRole('button', { name: 'Ver versiones', exact: true }).click()
  const history = page.getByRole('dialog', { name: 'Versiones · Pizza de prueba', exact: true })
  await history.getByText(/Versión 1 · Base de pizza/).click()
  await expect(history.getByRole('cell', { name: '0.2500 kg', exact: true })).toBeVisible()
  await history.getByText(/Versión 2 · Base de pizza/).click()
  await expect(history.getByRole('cell', { name: '0.3000 kg', exact: true })).toBeVisible()
  const list = await readApi<{ data: { revision: number }[] }>(page, 'recipes')
  expect(list.data[0].revision).toBe(2)
})
