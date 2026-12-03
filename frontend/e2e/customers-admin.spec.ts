import { test, expect } from '@playwright/test'
import { fixtureWorkspace, readApi } from './helpers'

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
