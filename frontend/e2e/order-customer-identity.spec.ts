import { test, expect } from '@playwright/test'
import { fixtureWorkspace, readApi, writeApi } from './helpers'

test('Recogida: seleccionar libreta, cambiar cliente con reintento y conservar productos', async ({
  page,
}) => {
  test.setTimeout(100_000)
  await fixtureWorkspace(page, 'Clientes en Terminal')
  const context = await readApi<{ branches: { id: number }[] }>(page, 'customers/context')
  const branch = context.branches[0].id
  const first = await writeApi<{ data: { id: number } }>(page, 'POST', 'customers', {
    idempotency_key: crypto.randomUUID(),
    branch_id: branch,
    name: 'Laura Libreta',
    phone: '3001111111',
  })
  const second = await writeApi<{ data: { id: number } }>(page, 'POST', 'customers', {
    idempotency_key: crypto.randomUUID(),
    branch_id: branch,
    name: 'Carlos Libreta',
    phone: '3002222222',
  })
  const category = await writeApi<{ id: number }>(page, 'POST', 'categories', {
    name: 'Carta',
    color: '#7258df',
    is_active: true,
  })
  await writeApi(page, 'POST', 'products', {
    name: 'Pizza libreta',
    sku: 'BOOK-POS',
    category_id: category.id,
    sale_price: '18000',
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
    tip_enabled: false,
  })
  const registers = await readApi<{ data: { id: number }[] }>(page, 'cash/registers')
  await writeApi(page, 'POST', `cash/registers/${registers.data[0].id}/open`, {
    idempotency_key: crypto.randomUUID(),
    opening_amount: '100',
    currency: 'COP',
  })
  await page.goto('/terminal/recogidas')
  await page.getByRole('button', { name: 'Agregar Pizza libreta', exact: true }).click()
  await page.getByRole('button', { name: 'Cliente', exact: true }).click()
  const form = page.getByRole('group', { name: 'Datos del cliente y pedido', exact: true })
  await expect(form).toBeVisible()
  await form.getByLabel('Buscar cliente en libreta', { exact: true }).fill('Laura')
  await form.getByRole('button', { name: 'Laura Libreta · 3001111111', exact: true }).click()
  await expect(form.getByLabel('Nombre del cliente', { exact: true })).toHaveValue('Laura Libreta')
  await expect(form.getByLabel('Nombre del cliente', { exact: true })).toHaveAttribute(
    'readonly',
    '',
  )
  await form.getByRole('button', { name: 'Cerrar detalles', exact: true }).click()
  await page.getByRole('button', { name: 'GUARDAR RECOGIDA', exact: true }).click()
  await expect(page.getByRole('button', { name: 'Nueva recogida', exact: true })).toBeEnabled()
  const orders = await readApi<{ data: { id: number; subtotal: string }[] }>(page, 'orders')
  expect(orders.data).toHaveLength(1)
  const id = orders.data[0].id
  await expect
    .poll(
      async () =>
        (await readApi<{ data: { book_customer: { id: number } } }>(page, `orders/${id}/customer`))
          .data.book_customer.id,
    )
    .toBe(first.data.id)
  await page.getByRole('button', { name: 'Cliente', exact: true }).click()
  const editor = page.getByRole('region', { name: 'Editar cliente del pedido', exact: true })
  await editor.getByRole('button', { name: 'Usar nombre libre', exact: true }).click()
  await editor.getByLabel('Buscar cliente en libreta', { exact: true }).fill('Carlos')
  await editor.getByRole('button', { name: 'Carlos Libreta · 3002222222', exact: true }).click()
  await editor
    .getByLabel('Motivo del cambio', { exact: true })
    .fill('Cambiar responsable de recogida')
  let lose = true
  const bodies: string[] = []
  await page.route(`**/api/v1/orders/${id}/customer`, async (route) => {
    if (route.request().method() !== 'PUT') return route.continue()
    bodies.push(route.request().postData()!)
    if (lose) {
      lose = false
      await route.fetch()
      await route.abort('failed')
    } else await route.continue()
  })
  await editor.getByRole('button', { name: 'Guardar cambios', exact: true }).click()
  await expect(editor.getByLabel('Motivo del cambio', { exact: true })).toBeDisabled()
  await editor.getByRole('button', { name: 'Reintentar cambio', exact: true }).click()
  await expect(editor).not.toBeVisible()
  expect(bodies).toHaveLength(2)
  expect(bodies[0]).toBe(bodies[1])
  const saved = await readApi<{ data: { book_customer: { id: number } } }>(
    page,
    `orders/${id}/customer`,
  )
  expect(saved.data.book_customer.id).toBe(second.data.id)
  const updated = await readApi<{ data: { subtotal: string; items: unknown[] } }>(
    page,
    `orders/${id}`,
  )
  expect(updated.data.subtotal).toBe(orders.data[0].subtotal)
  expect(updated.data.items).toHaveLength(1)
})
