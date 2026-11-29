import { test, expect } from '@playwright/test'
import { fixtureWorkspace, readApi, writeApi } from './helpers'

test('Plazos por sucursal: reintento exacto y desactivacion sin cambiar pedidos existentes', async ({
  page,
}) => {
  test.setTimeout(150_000)
  const errors: string[] = []
  page.on('pageerror', (e) => errors.push(e.message))
  await fixtureWorkspace(page, 'Plazos de domicilios')
  const branch = (await readApi<{ branches: { id: number }[] }>(page, 'operations/context'))
    .branches[0].id
  await page.goto('/terminal/domicilios')
  await page.getByRole('button', { name: 'Plazos', exact: true }).click()
  const modal = page.getByRole('dialog', { name: 'Plazo de nuevos domicilios', exact: true })
  await modal.getByLabel('Plazo en minutos', { exact: true }).fill('30')
  await modal.getByLabel('Motivo del cambio de plazo').fill('Plazo operativo confirmado')
  const payloads: string[] = []
  await page.route('**/api/v1/deliveries/deadline-settings', async (route) => {
    if (route.request().method() !== 'PUT') return route.continue()
    payloads.push(route.request().postData()!)
    const response = await route.fetch()
    if (payloads.length === 1) await route.abort('failed')
    else await route.fulfill({ response })
  })
  await modal.getByRole('button', { name: 'Guardar plazo', exact: true }).click()
  await expect(modal.getByRole('button', { name: 'Reintentar mismo plazo' })).toBeVisible()
  await expect(modal.getByRole('button', { name: 'Volver', exact: true })).toBeDisabled()
  await expect(modal.getByLabel('Plazo en minutos', { exact: true })).toBeDisabled()
  await modal.getByRole('button', { name: 'Reintentar mismo plazo' }).click()
  await expect(modal).toHaveCount(0)
  expect(payloads).toHaveLength(2)
  expect(payloads[0]).toBe(payloads[1])
  const category = await writeApi<{ id: number }>(page, 'POST', 'categories', {
    name: 'Carta',
    color: '#7255db',
    is_active: true,
  })
  const { data: product } = await writeApi<{ data: { id: number } }>(page, 'POST', 'products', {
    name: 'Pizza plazo',
    sku: 'PLAZO',
    category_id: category.id,
    sale_price: '18000',
    currency: 'COP',
    is_active: true,
    is_available: true,
  })
  const { data: order } = await writeApi<{ data: { id: number } }>(page, 'POST', 'orders', {
    idempotency_key: crypto.randomUUID(),
    branch_id: branch,
    channel: 'delivery',
    currency: 'COP',
    delivery: { recipient_name: 'Ana plazo', phone: '3001234567', address: 'Calle de prueba 123' },
    items: [
      { product_id: product.id, product_revision: 1, quantity: 1, expected_unit_price: '18000' },
    ],
  })
  await page.getByRole('button', { name: 'Actualizar domicilios', exact: true }).click()
  const tile = page.getByRole('button', {
    name: `Ver domicilio de Ana plazo, pedido #${order.id}`,
    exact: true,
  })
  await expect(tile).toContainText('Plazo:')
  await page.getByRole('button', { name: 'Plazos', exact: true }).click()
  await modal.getByLabel('Plazo en minutos', { exact: true }).fill('')
  await modal.getByLabel('Motivo del cambio de plazo').fill('Desactivar solo futuros pedidos')
  await modal.getByRole('button', { name: 'Guardar plazo', exact: true }).click()
  await expect(modal).toHaveCount(0)
  await expect(tile).toContainText('Plazo:')
  expect(
    (
      await readApi<{ data: { minutes: number | null; revision: number } }>(
        page,
        `deliveries/deadline-settings?branch_id=${branch}`,
      )
    ).data,
  ).toEqual({ minutes: null, revision: 2 })
  expect(errors).toEqual([])
})
