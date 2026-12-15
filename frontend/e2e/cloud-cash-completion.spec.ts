import { test, expect } from '@playwright/test'
import { fixtureCloud } from './cloud-helpers'
import { fixtureWorkspace, readApi, writeApi } from './helpers'

test('supplier document can open an exclusive completion cash session', async ({ page }) => {
  test.setTimeout(150_000)
  await fixtureWorkspace(page, 'Continuidad de proveedor')
  const registers = await readApi<{ data: { id: number; branch_id: number }[] }>(
    page,
    'cash/registers',
  )
  const branch = registers.data[0].branch_id
  const item = await writeApi<{ data: { id: number } }>(page, 'POST', 'inventory/items', {
    idempotency_key: crypto.randomUUID(),
    name: 'Harina',
    code: 'HARINA',
    unit: 'kg',
  })
  const supplier = await writeApi<{ data: { id: number } }>(page, 'POST', 'suppliers', {
    idempotency_key: crypto.randomUUID(),
    revision: 0,
    code: 'PROV',
    name: 'Proveedor anterior',
    tax_id: null,
    contact_name: null,
    email: null,
    phone: null,
    address: null,
    notes: null,
    is_active: true,
    reason: 'Alta autorizada',
  })
  const order = await writeApi<{ data: { id: number } }>(page, 'POST', 'purchase-orders', {
    idempotency_key: crypto.randomUUID(),
    branch_id: branch,
    supplier_id: supplier.data.id,
    supplier_revision: 1,
    currency: 'COP',
    reference: 'ANTERIOR',
    notes: null,
    reason: 'Compra anterior',
    items: [{ inventory_item_id: item.data.id, quantity: '1', unit_cost: '100' }],
    expected_base_total: '100',
  })
  const ctx = await readApi<{
    data: {
      revision: number
      timezone: string
      lines: {
        id: number
        remaining_quantity: string
        stock_revision: number
        stock_quantity: string
      }[]
    }
  }>(page, `purchase-orders/${order.data.id}/receipt-context`)
  const line = ctx.data.lines[0]
  await writeApi(page, 'POST', `purchase-orders/${order.data.id}/receipts`, {
    idempotency_key: crypto.randomUUID(),
    revision: ctx.data.revision,
    reference: 'ENT-01',
    reason: 'Recepcion confirmada',
    confirmed_received: true,
    accept_unassigned_stock: true,
    items: [
      {
        purchase_order_line_id: line.id,
        quantity: '1',
        expected_remaining: line.remaining_quantity,
        stock_revision: line.stock_revision,
        expected_stock_quantity: line.stock_quantity,
      },
    ],
  })
  const doc = await writeApi<{ data: { id: number } }>(
    page,
    'POST',
    `purchase-orders/${order.data.id}/payable`,
    {
      idempotency_key: crypto.randomUUID(),
      revision: 2,
      currency: 'COP',
      expected_timezone: ctx.data.timezone,
      document_number: 'FAC-PREVIA',
      document_date: '2026-12-01',
      due_on: '2026-12-31',
      amount: '100',
      confirmed_document: true,
      reason: 'Documento recibido',
    },
  )
  const identity = await readApi<{ company: { id: number } }>(page, 'auth/me')
  await fixtureCloud(identity.company.id)
  await page.goto('/caja')
  await page.getByRole('button', { name: 'Atender cuenta previa', exact: true }).click()
  const dialog = page.getByRole('dialog')
  await dialog.getByLabel('Tipo de obligacion', { exact: true }).selectOption('supplier')
  await dialog.getByLabel('ID del documento por pagar', { exact: true }).fill(String(doc.data.id))
  await dialog.getByRole('button', { name: 'Consultar cuenta', exact: true }).click()
  await expect(dialog.getByText(/Documento FAC-PREVIA/)).toBeVisible()
  await dialog.getByLabel('Motivo', { exact: true }).fill('Liquidar documento previo')
  await dialog.getByLabel('Confirmo el uso exclusivo para esta cuenta.', { exact: true }).check()
  await dialog.getByLabel('Base inicial de caja', { exact: true }).fill('100')
  await page.screenshot({ path: 'test-results/cloud-supplier-completion-form.png' })
  await dialog.getByRole('button', { name: 'Confirmar apertura', exact: true }).click()
  await expect(
    page.getByText(`Caja exclusiva del proveedor #${doc.data.id}`, { exact: false }),
  ).toBeVisible()
  await expect(page.getByRole('button', { name: 'Registrar ingreso', exact: true })).toHaveCount(0)
  await expect(page.getByRole('button', { name: 'Registrar egreso', exact: true })).toHaveCount(0)
  const cashId = Number(new URL(page.url()).pathname.split('/').at(-1))
  const method = (
    await readApi<{ data: { id: number; kind: string }[] }>(page, 'payment-methods')
  ).data.find((m) => m.kind === 'cash')!
  const payment = (
    await writeApi<{ data: { id: number } }>(
      page,
      'POST',
      `supplier-payables/${doc.data.id}/payments`,
      {
        idempotency_key: crypto.randomUUID(),
        revision: 1,
        expected_due: '100',
        currency: 'COP',
        amount: '100',
        payment_method_id: method.id,
        method_revision: 1,
        cash_session_id: cashId,
        cash_revision: 1,
        reference: null,
        reason: 'Pago anterior confirmado',
        confirmed_payment: true,
      },
    )
  ).data
  await writeApi(page, 'POST', `cash/sessions/${cashId}/close`, {
    idempotency_key: crypto.randomUUID(),
    revision: 2,
    counted_amount: '0',
  })
  await page.goto('/caja')
  await page.getByRole('button', { name: 'Atender cuenta previa', exact: true }).click()
  await dialog.getByLabel('Tipo de obligacion').selectOption('recovery')
  await dialog.getByLabel('ID del pago al proveedor', { exact: true }).fill(String(payment.id))
  await dialog.getByRole('button', { name: 'Consultar cuenta', exact: true }).click()
  await expect(dialog.getByText(/Recuperable/)).toBeVisible()
  await dialog.getByLabel('Motivo', { exact: true }).fill('Recibir devolucion confirmada')
  await dialog.getByLabel('Confirmo el uso exclusivo para esta cuenta.', { exact: true }).check()
  await dialog.getByLabel('Base inicial de caja', { exact: true }).fill('0')
  await dialog.getByRole('button', { name: 'Confirmar apertura', exact: true }).click()
  await expect(
    page.getByText(`Caja exclusiva del pago a proveedor #${payment.id}`, { exact: false }),
  ).toBeVisible()
  const recoveryId = Number(new URL(page.url()).pathname.split('/').at(-1))
  await page.goto('/admin/cuentas-por-pagar')
  await page.getByLabel('Estado de cuentas por pagar').selectOption('paid')
  await page.getByRole('button', { name: 'Consultar compra y pagos', exact: true }).click()
  await page
    .getByRole('button', { name: `Recuperar dinero del pago #${payment.id}`, exact: true })
    .click()
  await page.getByLabel('Caja que recibió la recuperación').selectOption(String(recoveryId))
  await page.getByLabel('Importe recibido del proveedor').fill('100')
  await page.getByLabel('Motivo de recuperación').fill('Dinero recibido del proveedor')
  await page.getByLabel('Confirmo que recibí realmente este dinero del proveedor.').check()
  await page.screenshot({ path: 'test-results/cloud-supplier-recovery.png' })
  const recorded = page.waitForResponse(
    (r) =>
      r.url().includes(`/supplier-payments/${payment.id}/recoveries`) &&
      r.request().method() === 'POST',
  )
  await page.getByRole('button', { name: 'Confirmar recuperación recibida', exact: true }).click()
  expect((await recorded).status()).toBe(201)
  const final = await readApi<{
    data: { balance: { due: string }; remaining: { recoverable: string } }
  }>(page, `supplier-payments/${payment.id}/recovery-context`)
  expect(final.data.balance.due).toBe('0.0000')
  expect(final.data.remaining.recoverable).toBe('0.0000')
  expect(
    (await readApi<{ data: { expected_amount: string } }>(page, `cash/sessions/${recoveryId}`)).data
      .expected_amount,
  ).toBe('100.0000')
})

test('restricted cash opening keeps the prior account and blocks manual movements', async ({
  page,
}) => {
  await fixtureWorkspace(page, 'Continuidad de caja')
  const category = await writeApi<{ id: number }>(page, 'POST', 'categories', {
    name: 'Menu',
    color: '#123456',
    is_active: true,
  })
  const product = await writeApi<{ data: { id: number } }>(page, 'POST', 'products', {
    name: 'Pizza previa',
    sku: 'CONT-1',
    category_id: category.id,
    sale_price: '10',
    currency: 'COP',
    is_active: true,
    is_available: true,
  })
  const registers = await readApi<{ data: { id: number; branch_id: number }[] }>(
    page,
    'cash/registers',
  )
  const order = await writeApi<{ data: { id: number } }>(page, 'POST', 'orders', {
    idempotency_key: crypto.randomUUID(),
    branch_id: registers.data[0].branch_id,
    channel: 'takeaway',
    currency: 'COP',
    items: [
      { product_id: product.data.id, product_revision: 1, quantity: 1, expected_unit_price: '10' },
    ],
  })
  const identity = await readApi<{ company: { id: number } }>(page, 'auth/me')
  await fixtureCloud(identity.company.id)
  await page.goto('/caja')
  await expect(page.getByRole('button', { name: 'Abrir caja', exact: true })).toBeDisabled()
  await page.getByRole('button', { name: 'Atender cuenta previa', exact: true }).click()
  const dialog = page.getByRole('dialog')
  await dialog.getByLabel('N\u00famero del pedido', { exact: true }).fill(String(order.data.id))
  await dialog.getByRole('button', { name: 'Consultar cuenta', exact: true }).click()
  await expect(dialog.getByText(`Pedido #${order.data.id}`, { exact: false })).toBeVisible()
  await dialog.getByLabel('Motivo', { exact: true }).fill('Terminar cuenta anterior')
  await dialog.getByLabel('Confirmo el uso exclusivo para esta cuenta.', { exact: true }).check()
  await dialog.getByLabel('Base inicial de caja', { exact: true }).fill('0')
  await page.screenshot({ path: 'test-results/cloud-cash-completion-form.png', fullPage: true })
  await dialog.getByRole('button', { name: 'Confirmar apertura', exact: true }).click()
  await expect(
    page.getByText(`Caja exclusiva del pedido #${order.data.id}`, { exact: false }),
  ).toBeVisible()
  await expect(page.getByRole('button', { name: 'Registrar ingreso', exact: true })).toHaveCount(0)
  await expect(page.getByRole('button', { name: 'Registrar egreso', exact: true })).toHaveCount(0)
  await expect(page.getByRole('button', { name: 'Cerrar caja', exact: true })).toBeVisible()
})
