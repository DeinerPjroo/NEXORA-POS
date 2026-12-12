import { test, expect } from '@playwright/test'
import { fixtureWorkspace, readApi } from './helpers'

test('registro de terminales conserva reintento exacto y permite desactivar', async ({ page }) => {
  await fixtureWorkspace(page, 'Terminales registradas')
  await page.goto('/sucursales')
  await page.getByRole('button', { name: 'Terminales POS', exact: true }).click()
  await page.getByRole('button', { name: 'Registrar terminal', exact: true }).click()
  const dialog = page.getByRole('dialog', { name: 'Registrar terminal POS' })
  await dialog.getByLabel('Nombre de la terminal').fill('Caja mostrador')
  await dialog.getByLabel('Sucursal', { exact: true }).selectOption({ index: 1 })
  await dialog.getByLabel('Confirmo los datos y el estado de esta terminal.').check()
  const payloads: unknown[] = []
  let lost = false
  await page.route('**/api/v1/pos-terminals', async (route) => {
    if (route.request().method() !== 'POST') return route.continue()
    payloads.push(route.request().postDataJSON())
    if (!lost) {
      lost = true
      await route.fetch()
      await route.abort('failed')
      return
    }
    await route.continue()
  })
  await dialog.getByRole('button', { name: 'Guardar terminal' }).click()
  await expect(dialog.getByRole('button', { name: 'Reintentar registro' })).toBeVisible()
  await expect(dialog.getByLabel('Nombre de la terminal')).toBeDisabled()
  await dialog.getByRole('button', { name: 'Reintentar registro' }).click()
  await expect(dialog).not.toBeVisible()
  expect(payloads).toHaveLength(2)
  expect(payloads[0]).toEqual(payloads[1])
  const table = page.getByRole('table', { name: 'Terminales registradas' })
  await expect(table.getByRole('row')).toHaveCount(2)
  await expect(table).toContainText('Caja mostrador')
  await page.screenshot({ path: 'test-results/terminal-registry.png', fullPage: true })
  await page.getByRole('button', { name: 'Editar terminal Caja mostrador' }).click()
  const editor = page.getByRole('dialog', { name: 'Editar terminal' })
  await editor.getByLabel('Terminal activa').uncheck()
  await editor.getByLabel('Confirmo los datos y el estado de esta terminal.').check()
  await editor.getByRole('button', { name: 'Guardar terminal' }).click()
  await expect(editor).not.toBeVisible()
  await expect(table).toContainText('Inactiva')
  const result = await readApi<{ data: { is_active: boolean; revision: number }[] }>(
    page,
    'pos-terminals',
  )
  expect(result.data).toHaveLength(1)
  expect(result.data[0]).toMatchObject({ is_active: false, revision: 2 })
})
