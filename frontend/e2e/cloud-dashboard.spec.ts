import { test, expect } from '@playwright/test'
import { fixtureCloud } from './cloud-helpers'

test('Cloud dashboard keeps current debt separate from period collections', async ({ page }) => {
  const user = await fixtureCloud()
  const errors: string[] = []
  page.on('pageerror', (e) => errors.push(e.message))
  await page.goto('/cloud')
  await page.getByLabel('Correo de plataforma', { exact: true }).fill(user.email)
  await page.getByLabel('Contrasena de plataforma', { exact: true }).fill(user.password)
  await page.getByRole('button', { name: 'Entrar a Nexora Cloud', exact: true }).click()
  const dashboard = page.getByRole('region', { name: 'Resumen financiero SaaS' })
  await expect(dashboard).toBeVisible()
  const contracts = dashboard.getByRole('article', { name: 'Ingresos recurrentes contractuales' })
  await expect(contracts).toBeVisible()
  const currentContracts = (await contracts.textContent())!
  await dashboard.getByLabel('Dashboard desde').fill('2000-01-01')
  await dashboard.getByLabel('Dashboard hasta').fill('2000-01-01')
  await dashboard.getByRole('button', { name: 'Consultar actividad SaaS', exact: true }).click()
  await expect(dashboard.getByText('0 documentos emitidos en el periodo').first()).toBeVisible()
  await expect(dashboard).toContainText('Saldo pendiente actual')
  await expect(contracts).toHaveText(currentContracts)
  await expect(dashboard.getByRole('alert')).toHaveCount(0)
  await page.screenshot({ path: 'test-results/cloud-dashboard.png', fullPage: true })
  expect(errors).toEqual([])
})
