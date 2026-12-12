import { test, expect } from '@playwright/test'
import { fixtureWorkspace, readApi } from './helpers'

test('registro de terminales conserva reintento exacto y permite desactivar', async ({ page }) => {
  test.setTimeout(90000)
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

  let bindingLost = false
  const bindingPayloads: unknown[] = []
  await page.route('**/api/v1/pos-terminals/*/binding', async (route) => {
    bindingPayloads.push(route.request().postDataJSON())
    if (!bindingLost) {
      bindingLost = true
      await route.fetch()
      await route.abort('failed')
      return
    }
    await route.continue()
  })
  await page.getByRole('button', { name: 'Vincular navegador a Caja mostrador' }).click()
  let binding = page.getByRole('dialog', { name: 'Vincular este navegador' })
  await binding.getByLabel('Motivo de la vinculacion').fill('Puesto de caja autorizado')
  await binding.getByLabel('Confirmo el cambio de vinculacion de esta terminal.').check()
  await binding.getByRole('button', { name: 'Confirmar vinculacion' }).click()
  await expect(binding.getByRole('button', { name: 'Reintentar vinculacion' })).toBeVisible()
  await expect(binding.getByLabel('Motivo de la vinculacion')).toBeDisabled()
  await binding.getByRole('button', { name: 'Reintentar vinculacion' }).click()
  await expect(binding).not.toBeVisible()
  expect(bindingPayloads[0]).toEqual(bindingPayloads[1])
  await expect(page.getByRole('status').filter({ hasText: 'Este navegador:' })).toContainText(
    'Caja mostrador',
  )
  const cookie = (await page.context().cookies()).find((c) => c.name === 'NEXORA-POS-DEVICE')
  expect(cookie?.httpOnly).toBe(true)
  expect(cookie?.sameSite).toBe('Lax')
  expect(cookie?.path).toBe('/api/v1')
  await page.screenshot({ path: 'test-results/terminal-binding.png', fullPage: true })
  await page.getByRole('button', { name: 'Revocar vinculacion de Caja mostrador' }).click()
  const revoke = page.getByRole('dialog', { name: 'Revocar vinculacion' })
  await revoke.getByLabel('Motivo de la vinculacion').fill('Cambio de equipo')
  await revoke.getByLabel('Confirmo el cambio de vinculacion de esta terminal.').check()
  await revoke.getByRole('button', { name: 'Confirmar revocacion' }).click()
  await expect(revoke).not.toBeVisible()
  expect((await readApi<{ data: unknown }>(page, 'pos-terminals/current')).data).toBeNull()
  await page.getByRole('button', { name: 'Vincular navegador a Caja mostrador' }).click()
  binding = page.getByRole('dialog', { name: 'Vincular este navegador' })
  await binding.getByLabel('Motivo de la vinculacion').fill('Nuevo turno en el equipo')
  await binding.getByLabel('Confirmo el cambio de vinculacion de esta terminal.').check()
  await binding.getByRole('button', { name: 'Confirmar vinculacion' }).click()
  await expect(binding).not.toBeVisible()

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
  expect(result.data[0]).toMatchObject({ is_active: false, revision: 5 })
  expect((await readApi<{ data: unknown }>(page, 'pos-terminals/current')).data).toBeNull()
})
