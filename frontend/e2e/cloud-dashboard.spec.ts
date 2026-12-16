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
  const portfolio = dashboard.getByRole('region', { name: 'Indicadores empresariales Cloud' })
  await expect(portfolio).toBeVisible()
  await expect(portfolio.getByRole('table', { name: 'Distribucion por plan' })).toBeVisible()
  await expect(portfolio.getByRole('table', { name: 'Distribucion por modulo' })).toBeVisible()
  for (const table of await portfolio.getByRole('table').all()) {
    const bounds = await table.evaluate((el) => ({
      right: el.getBoundingClientRect().right,
      parentRight: el.parentElement!.getBoundingClientRect().right,
    }))
    expect(bounds.right).toBeLessThanOrEqual(bounds.parentRight + 1)
  }
  const contracts = dashboard.getByRole('article', { name: 'Ingresos recurrentes contractuales' })
  await expect(contracts).toBeVisible()
  const currentContracts = (await contracts.textContent())!
  await dashboard.getByLabel('Dashboard desde').fill('2000-01-01')
  await dashboard.getByLabel('Dashboard hasta').fill('2000-01-01')
  await dashboard.getByRole('button', { name: 'Consultar actividad SaaS', exact: true }).click()
  await expect(dashboard.getByText('0 documentos emitidos en el periodo').first()).toBeVisible()
  await expect(dashboard).toContainText('Saldo pendiente actual')
  await expect(
    portfolio.getByRole('article', { name: 'Evolucion de altas empresariales' }),
  ).toContainText('Sin altas en el periodo.')
  await expect(contracts).toHaveText(currentContracts)
  await expect(dashboard.getByRole('alert')).toHaveCount(0)
  await page.screenshot({ path: 'test-results/cloud-dashboard.png', fullPage: true })
  expect(errors).toEqual([])
})
