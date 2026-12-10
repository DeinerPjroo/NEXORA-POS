import { test, expect } from '@playwright/test'
import { readFile } from 'node:fs/promises'
import { formatMoney } from '../src/lib/money'
import type { Sale } from '../src/features/sales/types'
import { fixtureWorkspace, readApi, writeApi } from './helpers'
test('Reporte de ventas sin duplicar pagos: filtros, Excel y PDF', async ({ page }, testInfo) => {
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
  await page.locator('summary').filter({ hasText: 'Reporte de ventas' }).click()
  const today = new Intl.DateTimeFormat('en-CA', {
    timeZone: 'America/Bogota',
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
  }).format(new Date())
  await page.getByLabel('Reporte desde', { exact: true }).fill(today)
  await page.getByLabel('Reporte hasta', { exact: true }).fill(today)
  await page.getByLabel('Canal del reporte', { exact: true }).selectOption('takeaway')
  await page.getByRole('button', { name: 'Aplicar período al reporte', exact: true }).click()
  const report = page.getByRole('region', { name: 'Reporte completo de ventas', exact: true })
  await report.getByRole('button', { name: 'Preparar reporte Excel', exact: true }).click()
  await expect(report.getByText(/1 venta/)).toBeVisible()
  await expect(report.getByRole('table', { name: 'Resumen de todas las páginas' })).toContainText(
    formatMoney('89.01'),
  )
  const download = page.waitForEvent('download')
  await report.getByRole('button', { name: 'Descargar Excel', exact: true }).click()
  const file = await download
  expect(file.suggestedFilename()).toBe(`nexora-ventas-${today}-${today}.xlsx`)
  const path = testInfo.outputPath('ventas.xlsx')
  await file.saveAs(path)
  expect((await readFile(path)).subarray(0, 2).toString()).toBe('PK')
  await report.getByRole('button', { name: 'Ver para imprimir / PDF', exact: true }).click()
  const preview = page.getByRole('dialog', {
    name: 'Vista para imprimir o guardar PDF',
    exact: true,
  })
  await expect(
    preview.getByRole('table', { name: 'Detalle imprimible de ventas' }).locator('tbody tr'),
  ).toHaveCount(1)
  await expect(preview.getByRole('table', { name: 'Resumen imprimible' })).toContainText('89.0100')
  const pdf = await page.pdf({ path: testInfo.outputPath('ventas.pdf'), preferCSSPageSize: true })
  expect(pdf.subarray(0, 5).toString()).toBe('%PDF-')
  await preview.getByRole('button', { name: 'Cerrar vista', exact: true }).click()
  await page.getByLabel('Agrupar ventas', { exact: true }).selectOption('employee')
  await page.getByRole('button', { name: 'Aplicar período al reporte', exact: true }).click()
  await report.getByRole('button', { name: 'Preparar reporte Excel', exact: true }).click()
  await expect(report.getByText(/Agrupado por empleado/)).toBeVisible()
  const groupedDownload = page.waitForEvent('download')
  await report.getByRole('button', { name: 'Descargar Excel', exact: true }).click()
  const groupedFile = await groupedDownload
  expect(groupedFile.suggestedFilename()).toBe(`nexora-ventas-empleados-${today}-${today}.xlsx`)
  const groupedPath = testInfo.outputPath('empleados.xlsx')
  await groupedFile.saveAs(groupedPath)
  expect((await readFile(groupedPath)).subarray(0, 2).toString()).toBe('PK')
  await report.getByRole('button', { name: 'Ver para imprimir / PDF', exact: true }).click()
  const groupedTable = preview.getByRole('table', { name: 'Detalle imprimible de ventas' })
  await expect(groupedTable.locator('tbody tr')).toHaveCount(1)
  await expect(groupedTable).toContainText('Nombre actual')
  await expect(groupedTable).toContainText('89.0100')
  const groupedPdf = await page.pdf({
    path: testInfo.outputPath('empleados.pdf'),
    preferCSSPageSize: true,
  })
  expect(groupedPdf.subarray(0, 5).toString()).toBe('%PDF-')
  await preview.getByRole('button', { name: 'Cerrar vista', exact: true }).click()
  const nextOrder = await writeApi<{ data: { id: number } }>(page, 'POST', 'orders', {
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
  const currentCash = await readApi<{ data: { revision: number } }>(
    page,
    `cash/sessions/${session.data.id}`,
  )
  await writeApi(page, 'POST', `orders/${nextOrder.data.id}/collect`, {
    idempotency_key: crypto.randomUUID(),
    cash_session_id: session.data.id,
    cash_revision: currentCash.data.revision,
    order_revision: 1,
    settings_revision: 2,
    discount_amount: '10',
    discount_reason: 'Descuento registrado',
    expected_total: '90.01',
    received_amount: '90.01',
  })
  await page.getByLabel('Agrupar ventas', { exact: true }).selectOption('')
  await page.getByLabel('Solo ventas con descuento', { exact: true }).check()
  await page.getByRole('button', { name: 'Aplicar período al reporte', exact: true }).click()
  await report.getByRole('button', { name: 'Preparar reporte Excel', exact: true }).click()
  const discountedDownload = page.waitForEvent('download')
  await report.getByRole('button', { name: 'Descargar Excel', exact: true }).click()
  expect((await discountedDownload).suggestedFilename()).toBe(
    `nexora-descuentos-${today}-${today}.xlsx`,
  )
  await report.getByRole('button', { name: 'Ver para imprimir / PDF', exact: true }).click()
  const discounted = preview.getByRole('table', { name: 'Detalle imprimible de ventas' })
  await expect(discounted.locator('tbody tr')).toHaveCount(1)
  await expect(discounted).toContainText('Descuento registrado')
  await expect(discounted).toContainText('10.0000')
  await preview.getByRole('button', { name: 'Cerrar vista', exact: true }).click()
  await page.getByLabel('Canal del reporte', { exact: true }).selectOption('delivery')
  await page.getByRole('button', { name: 'Aplicar período al reporte', exact: true }).click()
  await report.getByRole('button', { name: 'Preparar reporte Excel', exact: true }).click()
  await expect(report.getByText(/0 ventas/)).toBeVisible()
})
