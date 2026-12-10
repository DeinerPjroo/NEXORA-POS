import { test, expect } from '@playwright/test'
import { readFile } from 'node:fs/promises'
import type { Sale } from '../src/features/sales/types'
import { fixtureWorkspace, readApi, writeApi } from './helpers'
test('Productos vendidos: cantidades originales y devoluciones separadas', async ({
  page,
}, testInfo) => {
  test.setTimeout(150_000)
  await fixtureWorkspace(page, 'Oliva Historial')
  const category = await writeApi<{ id: number }>(page, 'POST', 'categories', {
    name: 'Menú',
    color: '#8271FF',
    is_active: true,
  })
  const product = await writeApi<{ data: { id: number } }>(page, 'POST', 'products', {
    name: 'Menú de historial',
    sku: 'HIST-1',
    category_id: category.id,
    sale_price: '100.01',
    currency: 'COP',
    is_active: true,
    is_available: true,
  })
  await writeApi(page, 'PUT', 'sales/settings', {
    revision: 1,
    confirmed: true,
    tax_mode: 'none',
    tax_name: 'Prueba',
    tax_rate: '0',
  })
  const bank = await writeApi<{ data: { id: number } }>(page, 'POST', 'payment-methods', {
    idempotency_key: crypto.randomUUID(),
    name: 'Transferencia histórica',
    code: 'bank',
    kind: 'non_cash',
    is_active: true,
  })
  const registers = await readApi<{ data: { id: number; branch_id: number }[] }>(
    page,
    'cash/registers',
  )
  const session = await writeApi<{ data: { id: number } }>(
    page,
    'POST',
    `cash/registers/${registers.data[0].id}/open`,
    { idempotency_key: crypto.randomUUID(), opening_amount: '1000', currency: 'COP' },
  )
  const order = await writeApi<{ data: { id: number } }>(page, 'POST', 'orders', {
    idempotency_key: crypto.randomUUID(),
    branch_id: registers.data[0].branch_id,
    channel: 'takeaway',
    currency: 'COP',
    items: [
      {
        product_id: product.data.id,
        product_revision: 1,
        quantity: 1,
        expected_unit_price: '100.01',
      },
    ],
  })
  const first = await writeApi<{ data: Sale }>(page, 'POST', `orders/${order.data.id}/collect`, {
    idempotency_key: crypto.randomUUID(),
    cash_session_id: session.data.id,
    cash_revision: 1,
    order_revision: 1,
    settings_revision: 2,
    discount_amount: '0',
    payment_amount: '40',
    expected_total: '100.01',
    received_amount: '50',
  })
  const paid = await writeApi<{ data: Sale }>(page, 'POST', `sales/${first.data.id}/payments`, {
    idempotency_key: crypto.randomUUID(),
    cash_session_id: session.data.id,
    cash_revision: 2,
    sale_revision: 2,
    expected_balance: '60.01',
    payments: Array.from({ length: 13 }, (_, index) => ({
      payment_method_id: bank.data.id,
      method_revision: 1,
      amount: index === 12 ? '0.01' : '5',
      received_amount: index === 12 ? '0.01' : '5',
      reference: index === 0 ? '<script>window.__reportInjected=true</script>' : `BANK-${index}`,
    })),
  })
  await writeApi(page, 'POST', `sales/${paid.data.id}/refunds`, {
    idempotency_key: crypto.randomUUID(),
    cash_session_id: session.data.id,
    cash_revision: 15,
    sale_revision: 3,
    expected_refundable: '100.01',
    reason: 'Devolución parcial antes de consultar historial',
    refunds: [
      { payment_id: paid.data.payments[0].id, amount: '10' },
      { payment_id: paid.data.payments[1].id, amount: '1', reference: 'DEV-HIST-1' },
    ],
  })
  await writeApi(page, 'PUT', `payment-methods/${bank.data.id}`, {
    revision: 1,
    name: 'Transferencia archivada',
    is_active: false,
  })
  await page.goto('/ventas')
  await page.locator('summary').filter({ hasText: 'Productos vendidos' }).click()
  const panel = page
    .locator('details')
    .filter({ has: page.locator('summary').filter({ hasText: 'Productos vendidos' }) })
  const today = new Intl.DateTimeFormat('en-CA', {
    timeZone: 'America/Bogota',
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
  }).format(new Date())
  await panel.getByLabel('Productos desde', { exact: true }).fill(today)
  await panel.getByLabel('Productos hasta', { exact: true }).fill(today)
  await panel.getByRole('button', { name: 'Aplicar período al reporte', exact: true }).click()
  const report = page.getByRole('region', { name: 'Reporte completo de productos', exact: true })
  await report.getByRole('button', { name: 'Preparar reporte Excel', exact: true }).click()
  await expect(report.getByText(/1 producto/)).toBeVisible()
  await expect(
    report.getByRole('table', { name: 'Devoluciones de ventas sin asignar' }),
  ).toContainText('11.0000')
  const downloaded = page.waitForEvent('download')
  await report.getByRole('button', { name: 'Descargar Excel', exact: true }).click()
  const file = await downloaded
  expect(file.suggestedFilename()).toBe(`nexora-productos-${today}-${today}.xlsx`)
  const path = testInfo.outputPath('productos.xlsx')
  await file.saveAs(path)
  expect((await readFile(path)).subarray(0, 2).toString()).toBe('PK')
  await report.getByRole('button', { name: 'Ver para imprimir / PDF', exact: true }).click()
  const preview = page.getByRole('dialog', {
    name: 'Vista para imprimir o guardar PDF',
    exact: true,
  })
  const rows = preview
    .getByRole('table', { name: 'Detalle imprimible de productos' })
    .locator('tbody tr')
  await expect(rows).toHaveCount(1)
  await expect(rows.locator('td').nth(5)).toHaveText('1')
  await expect(rows.locator('td').nth(7)).toHaveText('100.0100')
  await expect(
    preview.getByRole('table', { name: 'Devoluciones de ventas sin asignar' }),
  ).toContainText('11.0000')
  const pdf = await page.pdf({
    path: testInfo.outputPath('productos.pdf'),
    preferCSSPageSize: true,
  })
  expect(pdf.subarray(0, 5).toString()).toBe('%PDF-')
  await preview.getByRole('button', { name: 'Cerrar vista', exact: true }).click()
  await panel.getByLabel('Agrupar productos', { exact: true }).selectOption('category')
  await panel.getByRole('button', { name: 'Aplicar período al reporte', exact: true }).click()
  const grouped = page.getByRole('region', { name: 'Reporte completo de categorías', exact: true })
  await grouped.getByRole('button', { name: 'Preparar reporte Excel', exact: true }).click()
  await expect(grouped.getByText(/1 categoría/)).toBeVisible()
  const categoryDownload = page.waitForEvent('download')
  await grouped.getByRole('button', { name: 'Descargar Excel', exact: true }).click()
  const categoryFile = await categoryDownload
  expect(categoryFile.suggestedFilename()).toBe(`nexora-categorias-${today}-${today}.xlsx`)
  await categoryFile.saveAs(testInfo.outputPath('categorias.xlsx'))
  await grouped.getByRole('button', { name: 'Ver para imprimir / PDF', exact: true }).click()
  const categoryRows = preview
    .getByRole('table', { name: 'Detalle imprimible de categorías' })
    .locator('tbody tr')
  await expect(categoryRows).toHaveCount(1)
  await expect(categoryRows.locator('td').nth(3)).toHaveText('1')
  await expect(categoryRows.locator('td').nth(5)).toHaveText('100.0100')
  const categoryPdf = await page.pdf({
    path: testInfo.outputPath('categorias.pdf'),
    preferCSSPageSize: true,
  })
  expect(categoryPdf.subarray(0, 5).toString()).toBe('%PDF-')
})
