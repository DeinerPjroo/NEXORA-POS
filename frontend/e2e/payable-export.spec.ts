import { test, expect } from '@playwright/test'
import { readFile } from 'node:fs/promises'
import { fixtureWorkspace, readApi, writeApi } from './helpers'

test('Cuentas por pagar: exportar filtro completo, credito y recuperacion separados', async ({
  page,
}, testInfo) => {
  test.setTimeout(120_000)
  await fixtureWorkspace(page, 'Ajuste de proveedor')
  const { branches } = await readApi<{ branches: { id: number }[] }>(
    page,
    'purchase-orders/context',
  )
  const { data: supplier } = await writeApi<{ data: { id: number } }>(page, 'POST', 'suppliers', {
    idempotency_key: crypto.randomUUID(),
    revision: 0,
    code: 'PROV',
    name: 'Proveedor de prueba',
    tax_id: null,
    contact_name: null,
    email: null,
    phone: null,
    address: null,
    notes: null,
    is_active: true,
    reason: 'Alta autorizada',
  })
  const { data: item } = await writeApi<{ data: { id: number } }>(page, 'POST', 'inventory/items', {
    idempotency_key: crypto.randomUUID(),
    name: 'Harina',
    code: 'HARINA',
    unit: 'kg',
  })
  const { data: order } = await writeApi<{ data: { id: number; lines: { id: number }[] } }>(
    page,
    'POST',
    'purchase-orders',
    {
      idempotency_key: crypto.randomUUID(),
      branch_id: branches[0].id,
      supplier_id: supplier.id,
      supplier_revision: 1,
      currency: 'COP',
      reference: null,
      notes: null,
      reason: 'Compra autorizada',
      expected_base_total: '100',
      items: [{ inventory_item_id: item.id, quantity: '1', unit_cost: '100' }],
    },
  )
  await writeApi(page, 'POST', `purchase-orders/${order.id}/receipts`, {
    idempotency_key: crypto.randomUUID(),
    revision: 1,
    reference: null,
    reason: 'Entrega fisica verificada',
    confirmed_received: true,
    accept_unassigned_stock: true,
    items: [
      {
        purchase_order_line_id: order.lines[0].id,
        quantity: '1',
        expected_remaining: '1',
        stock_revision: 0,
        expected_stock_quantity: '0',
      },
    ],
  })
  const { data: payable } = await writeApi<{ data: { id: number } }>(
    page,
    'POST',
    `purchase-orders/${order.id}/payable`,
    {
      idempotency_key: crypto.randomUUID(),
      revision: 2,
      currency: 'COP',
      expected_timezone: 'America/Bogota',
      document_number: 'FACT-NOTA',
      document_date: '2026-12-01',
      due_on: '2026-12-31',
      amount: '123.45',
      reason: 'Documento verificado',
      confirmed_document: true,
    },
  )
  const { data: method } = await writeApi<{ data: { id: number } }>(
    page,
    'POST',
    'payment-methods',
    {
      idempotency_key: crypto.randomUUID(),
      code: 'bank',
      name: 'Transferencia proveedor',
      kind: 'non_cash',
      is_active: true,
    },
  )
  const { data: originalPayment } = await writeApi<{ data: { id: number } }>(
    page,
    'POST',
    `supplier-payables/${payable.id}/payments`,
    {
      idempotency_key: crypto.randomUUID(),
      revision: 1,
      expected_due: '123.45',
      currency: 'COP',
      amount: '23.45',
      payment_method_id: method.id,
      method_revision: 1,
      reference: 'BANK-PREVIO',
      reason: 'Pago previamente confirmado',
      confirmed_payment: true,
    },
  )
  await writeApi(page, 'POST', `supplier-payables/${payable.id}/credits`, {
    idempotency_key: crypto.randomUUID(),
    revision: 2,
    expected_due: '100',
    currency: 'COP',
    expected_timezone: 'America/Bogota',
    document_number: 'NC-EXPORT',
    document_date: '2026-12-02',
    amount: '100',
    reason: 'Nota documentada',
    confirmed_credit: true,
  })
  await writeApi(page, 'POST', `supplier-payments/${originalPayment.id}/recoveries`, {
    idempotency_key: crypto.randomUUID(),
    revision: 3,
    expected_due: '0',
    expected_recoverable: '23.45',
    currency: 'COP',
    amount: '10',
    reference: 'BANK-RECOVERY',
    reason: 'Reintegro recibido',
    confirmed_received: true,
  })
  await page.goto('/admin/cuentas-por-pagar')
  await page.getByLabel('Estado de cuentas por pagar', { exact: true }).selectOption('all')
  const report = page.getByRole('region', { name: 'Reporte completo de documentos', exact: true })
  await report.getByRole('button', { name: 'Preparar reporte Excel', exact: true }).click()
  await expect(report.getByText(/1 documento/)).toBeVisible()
  await expect(report.getByRole('table', { name: 'Resumen de todas las páginas' })).toContainText(
    '13,45',
  )
  const ready = page.waitForEvent('download')
  await report.getByRole('button', { name: 'Descargar Excel', exact: true }).click()
  const file = await ready
  expect(file.suggestedFilename()).toMatch(/^nexora-cuentas-por-pagar-.*\.xlsx$/)
  const path = testInfo.outputPath('cuentas.xlsx')
  await file.saveAs(path)
  expect((await readFile(path)).subarray(0, 2).toString()).toBe('PK')
  await report.getByRole('button', { name: 'Ver para imprimir / PDF', exact: true }).click()
  const preview = page.getByRole('dialog', {
    name: 'Vista para imprimir o guardar PDF',
    exact: true,
  })
  await expect(
    preview.getByRole('table', { name: 'Detalle imprimible de documentos' }).locator('tbody tr'),
  ).toHaveCount(1)
  await expect(preview).toContainText('100.0000')
  await expect(preview).toContainText('13.4500')
  const pdf = await page.pdf({ path: testInfo.outputPath('cuentas.pdf'), preferCSSPageSize: true })
  expect(pdf.subarray(0, 5).toString()).toBe('%PDF-')
  const { data: after } = await readApi<{
    data: { balance: { paid: string; credited: string; recovered: string; due: string } }
  }>(page, `purchase-orders/${order.id}/payable`)
  expect(after.balance).toMatchObject({
    paid: '23.4500',
    credited: '100.0000',
    recovered: '10.0000',
    due: '0.0000',
  })
  const { data: stock } = await readApi<{ data: { quantity: string } }>(
    page,
    `inventory/items/${item.id}/balance?branch_id=${branches[0].id}`,
  )
  expect(stock.quantity).toBe('1.0000')
})
