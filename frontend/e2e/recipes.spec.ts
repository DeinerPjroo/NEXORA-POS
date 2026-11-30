import { test, expect } from '@playwright/test'
import { fixtureWorkspace, readApi, writeApi } from './helpers'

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
  await dialog.getByRole('button', { name: 'Pizza de prueba', exact: true }).click()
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
