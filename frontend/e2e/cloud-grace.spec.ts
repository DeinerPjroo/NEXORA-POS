import { test, expect } from '@playwright/test'
import { fixtureCloud } from './cloud-helpers'
import { fixtureWorkspace, readApi } from './helpers'

test('explicit grace preserves expiry, replays a lost response and is superseded by renewal', async ({
  page,
}) => {
  test.setTimeout(90_000)
  await fixtureWorkspace(page, `Gracia ${crypto.randomUUID().slice(0, 8)}`)
  const company = (await readApi<{ company: { id: number } }>(page, 'auth/me')).company
  const user = await fixtureCloud(company.id)
  await page.goto('/cloud')
  await page.getByLabel('Correo de plataforma', { exact: true }).fill(user.email)
  await page.getByLabel('Contrasena de plataforma', { exact: true }).fill(user.password)
  await page.getByRole('button', { name: 'Entrar a Nexora Cloud', exact: true }).click()
  await expect(
    page.getByRole('heading', { name: 'Bienvenido a Nexora Cloud', exact: true }),
  ).toBeVisible()
  await page.goto(`/cloud/empresas/${company.id}`)
  await page.getByRole('button', { name: 'Licencia comercial', exact: true }).click()
  const license = page.getByRole('article', { name: 'Licencia comercial registrada', exact: true })
  await expect(
    license.getByRole('heading', { name: 'Sin cobertura vigente', exact: true }),
  ).toBeVisible()
  await page.getByRole('button', { name: 'Suscripcion de empresa', exact: true }).click()
  await expect(
    page.getByRole('heading', { name: 'Plan gracia fixture / Vencida', exact: true }),
  ).toBeVisible()
  await page.getByRole('button', { name: 'Conceder gracia', exact: true }).click()
  const dialog = page.getByRole('dialog', { name: 'Conceder gracia', exact: true })
  await dialog.getByLabel('Dias de gracia', { exact: true }).fill('3')
  await dialog.getByLabel('Motivo de gracia', { exact: true }).fill('Gracia manual de prueba')
  await dialog
    .getByRole('checkbox', { name: 'Confirmo los dias y el motivo de la gracia.', exact: true })
    .check()
  await page.screenshot({ path: 'test-results/cloud-subscription-grace.png', fullPage: true })
  const attempts: unknown[] = []
  await page.route(`**/api/v1/cloud/companies/${company.id}/subscription/graces`, async (route) => {
    if (route.request().method() !== 'POST') return route.continue()
    attempts.push(route.request().postDataJSON())
    const response = await route.fetch()
    if (attempts.length === 1) {
      await response.dispose()
      return route.abort('failed')
    }
    await route.fulfill({ response })
  })
  await dialog.getByRole('button', { name: 'Confirmar gracia', exact: true }).click()
  await expect(dialog.getByRole('button', { name: 'Reintentar gracia', exact: true })).toBeVisible()
  await expect(dialog.getByLabel('Dias de gracia', { exact: true })).toBeDisabled()
  await dialog.getByRole('button', { name: 'Reintentar gracia', exact: true }).click()
  await expect(dialog).toHaveCount(0)
  expect(attempts).toHaveLength(2)
  expect(attempts[1]).toEqual(attempts[0])
  await expect(page.getByRole('article', { name: 'Gracia comercial', exact: true })).toContainText(
    'Vigente',
  )
  await expect(license.getByRole('heading', { name: 'Gracia vigente', exact: true })).toBeVisible()
  await expect(license.getByRole('list', { name: 'Modulos de licencia' })).toContainText('pos')
  await expect(
    page.getByRole('heading', { name: 'Plan gracia fixture / Vencida', exact: true }),
  ).toBeVisible()
  await expect(page.getByRole('button', { name: 'Conceder gracia', exact: true })).toBeDisabled()
  await page.getByRole('button', { name: 'Historial de gracias', exact: true }).click()
  await expect(
    page
      .getByRole('table', { name: 'Historial de gracias', exact: true })
      .getByText('Gracia manual de prueba', { exact: false }),
  ).toBeVisible()
  await page.getByRole('button', { name: 'Renovar suscripcion', exact: true }).click()
  const renewal = page.getByRole('dialog', { name: 'Renovar suscripcion', exact: true })
  await renewal.getByLabel('Motivo de renovacion', { exact: true }).fill('Renovar durante gracia')
  await renewal
    .getByRole('checkbox', { name: 'Confirmo el plan, periodo e importe indicados.', exact: true })
    .check()
  await renewal.getByRole('button', { name: 'Confirmar renovacion', exact: true }).click()
  await expect(renewal).toHaveCount(0)
  await expect(page.getByRole('article', { name: 'Gracia comercial', exact: true })).toContainText(
    'Sustituida',
  )
  await expect(
    page.getByRole('heading', { name: 'Plan gracia fixture / Activa', exact: true }),
  ).toBeVisible()
  await expect(license.getByRole('heading', { name: 'Periodo vigente', exact: true })).toBeVisible()
  await page.screenshot({ path: 'test-results/cloud-company-license.png', fullPage: true })
  expect(
    (await readApi<{ commercial_access: { state: string } }>(page, 'auth/me')).commercial_access
      .state,
  ).toBe('enabled')
  await page.setViewportSize({ width: 390, height: 844 })
  await expect
    .poll(() => page.evaluate(() => document.documentElement.scrollWidth <= innerWidth))
    .toBe(true)
})
