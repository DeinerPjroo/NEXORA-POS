import { test, expect } from '@playwright/test'
import { readFile } from 'node:fs/promises'
import { formatMoney } from '../src/lib/money'
import type { Sale } from '../src/features/sales/types'
import { fixtureWorkspace, readApi, writeApi } from './helpers'
test('Reporte completo de pagos y descarga Excel desde otra pagina', async ({ page }, testInfo) => {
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
      reference: index === 0 ? 'REF%_!LITERAL' : `BANK-${index}`,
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
  await page.getByRole('link', { name: 'Historial de pagos', exact: true }).click()
  await expect(page.getByRole('heading', { name: 'Historial de pagos', exact: true })).toBeVisible()
  const today = new Intl.DateTimeFormat('en-CA', {
    timeZone: 'America/Bogota',
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
  }).format(new Date())
  await page.getByLabel('Desde la fecha', { exact: true }).fill(today)
  await page.getByLabel('Hasta la fecha', { exact: true }).fill(today)
  await page.getByRole('button', { name: 'Aplicar filtros', exact: true }).click()
  await page.getByRole('button', { name: 'Página siguiente', exact: true }).click()
  const report = page.getByRole('region', { name: 'Reporte completo de pagos', exact: true })
  await report.getByRole('button', { name: 'Preparar reporte Excel', exact: true }).click()
  await expect(report.getByText(/14 pagos/)).toBeVisible()
  await expect(report.getByRole('table', { name: 'Resumen de todas las páginas' })).toContainText(
    formatMoney('89.01'),
  )
  const ready = page.waitForEvent('download')
  await report.getByRole('button', { name: 'Descargar Excel', exact: true }).click()
  const file = await ready
  expect(file.suggestedFilename()).toBe(`nexora-pagos-${today}-${today}.xlsx`)
  const target = testInfo.outputPath('pagos.xlsx')
  await file.saveAs(target)
  const bytes = await readFile(target)
  expect(bytes.subarray(0, 2).toString()).toBe('PK')
})
