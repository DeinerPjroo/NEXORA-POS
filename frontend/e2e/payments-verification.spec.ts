import { test, expect } from '@playwright/test'
import { fixtureWorkspace, readApi, writeApi, insecurePhoneOrigin } from './helpers'

test('terminal sends an unpaid verification and admin approval reaches cashier once', async ({
  page,
  context,
}) => {
  test.setTimeout(180_000)
  await fixtureWorkspace(page, 'Payment verification')
  const scope = await readApi<{ branches: { id: number }[] }>(page, 'operations/context')
  await writeApi(page, 'POST', 'payment-methods', {
    idempotency_key: crypto.randomUUID(),
    code: 'review-bank',
    name: 'Transferencia a verificar',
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
      verification_separate_approver: false,
    },
  })
  const category = await writeApi<{ id: number }>(page, 'POST', 'categories', {
    name: 'Menu',
    color: '#123456',
    is_active: true,
  })
  const product = await writeApi<{ data: { id: number } }>(page, 'POST', 'products', {
    name: 'Pizza',
    sku: 'VERIFY-PIZZA',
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
  await writeApi(page, 'POST', `cash/registers/${registers.data[0].id}/open`, {
    idempotency_key: crypto.randomUUID(),
    opening_amount: '0',
    currency: 'COP',
  })
  const order = await writeApi<{ data: { id: number } }>(page, 'POST', 'orders', {
    idempotency_key: crypto.randomUUID(),
    branch_id: scope.branches[0].id,
    channel: 'takeaway',
    currency: 'COP',
    items: [
      { product_id: product.data.id, product_revision: 1, quantity: 1, expected_unit_price: '10' },
    ],
  })
  await page.goto(`/pos/pedidos/${order.data.id}/cobrar`)
  await page.getByRole('button', { name: /M\u00e9todo:/ }).click()
  await page
    .getByRole('dialog')
    .getByRole('button', { name: 'Transferencia a verificar', exact: false })
    .click()
  const created = page.waitForResponse(
    (r) =>
      r.url().endsWith(`/orders/${order.data.id}/payment-verifications`) &&
      r.request().method() === 'POST',
  )
  await page.getByRole('button', { name: 'Enviar a verificacion', exact: true }).click()
  const response = await created
  expect(response.status()).toBe(201)
  const pending = (await response.json()).data as { id: number; status: string }
  expect(pending.status).toBe('pending')
  await expect(page.getByRole('region', { name: 'Pago pendiente de verificacion' })).toBeVisible({
    timeout: 45_000,
  })
  const unchanged = await readApi<{ data: { sale_id: number | null } }>(
    page,
    `orders/${order.data.id}`,
  )
  expect(unchanged.data.sale_id).toBeNull()
  await page.reload()
  await expect(page.getByRole('region', { name: 'Pago pendiente de verificacion' })).toBeVisible({
    timeout: 45_000,
  })
  const review = await context.newPage()
  await review.goto('/ventas/verificaciones')
  await review.getByRole('button', { name: new RegExp(`Pendiente.*#${pending.id}`) }).click()
  await review
    .getByRole('dialog')
    .getByRole('button', { name: 'Aprobar pago', exact: true })
    .click()
  const confirmation = review.getByRole('dialog', { name: 'Aprobar pago', exact: true })
  await confirmation.getByRole('checkbox').check()
  const approved = review.waitForResponse(
    (r) =>
      r.url().endsWith(`/payment-verifications/${pending.id}/resolve`) &&
      r.request().method() === 'POST',
  )
  await confirmation.getByRole('button', { name: 'Aprobar pago', exact: true }).click()
  expect((await approved).status()).toBe(200)
  await expect(page.getByRole('region', { name: 'Pago pendiente de verificacion' })).toHaveCount(
    0,
    { timeout: 15_000 },
  )
  const final = await readApi<{ data: { status: string; resolved_sale_id: number } }>(
    page,
    `payment-verifications/${pending.id}`,
  )
  expect(final.data.status).toBe('approved')
  const sale = await readApi<{ data: { payments: unknown[]; balance_due: string } }>(
    page,
    `sales/${final.data.resolved_sale_id}`,
  )
  expect(sale.data.payments).toHaveLength(1)
  expect(Number(sale.data.balance_due)).toBe(0)
  await review.setViewportSize({ width: 390, height: 844 })
  await review.reload()
  await review.getByRole('button', { name: 'Aprobados', exact: true }).click()
  await expect(review.locator('.verification-card')).toHaveCount(1)
  expect(await review.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(
    true,
  )
  await review.screenshot({ path: 'test-results/payments-verification-mobile.png', fullPage: true })
})

test('phone review requires employee login and returns directly to verification without claiming POS', async ({
  page,
  browser,
}) => {
  test.setTimeout(180_000)
  const account = await fixtureWorkspace(page, 'Phone verification')
  const scope = await readApi<{ branches: { id: number }[] }>(page, 'operations/context')
  const method = await writeApi<{ data: { id: number; revision: number } }>(
    page,
    'POST',
    'payment-methods',
    {
      idempotency_key: crypto.randomUUID(),
      code: 'phone-review',
      name: 'Transferencia movil',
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
    sku: 'PHONE-VERIFY',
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
    branch_id: scope.branches[0].id,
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
  await page.goto('/ventas/verificaciones')
  await page.getByRole('button', { name: 'Abrir en telefono', exact: true }).click()
  await expect(page.getByAltText('QR de acceso a verificacion')).toBeVisible()
  const mobileEntry = await readApi<{ data: { url: string; svg: string } }>(
    page,
    'payment-verifications/mobile-entry',
  )
  expect(mobileEntry.data.url).toContain('/ventas/verificaciones')
  expect(mobileEntry.data.svg).toContain('<svg')
  const phone = await browser.newContext({ viewport: { width: 390, height: 844 } })
  const phoneOrigin = await insecurePhoneOrigin(phone)
  await phone.addCookies([
    {
      name: 'nexora_capture_device',
      value: 'invalid-purpose-cookie',
      url: `${phoneOrigin}/api/v1/capture-public/device`,
      httpOnly: true,
      sameSite: 'Strict',
    },
  ])
  const denied = await phone.request.get('http://127.0.0.1:5199/api/v1/payment-verifications')
  expect(denied.status()).toBe(401)
  phone.setDefaultTimeout(20_000)
  const phonePage = await phone.newPage()
  let terminalClaims = 0
  phonePage.on('request', (r) => {
    if (r.method() === 'POST' && /terminal.*(claim|bind|activate)/.test(r.url())) terminalClaims++
  })
  await phonePage.goto(`${phoneOrigin}/ventas/verificaciones`)
  expect(await phonePage.evaluate(() => isSecureContext)).toBe(false)
  await expect(phonePage).toHaveURL(/ingresar\?pagos=verificar/)
  await phonePage.getByLabel('Correo electr\u00f3nico', { exact: true }).fill(account.email)
  await phonePage.getByLabel('Contrase\u00f1a', { exact: true }).fill(account.password)
  await phonePage.getByRole('button', { name: 'Entrar a mi espacio', exact: true }).click()
  await expect(phonePage).toHaveURL(/\/ventas\/verificaciones$/)
  await phonePage
    .getByRole('button', { name: new RegExp(`Pendiente.*#${pending.data.id}`) })
    .click()
  await phonePage
    .getByRole('dialog')
    .getByRole('button', { name: 'Aprobar pago', exact: true })
    .click()
  const confirmation = phonePage.getByRole('dialog', { name: 'Aprobar pago', exact: true })
  await confirmation.getByRole('checkbox').check()
  const approval = phonePage.waitForResponse(
    (r) =>
      r.url().endsWith(`/payment-verifications/${pending.data.id}/resolve`) &&
      r.request().method() === 'POST',
  )
  await confirmation.getByRole('button', { name: 'Aprobar pago', exact: true }).click()
  expect((await approval).status()).toBe(200)
  expect(terminalClaims).toBe(0)
  const final = await readApi<{ data: { status: string } }>(
    page,
    `payment-verifications/${pending.data.id}`,
  )
  expect(final.data.status).toBe('approved')
  const nextOrder = await writeApi<{ data: { id: number } }>(page, 'POST', 'orders', {
    idempotency_key: crypto.randomUUID(),
    branch_id: scope.branches[0].id,
    channel: 'takeaway',
    currency: 'COP',
    items: [
      { product_id: product.data.id, product_revision: 1, quantity: 1, expected_unit_price: '10' },
    ],
  })
  const session = await readApi<{ data: { revision: number } }>(
    page,
    `cash/sessions/${cash.data.id}`,
  )
  const rejectable = await writeApi<{ data: { id: number } }>(
    page,
    'POST',
    `orders/${nextOrder.data.id}/payment-verifications`,
    {
      idempotency_key: crypto.randomUUID(),
      cash_session_id: cash.data.id,
      cash_revision: session.data.revision,
      order_revision: 1,
      settings_revision: 2,
      discount_amount: '0',
      expected_total: '10',
      received_amount: '10',
      payment_method_id: method.data.id,
      method_revision: method.data.revision,
    },
  )
  await phonePage.goto(`${phoneOrigin}/ventas/verificaciones`)
  await phonePage
    .getByRole('button', { name: new RegExp(`Pendiente.*#${rejectable.data.id}`) })
    .click()
  await phonePage
    .getByRole('dialog')
    .getByRole('button', { name: 'Rechazar', exact: true })
    .click()
  const rejection = phonePage.getByRole('dialog', { name: 'Rechazar solicitud', exact: true })
  await rejection
    .getByLabel('Motivo', { exact: true })
    .fill('Prueba de rechazo desde navegador movil')
  const rejectedResponse = phonePage.waitForResponse(
    (response) =>
      response.url().endsWith(`/payment-verifications/${rejectable.data.id}/resolve`) &&
      response.request().method() === 'POST',
  )
  await rejection.getByRole('button', { name: 'Rechazar solicitud', exact: true }).click()
  expect((await rejectedResponse).status()).toBe(200)
  const rejected = await readApi<{ data: { status: string; resolved_sale_id: number | null } }>(
    page,
    `payment-verifications/${rejectable.data.id}`,
  )
  expect(rejected.data.status).toBe('rejected')
  expect(rejected.data.resolved_sale_id).toBeNull()
  const reservations = await readApi<{ data: { pending_count: number } }>(
    page,
    `orders/${nextOrder.data.id}/payment-reservations`,
  )
  expect(reservations.data.pending_count).toBe(0)
  expect((await readApi<{ data: unknown[] }>(page, 'sales')).data).toHaveLength(1)
  expect(terminalClaims).toBe(0)
  await phone.close()
})
