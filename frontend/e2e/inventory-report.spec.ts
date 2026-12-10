import { test, expect } from '@playwright/test'
import { fixtureWorkspace, readApi, writeApi } from './helpers'

test('Existencias actuales separa unidades y referencia sin cambiar stock', async ({ page }) => {
  test.setTimeout(120_000)
  await fixtureWorkspace(page, 'Reporte de existencias')
  const { branches } = await readApi<{ branches: { id: number }[] }>(page, 'operations/context')
  const branch = branches[0].id
  const { data: item } = await writeApi<{ data: { id: number } }>(page, 'POST', 'inventory/items', {
    idempotency_key: crypto.randomUUID(),
    name: 'Harina reporte',
    code: 'HAR-INV-REP',
    unit: 'kg',
  })
  await writeApi(page, 'POST', 'inventory/items', {
    idempotency_key: crypto.randomUUID(),
    name: 'Vasos reporte',
    code: 'VAS-INV-REP',
    unit: 'unit',
  })
  await writeApi(page, 'POST', `inventory/items/${item.id}/movements`, {
    idempotency_key: crypto.randomUUID(),
    branch_id: branch,
    revision: 0,
    expected_quantity: '0',
    quantity: '1.25',
    direction: 'in',
    reason: 'Entrada fisica de prueba',
  })
  await page.goto('/inventario')
  await page.getByRole('link', { name: 'Reportes de inventario', exact: true }).click()
  await page.getByLabel('Unidad', { exact: true }).selectOption('kg')
  await page.getByLabel('Umbral solo para esta consulta', { exact: true }).fill('2')
  await page.getByLabel('Saldo registrado', { exact: true }).selectOption('low')
  await page.getByRole('button', { name: 'Consultar', exact: true }).click()
  const table = page.getByRole('table', { name: 'Existencias por insumo', exact: true })
  await expect(table).toContainText('Harina reporte')
  await expect(table).toContainText('1.2500')
  await expect(table).toContainText('Bajo referencia')
  await page.getByRole('button', { name: 'Preparar reporte Excel', exact: true }).click()
  const [download] = await Promise.all([
    page.waitForEvent('download'),
    page.getByRole('button', { name: 'Descargar Excel', exact: true }).click(),
  ])
  expect(download.suggestedFilename()).toMatch(/nexora-existencias-.*\.xlsx$/)
  await page.getByRole('button', { name: 'Ver para imprimir / PDF', exact: true }).click()
  const printable = page.locator('.operational-print-root')
  await expect(printable).toContainText('Existencias actuales al consultar; sin periodo historico.')
  await expect(printable).toContainText('1.2500')
  await expect(printable).not.toContainText('Tipo de método')
  await page.getByRole('button', { name: 'Cerrar vista', exact: true }).click()
  await page.getByLabel('Unidad', { exact: true }).selectOption('')
  await expect(page.getByRole('button', { name: 'Descargar Excel', exact: true })).toHaveCount(0)
  await expect(page.getByLabel('Umbral solo para esta consulta', { exact: true })).toBeDisabled()
  await page.getByRole('button', { name: 'Consultar', exact: true }).click()
  await expect(table.getByRole('row')).toHaveCount(3)
  await expect(
    page.getByRole('table', { name: 'Totales de existencias por unidad', exact: true }),
  ).toContainText('Sin referencia')
  await page.screenshot({ path: 'test-results/inventory-report.png', fullPage: true })
  await page.setViewportSize({ width: 390, height: 844 })
  await expect
    .poll(() => page.evaluate(() => document.documentElement.scrollWidth <= innerWidth))
    .toBe(true)
  const balance = await readApi<{ data: { quantity: string; revision: number } }>(
    page,
    `inventory/items/${item.id}/balance?branch_id=${branch}`,
  )
  expect(balance.data.quantity).toBe('1.2500')
  expect(balance.data.revision).toBe(1)
})
