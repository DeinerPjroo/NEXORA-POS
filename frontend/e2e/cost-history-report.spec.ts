import { test, expect } from '@playwright/test'
import { fixtureWorkspace, readApi, writeApi } from './helpers'

test('Historial consolidado conserva registros, vigencias y exporta el filtro', async ({
  page,
}) => {
  test.setTimeout(120_000)
  await fixtureWorkspace(page, 'Historial de referencias')
  const context = await readApi<{
    branches: { id: number }[]
    timezone: string
    business_date: string
  }>(page, 'recipe-costs/context')
  const { data: item } = await writeApi<{ data: { id: number } }>(page, 'POST', 'inventory/items', {
    idempotency_key: crypto.randomUUID(),
    name: 'Harina historial',
    code: 'HAR-HIST',
    unit: 'kg',
  })
  for (const [revision, value] of ['10000', '0', null].entries()) {
    await writeApi(page, 'POST', `recipe-costs/items/${item.id}`, {
      idempotency_key: crypto.randomUUID(),
      branch_id: context.branches[0].id,
      revision,
      currency: 'COP',
      expected_timezone: context.timezone,
      effective_on: '2000-01-01',
      unit_cost: value,
      source: 'Referencia de prueba',
      reason: 'Costo registrado de prueba',
    })
  }
  await page.goto('/admin/recetas/costos')
  await page.getByRole('link', { name: 'Historial consolidado de costos', exact: true }).click()
  await page.getByLabel('Registro desde', { exact: true }).fill(context.business_date)
  await page.getByLabel('Registro hasta', { exact: true }).fill(context.business_date)
  await page.getByRole('button', { name: 'Consultar', exact: true }).click()
  const table = page.getByRole('table', { name: 'Historial de costos', exact: true })
  await expect(table.getByRole('row')).toHaveCount(4)
  await expect(table).toContainText('Desconocido')
  await expect(table).toContainText('2000-01-01')
  await expect(table).toContainText('$ 0,00')
  await page.getByRole('button', { name: 'Preparar reporte Excel', exact: true }).click()
  const [download] = await Promise.all([
    page.waitForEvent('download'),
    page.getByRole('button', { name: 'Descargar Excel', exact: true }).click(),
  ])
  expect(download.suggestedFilename()).toMatch(/nexora-historial-costos-.*\.xlsx$/)
  await page.getByRole('button', { name: 'Ver para imprimir / PDF', exact: true }).click()
  await expect(page.locator('.operational-print-root')).toContainText('10000.0000')
  await expect(page.locator('.operational-print-root')).toContainText('2000-01-01')
  await page.getByRole('button', { name: 'Cerrar vista', exact: true }).click()
  await page.screenshot({ path: 'test-results/cost-history-report.png', fullPage: true })
  await page.getByLabel('Nombre registrado del insumo', { exact: true }).fill('inexistente')
  await expect(page.getByRole('button', { name: 'Descargar Excel', exact: true })).toHaveCount(0)
  await page.getByRole('button', { name: 'Consultar', exact: true }).click()
  await expect(page.getByText('No hay registros en este periodo.', { exact: true })).toBeVisible()
})
