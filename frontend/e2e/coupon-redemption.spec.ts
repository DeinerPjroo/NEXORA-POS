import { test, expect } from '@playwright/test'
import { fixtureWorkspace, readApi, writeApi } from './helpers'
test('Cupón en Terminal: descuento y reintento exacto sin duplicados', async ({ page }) => {
  test.setTimeout(120_000)
  await fixtureWorkspace(page, 'Cupón operativo')
  const context = await readApi<{ branches: { id: number }[]; timezone: string }>(
    page,
    'coupons/context',
  )
  const branch = context.branches[0].id
  const today = new Intl.DateTimeFormat('en-CA', {
    timeZone: context.timezone,
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
  }).format(new Date())
  await writeApi(page, 'POST', 'coupons', {
    idempotency_key: crypto.randomUUID(),
    branch_id: branch,
    code: 'C10',
    name: 'Cupón Terminal',
    is_active: true,
    reason: 'Prueba autorizada',
    expected_currency: 'COP',
    expected_timezone: context.timezone,
    discount_amount: '20.00',
    minimum_subtotal: '90.00',
    maximum_uses: 1,
    starts_on: today,
    ends_on: today,
    channels: ['takeaway'],
  })
  const customer = await writeApi<{ data: { id: number } }>(page, 'POST', 'customers', {
    idempotency_key: crypto.randomUUID(),
    branch_id: branch,
    name: 'Laura Canje',
    phone: '3001234567',
  })
  const category = await writeApi<{ id: number }>(page, 'POST', 'categories', {
    name: 'Carta',
    color: '#7258df',
    is_active: true,
  })
  const product = await writeApi<{ data: { id: number } }>(page, 'POST', 'products', {
    name: 'Pizza canje',
    sku: 'REDEEM',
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
  const createOrder = () =>
    writeApi<{ data: { id: number; revision: number } }>(page, 'POST', 'orders', {
      idempotency_key: crypto.randomUUID(),
      branch_id: branch,
      channel: 'takeaway',
      customer_id: customer.data.id,
      customer_revision: 1,
      currency: 'COP',
      items: [
        {
          product_id: product.data.id,
          quantity: 1,
          product_revision: 1,
          expected_unit_price: '100',
        },
      ],
    })
  const order = await createOrder()
  await page.goto('/terminal/recogidas')
  await page.getByRole('button', { name: 'Recogidas', exact: true }).click()
  await page
    .locator('.pos-pickup-card')
    .filter({ hasText: new RegExp(`#${order.data.id}\\b`) })
    .click()
  await page.getByRole('button', { name: 'Continuar al cobro', exact: true }).click()
  const checkout = page.getByRole('region', { name: 'Cobro en terminal', exact: true })
  await checkout.getByText('Ajustes · abono · caja', { exact: true }).click()
  const control = checkout.getByRole('region', { name: 'Cupón de descuento', exact: true })
  await control.getByLabel('Código de cupón', { exact: true }).fill('C10')
  await control.getByRole('button', { name: 'Aplicar cupón al total', exact: true }).click()
  await expect(control.getByText(/Cupón C10 .* descuento/)).toBeVisible()
  await checkout.getByLabel('Efectivo recibido', { exact: true }).fill('80')
  const bodies: string[] = []
  let lose = true
  await page.route(`**/api/v1/orders/${order.data.id}/collect`, async (route) => {
    if (route.request().method() !== 'POST') return route.continue()
    bodies.push(route.request().postData()!)
    if (lose) {
      lose = false
      await route.fetch()
      await route.abort('failed')
    } else await route.continue()
  })
  await checkout.getByRole('button', { name: 'Confirmar cobro en efectivo', exact: true }).click()
  await expect(
    checkout.getByRole('button', { name: 'Volver al pedido', exact: true }),
  ).toBeDisabled()
  await checkout.getByRole('button', { name: 'Reintentar cobro', exact: true }).click()
  await expect(checkout.getByText(/Motivo del descuento: Cupón C10/)).toBeVisible()
  expect(bodies).toHaveLength(2)
  expect(bodies[0]).toBe(bodies[1])
  expect(JSON.parse(bodies[0]).coupon_code).toBe('C10')
  const saved = await readApi<{ data: { sale_id: number } }>(page, `orders/${order.data.id}`)
  const sale = await readApi<{
    data: { revision: number; total: string; discount_amount: string }
  }>(page, `sales/${saved.data.sale_id}`)
  expect(sale.data.total).toBe('80.0000')
  expect(sale.data.discount_amount).toBe('20.0000')
})
