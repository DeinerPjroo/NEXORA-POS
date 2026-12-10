import { test, expect } from '@playwright/test'
import { fixtureWorkspace, readApi, writeApi } from './helpers'
test('Lot report distinguishes unverified stock and reuses trace history and exports', async ({
  page,
}) => {
  test.setTimeout(120_000)
  await fixtureWorkspace(page, 'Lotes reportados')
  const { branches } = await readApi<{ branches: { id: number }[] }>(page, 'operations/context')
  const branch = branches[0].id
  const { data: item } = await writeApi<{ data: { id: number } }>(page, 'POST', 'inventory/items', {
    idempotency_key: crypto.randomUUID(),
    name: 'Harina trazable',
    code: 'LOT-REP',
    unit: 'kg',
  })
  const { data: receipt } = await writeApi<{ data: { id: number } }>(
    page,
    'POST',
    `inventory/items/${item.id}/lot-receipts`,
    {
      idempotency_key: crypto.randomUUID(),
      branch_id: branch,
      revision: 0,
      expected_quantity: '0',
      quantity: '2',
      lot_code: 'TRAZA-01',
      expires_on: null,
      expected_timezone: 'America/Bogota',
      confirmed_received: true,
      reason: 'Recepcion fisica verificada',
    },
  )
  await page.goto('/admin/inventario/reportes')
  await page.getByRole('link', { name: 'Lotes y vencimientos', exact: true }).click()
  await page.getByRole('button', { name: 'Consultar', exact: true }).click()
  const table = page.getByRole('table', { name: 'Recepciones y saldos por lote', exact: true })
  await expect(table).toContainText('Sin verificar')
  await expect(table).toContainText('TRAZA-01')
  await writeApi(page, 'POST', `inventory/lot-receipts/${receipt.id}/allocations`, {
    idempotency_key: crypto.randomUUID(),
    revision: 1,
    expected_quantity: '2',
    lot_revision: 0,
    expected_lot_quantity: '0',
    quantity: '1',
    confirmed_quantity: true,
    reason: 'Asignacion fisica comprobada',
  })
  await page.getByRole('button', { name: 'Consultar', exact: true }).click()
  await expect(table).toContainText('1.0000')
  await page.getByRole('button', { name: 'Ver historial de TRAZA-01', exact: true }).click()
  const dialog = page.getByRole('dialog')
  await expect(dialog).toContainText('Asignacion fisica comprobada')
  await dialog.getByRole('button', { name: 'Cerrar', exact: true }).click()
  await page.getByRole('button', { name: 'Preparar reporte Excel', exact: true }).click()
  const [download] = await Promise.all([
    page.waitForEvent('download'),
    page.getByRole('button', { name: 'Descargar Excel', exact: true }).click(),
  ])
  expect(download.suggestedFilename()).toMatch(/nexora-lotes-.*\.xlsx$/)
  await page.getByRole('button', { name: 'Ver para imprimir / PDF', exact: true }).click()
  await expect(page.locator('.operational-print-root')).toContainText(
    'Recepciones historicas y saldos asignados actuales al consultar.',
  )
  await page.getByRole('button', { name: 'Cerrar vista', exact: true }).click()
  await page.getByLabel('Saldo asignado', { exact: true }).selectOption('unverified')
  await page.getByRole('button', { name: 'Consultar', exact: true }).click()
  await expect(table.getByRole('row')).toHaveCount(1)
  await page.getByLabel('Saldo asignado', { exact: true }).selectOption('all')
  await page.getByRole('button', { name: 'Consultar', exact: true }).click()
  await page.screenshot({ path: 'test-results/lot-report.png', fullPage: true })
  await page.setViewportSize({ width: 390, height: 844 })
  await expect
    .poll(() => page.evaluate(() => document.documentElement.scrollWidth <= innerWidth))
    .toBe(true)
})
