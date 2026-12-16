import { test, expect } from '@playwright/test'
import { fixtureCloud } from './cloud-helpers'
import { fixtureWorkspace, readApi } from './helpers'

test('Cloud shows real usage with legacy access and expired license separately', async ({
  page,
}) => {
  test.setTimeout(120_000)
  const errors: string[] = []
  page.on('pageerror', (e) => errors.push(e.message))
  await fixtureWorkspace(page, 'Consumo comercial real')
  const company = (await readApi<{ company: { id: number } }>(page, 'auth/me')).company
  const user = await fixtureCloud()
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
    license.getByRole('heading', { name: 'Sin contrato registrado', exact: true }),
  ).toBeVisible()
  const usage = license.getByRole('table', { name: 'Uso operativo actual', exact: true })
  await expect(usage.getByRole('row').filter({ hasText: 'Sucursales' })).toContainText('1')
  await expect(usage.getByRole('row').filter({ hasText: 'Empleados' })).toContainText('0')
  await expect(usage.getByRole('row').filter({ hasText: 'Terminales' })).toContainText('0')
  const rights = license.getByRole('table', { name: 'Derechos efectivos de licencia', exact: true })
  await expect(rights.getByRole('row').filter({ hasText: 'Terminal POS' })).toContainText(
    'Compatibilidad sin contrato',
  )
  await fixtureCloud(company.id)
  await page.getByRole('button', { name: 'Actualizar licencia', exact: true }).click()
  await expect(
    license.getByRole('heading', { name: 'Sin cobertura vigente', exact: true }),
  ).toBeVisible()
  await expect(rights.getByRole('row').filter({ hasText: 'Terminal POS' })).toContainText(
    'Sin autorizacion vigente',
  )
  await expect(usage.getByRole('row').filter({ hasText: 'Sucursales' })).toContainText('1')
  await page.screenshot({ path: 'test-results/cloud-license-usage.png', fullPage: true })
  expect(errors).toEqual([])
})
