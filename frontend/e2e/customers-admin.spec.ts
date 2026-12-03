import { test, expect } from '@playwright/test'
import { fixtureWorkspace, readApi, writeApi } from './helpers'

test('Clientes Admin: reintento exacto, archivo e historial sin duplicar libreta', async ({
  page,
}) => {
  test.setTimeout(90_000)
  await fixtureWorkspace(page, 'Clientes administrativos')
  await page.goto('/admin/clientes')
  await page.getByRole('button', { name: 'Nuevo cliente', exact: true }).click()
  const dialog = page.getByRole('dialog', { name: 'Nuevo cliente', exact: true })
  await dialog.getByLabel('Nombre del cliente', { exact: true }).fill('Laura Cliente')
  await dialog.getByLabel('Teléfono del cliente', { exact: true }).fill('3001234567')
  const sent: string[] = []
  let lose = true
  await page.route('**/api/v1/customers', async (route) => {
    if (route.request().method() !== 'POST') return route.continue()
    sent.push(route.request().postData()!)
    if (lose) {
      lose = false
      await route.fetch()
      await route.abort('failed')
    } else await route.continue()
  })
  await dialog.getByRole('button', { name: 'Guardar cliente', exact: true }).click()
  await expect(dialog.getByLabel('Nombre del cliente', { exact: true })).toBeDisabled()
  await dialog.getByRole('button', { name: 'Reintentar guardado', exact: true }).click()
  await expect(dialog).not.toBeVisible()
  expect(sent).toHaveLength(2)
  expect(sent[0]).toBe(sent[1])
  const table = page.getByRole('table', { name: 'Libreta de clientes', exact: true })
  await expect(table.getByText('Laura Cliente', { exact: true })).toBeVisible()
  await table.getByRole('button', { name: 'Editar', exact: true }).click()
  const edit = page.getByRole('dialog', { name: 'Editar cliente', exact: true })
  await edit.getByLabel('Nombre del cliente', { exact: true }).fill('Laura Actualizada')
  await edit.getByRole('checkbox', { name: 'Cliente activo', exact: true }).uncheck()
  await edit.getByRole('button', { name: 'Guardar cliente', exact: true }).click()
  await expect(edit).not.toBeVisible()
  await expect(page.getByText('No hay clientes con estos filtros.', { exact: true })).toBeVisible()
  await page.getByLabel('Estado de clientes', { exact: true }).selectOption('inactive')
  await expect(table.getByText('Laura Actualizada', { exact: true })).toBeVisible()
  await table.getByRole('button', { name: 'Consultar', exact: true }).click()
  const detail = page.getByRole('dialog', { name: 'Detalle del cliente', exact: true })
  await expect(detail.getByText('Sin pedidos vinculados.', { exact: true })).toBeVisible()
  const context = await readApi<{ branches: { id: number }[] }>(page, 'customers/context')
  const customers = await readApi<{ meta: { total: number } }>(
    page,
    `customers?branch_id=${context.branches[0].id}&status=all`,
  )
  expect(customers.meta.total).toBe(1)
})

test('Direcciones Admin: guardar con respuesta perdida, editar, archivar y reactivar', async ({
  page,
}) => {
  test.setTimeout(90_000)
  await fixtureWorkspace(page, 'Direcciones administrativas')
  const context = await readApi<{ branches: { id: number }[] }>(page, 'customers/context')
  const branch = context.branches[0].id
  const customer = await writeApi<{ data: { id: number } }>(page, 'POST', 'customers', {
    idempotency_key: crypto.randomUUID(),
    branch_id: branch,
    name: 'Laura Direcciones',
    phone: '3001234567',
  })
  await page.goto('/admin/clientes')
  await page.getByRole('button', { name: 'Consultar', exact: true }).click()
  await page.getByRole('button', { name: 'Nueva dirección', exact: true }).click()
  const editor = page.getByRole('dialog', { name: 'Nueva dirección', exact: true })
  await expect(editor.getByLabel('Nombre de quien recibe', { exact: true })).toHaveValue(
    'Laura Direcciones',
  )
  await editor.getByLabel('Nombre de la dirección', { exact: true }).fill('Casa')
  await editor.getByLabel('Dirección de entrega', { exact: true }).fill('Calle 10 número 20')
  await editor.getByLabel('Barrio o zona', { exact: true }).fill('Centro')
  const bodies: string[] = []
  let lose = true
  await page.route(`**/api/v1/customers/${customer.data.id}/addresses`, async (route) => {
    if (route.request().method() !== 'POST') return route.continue()
    bodies.push(route.request().postData()!)
    if (lose) {
      lose = false
      await route.fetch()
      await route.abort('failed')
    } else await route.continue()
  })
  await editor.getByRole('button', { name: 'Guardar dirección', exact: true }).click()
  await expect(editor.getByLabel('Dirección de entrega', { exact: true })).toBeDisabled()
  await editor.getByRole('button', { name: 'Reintentar dirección', exact: true }).click()
  await expect(editor).not.toBeVisible()
  expect(bodies).toHaveLength(2)
  expect(bodies[0]).toBe(bodies[1])
  await page.getByRole('button', { name: 'Editar dirección · Casa', exact: true }).click()
  const edit = page.getByRole('dialog', { name: 'Editar dirección', exact: true })
  await expect(edit.getByLabel('Barrio o zona', { exact: true })).toHaveValue('Centro')
  await edit.getByLabel('Dirección de entrega', { exact: true }).fill('Carrera 30 número 40')
  await edit.getByRole('checkbox', { name: 'Dirección activa', exact: true }).uncheck()
  await edit.getByRole('button', { name: 'Guardar dirección', exact: true }).click()
  await expect(edit).not.toBeVisible()
  const book = await readApi<{ data: { addresses: unknown[] }[] }>(
    page,
    `customers?branch_id=${branch}`,
  )
  expect(book.data[0].addresses).toHaveLength(0)
  await page.getByRole('button', { name: 'Editar dirección · Casa', exact: true }).click()
  await expect(edit.getByLabel('Dirección de entrega', { exact: true })).toHaveValue(
    'Carrera 30 número 40',
  )
  await edit.getByRole('checkbox', { name: 'Dirección activa', exact: true }).check()
  await edit.getByRole('button', { name: 'Guardar dirección', exact: true }).click()
  await expect(edit).not.toBeVisible()
  const saved = await readApi<{
    data: { revision: number; addresses: { revision: number; is_active: boolean }[] }
  }>(page, `customers/${customer.data.id}`)
  expect(saved.data.revision).toBe(4)
  expect(saved.data.addresses).toHaveLength(1)
  expect(saved.data.addresses[0]).toMatchObject({ revision: 3, is_active: true })
})
