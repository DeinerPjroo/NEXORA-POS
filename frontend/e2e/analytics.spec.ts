import { test, expect } from '@playwright/test'
import { fixtureWorkspace } from './helpers'

test('Analytics directory filters existing reports and reuses financial exports on demand', async ({
  page,
}) => {
  test.setTimeout(120_000)
  await fixtureWorkspace(page, 'Analytics restaurante')
  const reports: string[] = []
  page.on('request', (r) => {
    if (r.url().includes('/report?')) reports.push(r.url())
  })
  await page.goto('/admin/analytics')
  await expect(page.getByRole('heading', { name: 'Tu restaurante, en perspectiva' })).toBeVisible()
  await expect(page.locator('.analytics-card')).toHaveCount(23)
  expect(reports).toHaveLength(0)
  await page.getByRole('button', { name: 'Inventario', exact: true }).click()
  await expect(page.locator('.analytics-card')).toHaveCount(3)
  await page.getByRole('searchbox', { name: 'Buscar reportes' }).fill('vencimientos')
  await expect(page.locator('.analytics-card')).toHaveCount(1)
  await page.getByRole('link', { name: 'Abrir Lotes y vencimientos', exact: true }).click()
  await expect(
    page.getByRole('heading', { name: 'Lotes y vencimientos', exact: true }),
  ).toBeVisible()
  await page.goBack()
  await expect(page.getByRole('searchbox', { name: 'Buscar reportes' })).toHaveValue('vencimientos')
  await page.getByRole('searchbox', { name: 'Buscar reportes' }).fill('')
  await page.getByRole('button', { name: 'Todos', exact: true }).click()
  await page.getByRole('button', { name: 'Abrir Ventas con descuentos', exact: true }).click()
  const selected = page.getByRole('region', { name: 'Reporte seleccionado' })
  await expect(selected.getByLabel('Solo ventas con descuento')).toBeChecked()
  expect(reports).toHaveLength(0)
  const dates = selected.locator('input[type="date"]')
  await dates.nth(0).fill('2026-12-01')
  await dates.nth(1).fill('2026-12-10')
  await selected.getByRole('button', { name: /Aplicar per.odo al reporte/ }).click()
  await page.getByRole('button', { name: 'Preparar reporte Excel', exact: true }).click()
  await expect(page.getByRole('button', { name: 'Descargar Excel', exact: true })).toBeVisible()
  expect(reports.some((u) => u.includes('discounts_only=1'))).toBe(true)
  await selected.getByRole('button', { name: 'Cerrar reporte', exact: true }).click()
  await page.screenshot({ path: 'test-results/analytics-desktop.png', fullPage: true })
  await page.setViewportSize({ width: 390, height: 844 })
  await expect
    .poll(() => page.evaluate(() => document.documentElement.scrollWidth <= innerWidth))
    .toBe(true)
})

test('Analytics lists only authorized reports and cannot open a forbidden financial selection', async ({
  page,
}) => {
  await fixtureWorkspace(page, 'Analytics inventario', ['inventory.view'])
  await page.goto('/admin/analytics?report=sales')
  await expect(page.locator('.analytics-card')).toHaveCount(3)
  await expect(page.getByRole('region', { name: 'Reporte seleccionado' })).toHaveCount(0)
  await expect(
    page.getByRole('link', { name: 'Abrir Rentabilidad estimada de ingredientes' }),
  ).toHaveCount(0)
  const denied = await page.request.get(
    '/api/v1/finance/sales/report?from=2026-12-01&to=2026-12-10',
    { headers: { Origin: 'http://127.0.0.1:5199', Accept: 'application/json' } },
  )
  expect(denied.status()).toBe(403)
})
