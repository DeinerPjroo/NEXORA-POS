import { test, expect } from '@playwright/test'
import { fixtureCloud, writeCloud } from './cloud-helpers'
import { fixtureWorkspace, readApi } from './helpers'

test('Cloud dashboard keeps current debt separate from period collections', async ({ page }) => {
  await fixtureWorkspace(page, 'Evolucion comercial SaaS')
  const { company } = await readApi<{ company: { id: number } }>(page, 'auth/me')
  const user = await fixtureCloud(company.id)
  const errors: string[] = []
  page.on('pageerror', (e) => errors.push(e.message))
  await page.goto('/cloud')
  await page.getByLabel('Correo de plataforma', { exact: true }).fill(user.email)
  await page.getByLabel('Contrasena de plataforma', { exact: true }).fill(user.password)
  await page.getByRole('button', { name: 'Entrar a Nexora Cloud', exact: true }).click()
  await expect(
    page.getByRole('heading', { name: 'Bienvenido a Nexora Cloud', exact: true }),
  ).toBeVisible()
  const periods = await page.request.get(
    `/api/v1/cloud/companies/${company.id}/subscription/history`,
  )
  expect(periods.ok()).toBe(true)
  const source = (await periods.json()).data[0]
  const today = new Intl.DateTimeFormat('en-CA', { timeZone: source.timezone }).format(new Date())
  const base = `companies/${company.id}/billing`
  const document = await writeCloud<{ data: { id: number } }>(page, 'POST', base, {
    operation_id: crypto.randomUUID(),
    source_event_id: source.id,
    expected_amount: source.amount,
    expected_currency: source.currency,
    concept: 'Evolucion comercial de prueba',
    due_on: today,
    observations: null,
    confirmed: true,
  })
  await writeCloud(page, 'POST', `${base}/${document.data.id}/entries`, {
    operation_id: crypto.randomUUID(),
    kind: 'payment',
    revision: 1,
    expected_due: source.amount,
    currency: source.currency,
    amount: '4.00',
    method: 'cash',
    reason: 'Prueba de evolucion',
    observations: null,
    confirmed: true,
  })
  await page.reload()
  const dashboard = page.getByRole('region', { name: 'Resumen financiero SaaS' })
  await expect(dashboard).toBeVisible()
  const evolution = dashboard.getByRole('article', {
    name: `Evolucion financiera ${source.currency}`,
  })
  await expect(evolution).toBeVisible()
  await evolution.getByLabel(`Serie financiera ${source.currency}`).selectOption('billed')
  await expect(evolution.getByRole('img')).toBeVisible()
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
  await expect(evolution).toContainText('Sin importes en la serie seleccionada durante el periodo.')
  await evolution.getByText(`Ver importes diarios exactos · ${source.currency}`).click()
  await expect(evolution.getByRole('table').getByRole('row')).toHaveCount(2)
  await expect(
    portfolio.getByRole('article', { name: 'Evolucion de altas empresariales' }),
  ).toContainText('Sin altas en el periodo.')
  await expect(contracts).toHaveText(currentContracts)
  await expect(dashboard.getByRole('alert')).toHaveCount(0)
  await page.screenshot({ path: 'test-results/cloud-dashboard.png', fullPage: true })
  expect(errors).toEqual([])
})
