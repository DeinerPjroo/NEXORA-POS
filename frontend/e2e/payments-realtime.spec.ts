import { test, expect } from '@playwright/test'
import { fixtureWorkspace, readApi, writeApi } from './helpers'

test('private payment websocket refresh reaches cashier and reconnects without sending financial data', async ({
  page,
  context,
}) => {
  test.skip(process.env.NEXORA_E2E_REVERB !== '1', 'Requires the dedicated Reverb test listener')
  test.setTimeout(180_000)
  await fixtureWorkspace(page, 'Payments realtime')
  const scope = await readApi<{ branches: { id: number }[] }>(page, 'operations/context')
  const branch = scope.branches[0].id
  const method = await writeApi<{ data: { id: number; revision: number } }>(
    page,
    'POST',
    'payment-methods',
    {
      idempotency_key: crypto.randomUUID(),
      code: 'realtime-review',
      name: 'Transferencia RT',
      kind: 'non_cash',
      is_active: true,
      configuration: {
        schema_version: 1,
        icon: 'landmark',
        color: 'emerald',
        sort_order: 0,
        branch_ids: null,
        channels: ['takeaway'],
        allow_partial: true,
        allow_mixed: true,
        require_reference: false,
        usage_permission: null,
        verification_requirement: 'required',
      },
    },
  )
  const category = await writeApi<{ id: number }>(page, 'POST', 'categories', {
    name: 'Menu',
    color: '#123456',
    is_active: true,
  })
  const product = await writeApi<{ data: { id: number } }>(page, 'POST', 'products', {
    name: 'Pizza',
    sku: 'RT-VERIFY',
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
  const registers = await readApi<{ data: { id: number }[] }>(page, 'cash/registers')
  const cash = await writeApi<{ data: { id: number } }>(
    page,
    'POST',
    `cash/registers/${registers.data[0].id}/open`,
    { idempotency_key: crypto.randomUUID(), opening_amount: '0', currency: 'COP' },
  )
  const order = await writeApi<{ data: { id: number } }>(page, 'POST', 'orders', {
    idempotency_key: crypto.randomUUID(),
    branch_id: branch,
    channel: 'takeaway',
    currency: 'COP',
    items: [
      { product_id: product.data.id, product_revision: 1, quantity: 1, expected_unit_price: '10' },
    ],
  })
  const pending = await writeApi<{ data: { id: number } }>(
    page,
    'POST',
    `orders/${order.data.id}/payment-verifications`,
    {
      idempotency_key: crypto.randomUUID(),
      cash_session_id: cash.data.id,
      cash_revision: 1,
      order_revision: 1,
      settings_revision: 2,
      discount_amount: '0',
      expected_total: '10',
      received_amount: '10',
      payment_method_id: method.data.id,
      method_revision: method.data.revision,
    },
  )
  await page.addInitScript(() => {
    ;(window as unknown as { paymentRefreshes: number }).paymentRefreshes = 0
    window.addEventListener('nexora:payments-refresh', () => {
      ;(window as unknown as { paymentRefreshes: number }).paymentRefreshes++
    })
  })
  const frames: string[] = []
  page.on('websocket', (socket) =>
    socket.on('framereceived', (event) => frames.push(String(event.payload))),
  )
  await page.goto(`/pos/pedidos/${order.data.id}/cobrar`)
  await expect(page.getByRole('region', { name: 'Pago pendiente de verificacion' })).toBeVisible({
    timeout: 30_000,
  })
  await expect
    .poll(
      () =>
        page.evaluate(() => (window as unknown as { paymentRefreshes: number }).paymentRefreshes),
      { timeout: 30_000 },
    )
    .toBeGreaterThan(0)
  const baseline = await page.evaluate(
    () => (window as unknown as { paymentRefreshes: number }).paymentRefreshes,
  )
  const review = await context.newPage()
  await review.goto('/ventas/verificaciones')
  await review.getByLabel('Sucursal de verificaciones').selectOption(String(branch))
  await expect(review.getByRole('status', { name: 'Conexion de pagos' })).toContainText(
    'Conectado en tiempo real',
    {
      timeout: 30_000,
    },
  )
  // Offline/online events drive the shared connector without touching any server process.
  await review.evaluate(() => window.dispatchEvent(new Event('offline')))
  await expect(review.getByRole('status', { name: 'Conexion de pagos' })).toContainText(
    'Actualizacion automatica',
  )
  await review.evaluate(() => window.dispatchEvent(new Event('online')))
  await expect(review.getByRole('status', { name: 'Conexion de pagos' })).toContainText(
    'Conectado en tiempo real',
    {
      timeout: 30_000,
    },
  )
  await writeApi(page, 'POST', `payment-verifications/${pending.data.id}/resolve`, {
    idempotency_key: crypto.randomUUID(),
    revision: 1,
    action: 'approve',
  })
  await expect
    .poll(
      () =>
        page.evaluate(() => (window as unknown as { paymentRefreshes: number }).paymentRefreshes),
      { timeout: 30_000 },
    )
    .toBeGreaterThan(baseline)
  const changed = frames
    .map((frame) => {
      try {
        return JSON.parse(frame) as { event: string; data: string }
      } catch {
        return null
      }
    })
    .filter((frame) => frame?.event === 'payments.changed')
  expect(changed.length).toBeGreaterThan(0)
  for (const event of changed) expect(JSON.parse(event!.data)).toEqual({ refresh: true })
  await expect(page.getByRole('region', { name: 'Pago pendiente de verificacion' })).toHaveCount(0)
  const current = await readApi<{ data: { status: string; resolved_sale_id: number } }>(
    page,
    `payment-verifications/${pending.data.id}`,
  )
  expect(current.data.status).toBe('approved')
  const sale = await readApi<{ data: { payments: unknown[] } }>(
    page,
    `sales/${current.data.resolved_sale_id}`,
  )
  expect(sale.data.payments).toHaveLength(1)
})
