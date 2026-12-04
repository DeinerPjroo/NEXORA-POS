import { test, expect } from '@playwright/test'
import { fixtureWorkspace, readApi, writeApi } from './helpers'

test('Puntos reales: venta saldada, historial de cliente y reversión por devolución', async ({
  page,
}) => {
  test.setTimeout(150_000)
  await fixtureWorkspace(page, 'Acumulación de puntos')
  const context = await readApi<{ branches: { id: number }[]; timezone: string }>(
    page,
    'loyalty-policies/context',
  )
  const branch = context.branches[0].id
  const rule = await writeApi<{ data: { effective_at: string } }>(
    page,
    'POST',
    'loyalty-policies',
    {
      idempotency_key: crypto.randomUUID(),
      branch_id: branch,
      revision: 0,
      currency: 'COP',
      expected_timezone: context.timezone,
      is_enabled: true,
      step_amount: '30',
      points_per_step: 2,
      basis: 'product_net_ex_tax',
      rounding: 'floor_steps',
      reason: 'Regla autorizada para prueba aislada',
    },
  )
  const customer = await writeApi<{ data: { id: number } }>(page, 'POST', 'customers', {
    idempotency_key: crypto.randomUUID(),
    branch_id: branch,
    name: 'Laura Puntos',
    phone: '3001234567',
  })
  const category = await writeApi<{ id: number }>(page, 'POST', 'categories', {
    name: 'Carta',
    color: '#7258df',
    is_active: true,
  })
  const product = await writeApi<{ data: { id: number } }>(page, 'POST', 'products', {
    name: 'Pizza puntos',
    sku: 'POINTS',
    category_id: category.id,
    sale_price: '100',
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
    tip_enabled: false,
  })
  const registers = await readApi<{ data: { id: number }[] }>(page, 'cash/registers')
  const cash = await writeApi<{ data: { id: number } }>(
    page,
    'POST',
    `cash/registers/${registers.data[0].id}/open`,
    { idempotency_key: crypto.randomUUID(), opening_amount: '100', currency: 'COP' },
  )
  const order = await writeApi<{ data: { id: number; revision: number } }>(page, 'POST', 'orders', {
    idempotency_key: crypto.randomUUID(),
    branch_id: branch,
    channel: 'delivery',
    currency: 'COP',
    delivery: {
      customer_id: customer.data.id,
      customer_revision: 1,
      recipient_name: 'Laura Puntos',
      phone: '3001234567',
      address: 'Calle 10 número 20',
    },
    items: [
      { product_id: product.data.id, quantity: 1, product_revision: 1, expected_unit_price: '100' },
    ],
  })
  // Respetar la vigencia prospectiva real; no alterar el reloj ni inventar puntos en fixtures.
  await page.waitForTimeout(Math.max(0, Date.parse(rule.data.effective_at) - Date.now() + 250))
  const sale = await writeApi<{
    data: { id: number; revision: number; payments: { id: number }[] }
  }>(page, 'POST', `orders/${order.data.id}/collect`, {
    idempotency_key: crypto.randomUUID(),
    cash_session_id: cash.data.id,
    cash_revision: 1,
    order_revision: order.data.revision,
    settings_revision: 2,
    discount_amount: '0',
    expected_total: '100',
    received_amount: '100',
  })
  await page.goto('/admin/clientes')
  await page.getByRole('button', { name: 'Consultar', exact: true }).click()
  const points = page.getByRole('region', { name: 'Puntos del cliente', exact: true })
  await expect(points.getByText('Saldo de puntos: 6', { exact: true })).toBeVisible()
  await expect(
    points.getByRole('table', { name: 'Movimientos de puntos', exact: true }).getByRole('row'),
  ).toHaveCount(2)
  await writeApi(page, 'POST', `sales/${sale.data.id}/refunds`, {
    idempotency_key: crypto.randomUUID(),
    sale_revision: sale.data.revision,
    expected_refundable: '100',
    cash_session_id: cash.data.id,
    cash_revision: 2,
    reason: 'Devolución autorizada de prueba',
    refunds: [{ payment_id: sale.data.payments[0].id, amount: '1' }],
  })
  await page.reload()
  await page.getByRole('button', { name: 'Consultar', exact: true }).click()
  await expect(points.getByText('Saldo de puntos: 0', { exact: true })).toBeVisible()
  await expect(points.getByText('Reversión por devolución', { exact: true })).toBeVisible()
  await expect(
    points.getByRole('table', { name: 'Movimientos de puntos', exact: true }).getByRole('row'),
  ).toHaveCount(3)
})
