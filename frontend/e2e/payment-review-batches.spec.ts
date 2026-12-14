import { test, expect } from '@playwright/test'
import { fixtureWorkspace, readApi, writeApi } from './helpers'
import type { Sale } from '../src/features/sales/types'

test('grouped reconciliation retries the exact whole batch without changing cash', async ({
  page,
}) => {
  test.setTimeout(180_000)
  await fixtureWorkspace(page, 'Batch reconciliation')
  const category = await writeApi<{ id: number }>(page, 'POST', 'categories', {
    name: 'Menu',
    color: '#123456',
    is_active: true,
  })
  const product = await writeApi<{ data: { id: number } }>(page, 'POST', 'products', {
    name: 'Menu lote',
    sku: 'BATCH-PAY',
    category_id: category.id,
    sale_price: '10',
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
  const method = await writeApi<{ data: { id: number } }>(page, 'POST', 'payment-methods', {
    idempotency_key: crypto.randomUUID(),
    name: 'Transferencia lote',
    code: 'batch-bank',
    kind: 'non_cash',
    is_active: true,
  })
  const registers = await readApi<{ data: { id: number; branch_id: number }[] }>(
    page,
    'cash/registers',
  )
  const cash = await writeApi<{ data: { id: number } }>(
    page,
    'POST',
    `cash/registers/${registers.data[0].id}/open`,
    { idempotency_key: crypto.randomUUID(), opening_amount: '0', currency: 'COP' },
  )
  const payments: number[] = []
  for (let i = 0; i < 2; i++) {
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
          expected_unit_price: '10',
        },
      ],
    })
    const sale = await writeApi<{ data: Sale }>(page, 'POST', `orders/${order.data.id}/collect`, {
      idempotency_key: crypto.randomUUID(),
      cash_session_id: cash.data.id,
      cash_revision: i + 1,
      order_revision: 1,
      settings_revision: 2,
      discount_amount: '0',
      expected_total: '10',
      received_amount: '10',
      payment_method_id: method.data.id,
      method_revision: 1,
      payment_reference: `BATCH-${i}`,
    })
    payments.push(sale.data.payments[0].id)
  }
  await page.goto('/ventas/historial')
  for (const id of payments)
    await page.getByRole('checkbox', { name: `Seleccionar pago ${id}`, exact: true }).check()
  await page.getByRole('button', { name: 'Conciliar seleccion (2)', exact: true }).click()
  const dialog = page.getByRole('dialog', { name: 'Conciliar pagos seleccionados', exact: true })
  for (const id of payments)
    await dialog.getByLabel(`Observado para pago ${id}`, { exact: true }).fill('10')
  await dialog.getByLabel('Referencia del soporte del lote', { exact: true }).fill('EXTRACTO-LOTE')
  await dialog.getByRole('checkbox', { name: /Confirmo que verifique cada importe/ }).check()
  await dialog.screenshot({ path: 'test-results/payment-review-batch.png' })
  const bodies: string[] = []
  await page.route('**/api/v1/finance/payment-review-batches', async (route) => {
    bodies.push(route.request().postData()!)
    const result = await route.fetch()
    if (bodies.length === 1) await route.abort('failed')
    else await route.fulfill({ response: result })
  })
  await dialog.getByRole('button', { name: 'Confirmar conciliacion agrupada', exact: true }).click()
  await expect(
    dialog.getByRole('button', { name: 'Reintentar lote exacto', exact: true }),
  ).toBeVisible()
  await expect(dialog.getByLabel('Referencia del soporte del lote', { exact: true })).toBeDisabled()
  await dialog.getByRole('button', { name: 'Reintentar lote exacto', exact: true }).click()
  await expect(dialog).toHaveCount(0)
  expect(bodies).toHaveLength(2)
  expect(bodies[0]).toBe(bodies[1])
  await expect(
    page
      .getByRole('region', { name: 'Pagos registrados', exact: true })
      .getByText('Revisado manualmente', { exact: true }),
  ).toHaveCount(2)
  for (const id of payments)
    expect(
      (await readApi<{ data: unknown[] }>(page, `finance/payments/${id}/reviews`)).data,
    ).toHaveLength(1)
  const balance = await readApi<{ data: { expected_amount: string; revision: number } }>(
    page,
    `cash/sessions/${cash.data.id}`,
  )
  expect(balance.data.expected_amount).toBe('0.0000')
  expect(balance.data.revision).toBe(3)
})
