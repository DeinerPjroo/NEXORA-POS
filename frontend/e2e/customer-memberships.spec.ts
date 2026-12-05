import { test, expect } from '@playwright/test'
import { fixtureWorkspace, readApi, writeApi } from './helpers'

test('Membresías: programa real, asignación con respuesta perdida y cancelación histórica', async ({
  page,
}) => {
  test.setTimeout(90_000)
  await fixtureWorkspace(page, 'Membresías de clientes')
  const context = await readApi<{ branches: { id: number }[] }>(page, 'customers/context')
  const customer = await writeApi<{ data: { id: number } }>(page, 'POST', 'customers', {
    idempotency_key: crypto.randomUUID(),
    branch_id: context.branches[0].id,
    name: 'Laura Club',
    phone: '3001234567',
  })
  await page.goto('/admin/clientes')
  await page.getByRole('button', { name: 'Consultar', exact: true }).click()
  await page.getByRole('button', { name: 'Gestionar membresía', exact: true }).click()
  await page.getByRole('button', { name: 'Nuevo programa', exact: true }).click()
  const program = page.getByRole('dialog', { name: 'Nuevo programa de membresía', exact: true })
  await program.getByLabel('Nombre del programa', { exact: true }).fill('Club Louis')
  await program.getByLabel('Código del programa', { exact: true }).fill('CLUB_LOUIS')
  await program
    .getByLabel('Descripción del programa', { exact: true })
    .fill('Registro propio del restaurante')
  await program.getByLabel('Motivo del programa', { exact: true }).fill('Crear programa autorizado')
  await program.getByRole('button', { name: 'Guardar programa', exact: true }).click()
  await expect(program).not.toBeVisible()
  const editor = page.getByRole('dialog', { name: 'Gestionar membresía', exact: true })
  await expect(editor.getByText('Club Louis · CLUB_LOUIS', { exact: true })).toBeVisible()
  await editor
    .getByLabel('Vigente hasta (opcional)', { exact: true })
    .fill(`${new Date().getUTCFullYear() + 1}-12-31`)
  await editor
    .getByLabel('Motivo de membresía', { exact: true })
    .fill('Asignación autorizada por cliente')
  const sent: string[] = []
  let lose = true
  await page.route(`**/api/v1/customers/${customer.data.id}/memberships`, async (route) => {
    if (route.request().method() !== 'POST') return route.continue()
    sent.push(route.request().postData()!)
    if (lose) {
      lose = false
      await route.fetch()
      await route.abort('failed')
    } else await route.continue()
  })
  await editor.getByRole('button', { name: 'Guardar membresía', exact: true }).click()
  await expect(editor.getByLabel('Motivo de membresía', { exact: true })).toBeDisabled()
  await editor.getByRole('button', { name: 'Reintentar membresía', exact: true }).click()
  await expect(editor).not.toBeVisible()
  expect(sent).toHaveLength(2)
  expect(sent[0]).toBe(sent[1])
  const section = page.getByRole('region', { name: 'Membresía del cliente', exact: true })
  await expect(section.getByText('Vigente · Club Louis', { exact: true })).toBeVisible()
  await section.getByRole('button', { name: 'Gestionar membresía', exact: true }).click()
  await editor.getByLabel('Acción de membresía', { exact: true }).selectOption('cancel')
  await editor
    .getByLabel('Motivo de membresía', { exact: true })
    .fill('Cancelación solicitada por cliente')
  await editor.getByRole('button', { name: 'Guardar membresía', exact: true }).click()
  await expect(editor).not.toBeVisible()
  await expect(section.getByText('Cancelada · Club Louis', { exact: true })).toBeVisible()
  const saved = await readApi<{
    state: string
    meta: { total: number }
    customer: { revision: number }
  }>(page, `customers/${customer.data.id}/memberships`)
  expect(saved.state).toBe('cancelled')
  expect(saved.meta.total).toBe(2)
  expect(saved.customer.revision).toBe(3)
})
