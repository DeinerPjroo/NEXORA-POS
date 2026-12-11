import { test, expect } from '@playwright/test'
import { fixtureCloud } from './cloud-helpers'
test('Cloud plan drafts keep old versions and retry a lost response without duplicating', async ({
  page,
}) => {
  test.setTimeout(120_000)
  const user = await fixtureCloud()
  await page.goto('/cloud')
  await page.getByLabel('Correo de plataforma', { exact: true }).fill(user.email)
  await page.getByLabel('Contrasena de plataforma', { exact: true }).fill(user.password)
  await page.getByRole('button', { name: 'Entrar a Nexora Cloud', exact: true }).click()
  await page.getByRole('link', { name: 'Planes', exact: true }).click()
  await page.getByRole('button', { name: 'Nuevo plan', exact: true }).click()
  const name = `Plan ${crypto.randomUUID().slice(0, 8)}`
  const editor = page.getByRole('dialog', { name: 'Nuevo borrador de plan', exact: true })
  await expect.poll(async () => (await editor.boundingBox())?.width ?? 0).toBeGreaterThan(800)
  await editor.getByLabel('Nombre del plan', { exact: true }).fill(name)
  await editor.getByLabel('Limite de sucursales', { exact: true }).fill('2')
  await editor.getByRole('checkbox', { name: 'Terminal POS', exact: true }).check()
  await editor.getByRole('checkbox', { name: 'Caja', exact: true }).check()
  await editor.getByLabel('Motivo del cambio', { exact: true }).fill('Crear borrador verificado')
  await editor
    .getByRole('checkbox', { name: 'Confirmo estas condiciones de borrador.', exact: true })
    .check()
  const attempts: unknown[] = []
  await page.route('**/api/v1/cloud/plans', async (route) => {
    if (route.request().method() !== 'POST') return route.continue()
    attempts.push(route.request().postDataJSON())
    const response = await route.fetch()
    if (attempts.length === 1) {
      await response.dispose()
      return route.abort('failed')
    }
    await route.fulfill({ response })
  })
  await editor.getByRole('button', { name: 'Guardar borrador', exact: true }).click()
  await expect(
    editor.getByRole('button', { name: 'Reintentar borrador', exact: true }),
  ).toBeVisible()
  await expect(editor.getByLabel('Nombre del plan', { exact: true })).toBeDisabled()
  await editor.getByRole('button', { name: 'Reintentar borrador', exact: true }).click()
  await expect.poll(() => attempts.length).toBe(2)
  expect(attempts[1]).toEqual(attempts[0])
  const table = page.getByRole('table', { name: 'Planes comerciales', exact: true })
  await expect(table).toContainText(name)
  await page.getByRole('button', { name: `Editar ${name}`, exact: true }).click()
  const edit = page.getByRole('dialog', { name: 'Editar borrador de plan', exact: true })
  await edit.getByLabel('Precio mensual', { exact: true }).fill('1234.56')
  await edit.getByLabel('Motivo del cambio', { exact: true }).fill('Segunda version de prueba')
  await edit
    .getByRole('checkbox', { name: 'Confirmo estas condiciones de borrador.', exact: true })
    .check()
  await page.screenshot({ path: 'test-results/cloud-plan-editor.png', fullPage: true })
  await edit.getByRole('button', { name: 'Guardar borrador', exact: true }).click()
  await expect(table.getByRole('row').filter({ hasText: name })).toContainText('1234.56 COP')
  await page.getByRole('button', { name: `Versiones ${name}`, exact: true }).click()
  const history = page.getByRole('dialog', { name: `Versiones de ${name}`, exact: true })
  await expect(
    history.getByRole('heading', { name: `Version 1: ${name}`, exact: true }).locator('..'),
  ).toContainText('Mensual: Sin definir')
  await expect(
    history.getByRole('heading', { name: `Version 2: ${name}`, exact: true }).locator('..'),
  ).toContainText('1234.56 COP')
  await history.getByRole('button', { name: 'Cerrar', exact: true }).click()
  await page.getByLabel('Buscar plan', { exact: true }).fill(name)
  await page.getByRole('button', { name: 'Buscar planes', exact: true }).click()
  await expect(table.getByRole('row')).toHaveCount(2)
  await page.setViewportSize({ width: 390, height: 844 })
  await expect
    .poll(() => page.evaluate(() => document.documentElement.scrollWidth <= innerWidth))
    .toBe(true)
})
