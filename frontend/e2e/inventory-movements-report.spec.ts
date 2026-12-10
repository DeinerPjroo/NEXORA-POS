import { test, expect } from '@playwright/test'
import { fixtureWorkspace, readApi, writeApi } from './helpers'
test('Consolidated kardex filters and exports real movements without changing stock', async ({
  page,
}) => {
  test.setTimeout(120_000)
  await fixtureWorkspace(page, 'Kardex consolidado')
  const { branches } = await readApi<{ branches: { id: number }[] }>(page, 'operations/context')
  const branch = branches[0].id
  const { data: item } = await writeApi<{ data: { id: number } }>(page, 'POST', 'inventory/items', {
    idempotency_key: crypto.randomUUID(),
    name: 'Harina kardex',
    code: 'KARDEX',
    unit: 'kg',
  })
  await writeApi(page, 'POST', `inventory/items/${item.id}/movements`, {
    idempotency_key: crypto.randomUUID(),
    branch_id: branch,
    revision: 0,
    expected_quantity: '0',
    quantity: '2.25',
    direction: 'in',
    reason: 'Ingreso fisico confirmado',
  })
  await writeApi(page, 'POST', `inventory/items/${item.id}/counts`, {
    idempotency_key: crypto.randomUUID(),
    branch_id: branch,
    revision: 1,
    expected_quantity: '2.25',
    counted_quantity: '2.25',
    confirmed_count: true,
    reason: 'Conteo real sin diferencia',
  })
  await page.goto('/admin/inventario/reportes')
  await page.getByRole('link', { name: 'Movimientos y kardex consolidado', exact: true }).click()
  await page.getByRole('button', { name: 'Consultar', exact: true }).click()
  const table = page.getByRole('table', { name: 'Kardex consolidado', exact: true })
  await expect(table.getByRole('row')).toHaveCount(3)
  await expect(table).toContainText('Harina kardex')
  await expect(table).toContainText('Conteo real sin diferencia')
  await expect(table).toContainText('nombre actual')
  await expect(
    page.getByRole('region', { name: 'Reporte completo de movimientos de inventario' }),
  ).not.toContainText('2000 ventas')
  await page.getByRole('button', { name: 'Preparar reporte Excel', exact: true }).click()
  const [download] = await Promise.all([
    page.waitForEvent('download'),
    page.getByRole('button', { name: 'Descargar Excel', exact: true }).click(),
  ])
  expect(download.suggestedFilename()).toMatch(/nexora-kardex-.*\.xlsx$/)
  await page.getByRole('button', { name: 'Ver para imprimir / PDF', exact: true }).click()
  await expect(page.locator('.operational-print-root')).toContainText(
    'Totales del filtro completo por unidad',
  )
  await page.getByRole('button', { name: 'Cerrar vista', exact: true }).click()
  await page.getByLabel('Tipo de evento', { exact: true }).selectOption('count')
  await expect(page.getByRole('button', { name: 'Descargar Excel', exact: true })).toHaveCount(0)
  await page.getByRole('button', { name: 'Consultar', exact: true }).click()
  await expect(table.getByRole('row')).toHaveCount(2)
  await page.screenshot({ path: 'test-results/kardex-report.png', fullPage: true })
  await page.setViewportSize({ width: 390, height: 844 })
  await expect
    .poll(() => page.evaluate(() => document.documentElement.scrollWidth <= innerWidth))
    .toBe(true)
  const balance = await readApi<{ data: { quantity: string; revision: number } }>(
    page,
    `inventory/items/${item.id}/balance?branch_id=${branch}`,
  )
  expect(balance.data.quantity).toBe('2.2500')
  expect(balance.data.revision).toBe(2)
})
