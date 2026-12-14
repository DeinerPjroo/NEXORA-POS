import { test, expect, type Page } from '@playwright/test'
import { fixtureWorkspace, readApi, writeApi } from './helpers'

test('explicit tip allocation is entered at checkout and retained in installments and refunds', async ({
  page,
}) => {
  test.setTimeout(240_000)
  const { order, cash } = await workspace(page)
  await writeApi(page, 'PUT', 'sales/settings', {
    revision: 2,
    confirmed: true,
    tax_mode: 'none',
    tax_name: 'Prueba',
    tax_rate: '0',
    tip_enabled: true,
    tip_tax_mode: 'excluded',
  })
  await page.goto(`/pedidos/${order.data.id}/cobrar`)
  await page.getByLabel('Propina voluntaria', { exact: true }).fill('2')
  await page.getByRole('button', { name: 'Actualizar total', exact: true }).click()
  await page.getByRole('checkbox', { name: /Confirmo que el cliente/ }).check()
  await page
    .getByRole('checkbox', { name: 'Desglosar propina en cada pago de esta cuenta', exact: true })
    .check()
  await page.getByLabel('Propina incluida en este pago', { exact: true }).fill('1')
  await page.getByLabel('Importe de este pago', { exact: true }).fill('6')
  await page.getByLabel('Efectivo recibido', { exact: true }).fill('6')
  await page.screenshot({ path: 'test-results/explicit-tip-checkout.png', fullPage: true })
  await page.getByRole('button', { name: 'Confirmar cobro en efectivo', exact: true }).click()
  await expect(page).toHaveURL(/\/ventas\/\d+$/, { timeout: 45_000 })
  const saleId = page.url().split('/').pop()!
  let current = await readApi<{
    data: {
      tip_allocation_enabled: boolean
      payments: { tip_allocation_amount: string }[]
      refunds: { tip_allocation_amount: string }[]
    }
  }>(page, `sales/${saleId}`)
  expect(current.data.tip_allocation_enabled).toBe(true)
  expect(current.data.payments[0].tip_allocation_amount).toBe('1.0000')
  await page.getByRole('button', { name: 'Agregar pagos', exact: true }).click()
  await page.getByLabel('Propina incluida en el pago a preparar', { exact: true }).fill('1')
  await page.getByLabel('Efectivo recibido para este pago', { exact: true }).fill('6')
  await page.getByRole('button', { name: 'Agregar pago al lote', exact: true }).click()
  await page.getByRole('button', { name: 'Confirmar lote de pagos', exact: true }).click()
  await expect(page.getByRole('button', { name: 'Agregar pagos', exact: true })).toHaveCount(0)
  await page.getByRole('button', { name: 'Devolución parcial', exact: true }).click()
  await page.getByLabel('Importe a devolver del pago', { exact: true }).fill('2')
  await page.getByLabel('Propina incluida en esta devolucion', { exact: true }).fill('0.5')
  await page.getByRole('dialog').screenshot({ path: 'test-results/explicit-tip-refund.png' })
  await page.getByRole('button', { name: 'Agregar devolución al lote', exact: true }).click()
  await page
    .getByLabel('Motivo de la devolución parcial', { exact: true })
    .fill('Propina parcial confirmada')
  await page.getByRole('button', { name: 'Confirmar devolución parcial', exact: true }).click()
  await expect(page.getByRole('dialog')).toHaveCount(0)
  current = await readApi(page, `sales/${saleId}`)
  expect(current.data.payments[1].tip_allocation_amount).toBe('1.0000')
  expect(current.data.refunds[0].tip_allocation_amount).toBe('0.5000')
  await page.goto(`/caja/sesiones/${cash.data.id}`)
  const settlement = page.getByRole('region', { name: 'Resumen de cobros de caja', exact: true })
  await expect(settlement.getByText('Cobrada: $ 2,00', { exact: true })).toBeVisible()
  await expect(settlement.getByText(/Neto conocido:\s+\$\s+1,50/)).toBeVisible()
  await settlement.screenshot({ path: 'test-results/explicit-tip-cash-summary.png' })
})

test('cash settlement keeps pending and electronic amounts outside physical cash', async ({
  page,
}) => {
  test.setTimeout(180_000)
  const { order, cash, method } = await workspace(page)
  const methods = await readApi<{ data: { id: number; revision: number; code: string }[] }>(
    page,
    'payment-methods',
  )
  const cashMethod = methods.data.find((m) => m.code === 'cash')!
  const sale = await writeApi<{ data: { id: number; revision: number } }>(
    page,
    'POST',
    `orders/${order.data.id}/collect`,
    {
      idempotency_key: crypto.randomUUID(),
      cash_session_id: cash.data.id,
      cash_revision: 1,
      order_revision: 1,
      settings_revision: 2,
      discount_amount: '0',
      expected_total: '10',
      payment_amount: '2',
      received_amount: '2',
      payment_method_id: cashMethod.id,
      method_revision: cashMethod.revision,
    },
  )
  const pending = await writeApi<{ data: { id: number } }>(
    page,
    'POST',
    `sales/${sale.data.id}/payment-verifications`,
    {
      idempotency_key: crypto.randomUUID(),
      sale_revision: sale.data.revision,
      expected_balance: '8',
      cash_session_id: cash.data.id,
      cash_revision: 2,
      payments: [
        {
          payment_method_id: method.data.id,
          method_revision: method.data.revision,
          amount: '3',
          received_amount: '3',
          reference: 'DEMO',
        },
      ],
    },
  )
  const root = await readApi<{ data: { created_at: string } }>(
    page,
    `payment-verifications/${pending.data.id}`,
  )
  const day = new Intl.DateTimeFormat('sv-SE', { timeZone: 'America/Bogota' }).format(
    new Date(root.data.created_at),
  )
  await page.goto('/ventas/verificaciones')
  await page.getByText('Informe de verificaciones y Nexora Capture', { exact: true }).click()
  await page.getByLabel('Verificaciones desde', { exact: true }).fill(day)
  await page.getByLabel('Verificaciones hasta', { exact: true }).fill(day)
  await page
    .getByRole('button', { name: 'Consultar verificaciones del periodo', exact: true })
    .click()
  const operations = page.getByRole('region', {
    name: 'Resultado verificaciones y Capture',
    exact: true,
  })
  await expect(operations.getByRole('row').filter({ hasText: 'Pendientes' })).toContainText(
    'No disponible',
  )
  await page.getByRole('button', { name: 'Preparar reporte Excel', exact: true }).click()
  await page.getByRole('button', { name: 'Ver para imprimir / PDF', exact: true }).click()
  const preview = page.getByRole('dialog', {
    name: 'Vista para imprimir o guardar PDF',
    exact: true,
  })
  await expect(
    preview.getByRole('heading', {
      name: 'Solicitudes creadas en el periodo, estado actual',
      exact: true,
    }),
  ).toBeVisible()
  await preview.screenshot({ path: 'test-results/payment-operations-report.png' })
  await page.getByRole('button', { name: 'Cerrar vista', exact: true }).click()
  await page.goto(`/caja/sesiones/${cash.data.id}`)
  const report = page.getByRole('region', { name: 'Resumen de cobros de caja', exact: true })
  await expect(report.getByText('Pendiente de verificar (1)', { exact: true })).toBeVisible({
    timeout: 45_000,
  })
  await expect(report.getByRole('row').filter({ hasText: 'Efectivo' })).toContainText('$ 2,00')
  await writeApi(page, 'POST', `payment-verifications/${pending.data.id}/resolve`, {
    idempotency_key: crypto.randomUUID(),
    revision: 1,
    action: 'approve',
  })
  await expect(report.getByText('Pendiente de verificar (0)', { exact: true })).toBeVisible({
    timeout: 20_000,
  })
  await expect(
    report.getByRole('row').filter({ hasText: 'Transferencia a verificar' }),
  ).toContainText('$ 3,00')
  await expect(report.getByText('Sin conciliar: 1', { exact: true })).toBeVisible()
  await expect(
    report.getByText('Total cobrado registrado (2 pagos)', { exact: true }),
  ).toBeVisible()
  await report.getByText('Abonos y combinacion de metodos', { exact: true }).click()
  await expect(
    report.getByText('No completaban el total original (2 pagos)', { exact: true }),
  ).toBeVisible()
  await expect(
    report.getByText('Con otro metodo ya registrado (1 pagos)', { exact: true }),
  ).toBeVisible()
  await expect(
    report.getByText('Propina no disponible: sin desglose.', { exact: true }),
  ).toHaveCount(2)
  await report.getByText('Custodia actual de la sucursal', { exact: true }).click()
  await expect(report.getByText('Fondos aun con repartidores (0)', { exact: true })).toBeVisible()
  await expect(report.getByText('Cobros pendientes de entrega (0)', { exact: true })).toBeVisible()
  const current = await readApi<{ data: { expected_amount: string } }>(
    page,
    `cash/sessions/${cash.data.id}`,
  )
  expect(current.data.expected_amount).toBe('2.0000')
  await report.screenshot({ path: 'test-results/cash-settlement-summary.png' })
  await report.getByText('Desglose del efectivo por origen', { exact: true }).click()
  await expect(
    report.getByRole('row').filter({ hasText: 'Cobros de ventas en efectivo' }),
  ).toContainText('$ 2,00')
  await report.getByRole('link', { name: 'Revisar pagos no efectivos de esta caja' }).click()
  await expect(page.getByLabel('Sesion de caja (numero)', { exact: true })).toHaveValue(
    String(cash.data.id),
  )
  await expect(page.getByRole('heading', { name: 'Historial de pagos', exact: true })).toBeVisible()
  await expect(page.getByText('Transferencia a verificar', { exact: true }).first()).toBeVisible()
})

test('terminal payment notices recover requests and do not interrupt another order', async ({
  page,
}) => {
  test.setTimeout(180_000)
  const { order, cash, method } = await workspace(page)
  const baseline = page.waitForResponse(
    (r) => r.url().includes('/payment-verifications/updates?') && r.status() === 200,
  )
  await page.goto('/pedidos')
  await baseline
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
  await expect(page.getByRole('button', { name: /Avisos de pagos: [1-9]/ })).toBeVisible({
    timeout: 25_000,
  })
  await expect(page).toHaveURL(/\/pedidos$/)
  await page.getByRole('button', { name: /Avisos de pagos:/ }).click()
  const center = page.getByRole('dialog', { name: 'Avisos de pagos', exact: true })
  await expect(center.getByRole('link', { name: 'Recuperar cobro', exact: true })).toBeVisible({
    timeout: 20_000,
  })
  await center.getByRole('link', { name: 'Recuperar cobro', exact: true }).click()
  await expect(page.getByRole('region', { name: 'Pago pendiente de verificacion' })).toBeVisible({
    timeout: 45_000,
  })
  await page.goto('/pedidos')
  await writeApi(page, 'POST', `payment-verifications/${pending.data.id}/resolve`, {
    idempotency_key: crypto.randomUUID(),
    revision: 1,
    action: 'reject',
    reason: 'Verificacion de prueba rechazada',
  })
  await expect(page).toHaveURL(/\/pedidos$/)
  await page.getByRole('button', { name: /Avisos de pagos:/ }).click()
  const reopened = page.getByRole('dialog', { name: 'Avisos de pagos', exact: true })
  await reopened.getByLabel('Estado de solicitudes', { exact: true }).selectOption('rejected')
  await expect(reopened.getByText(/Pago rechazado/).first()).toBeVisible({ timeout: 20_000 })
  await reopened.screenshot({ path: 'test-results/payment-notification-center.png' })
  const unchanged = await readApi<{ data: { sale_id: number | null } }>(
    page,
    `orders/${order.data.id}`,
  )
  expect(unchanged.data.sale_id).toBeNull()
})

test('delivery cards show payment verification independently from dispatch status', async ({
  page,
}) => {
  test.setTimeout(180_000)
  const { scope, order, cash, method } = await workspace(page, ['takeaway', 'delivery'])
  const source = await readApi<{ data: { items: { product_id: number }[] } }>(
    page,
    `orders/${order.data.id}`,
  )
  const delivery = await writeApi<{ data: { id: number } }>(page, 'POST', 'orders', {
    idempotency_key: crypto.randomUUID(),
    branch_id: scope.branches[0].id,
    channel: 'delivery',
    currency: 'COP',
    delivery: {
      recipient_name: 'Cliente verificacion',
      phone: '3000000000',
      address: 'Direccion de prueba',
    },
    items: [
      {
        product_id: source.data.items[0].product_id,
        product_revision: 1,
        quantity: 1,
        expected_unit_price: '10',
      },
    ],
  })
  const pending = await writeApi<{ data: { id: number } }>(
    page,
    'POST',
    `orders/${delivery.data.id}/payment-verifications`,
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
  await page.goto('/terminal/domicilios')
  const card = page.getByRole('button', {
    name: `Ver domicilio de Cliente verificacion, pedido #${delivery.data.id}`,
    exact: true,
  })
  await expect(card.getByText('Pago por verificar: 1', { exact: true })).toBeVisible({
    timeout: 45_000,
  })
  await expect(card.locator('.delivery-state')).toHaveText('Sin asignar')
  await card.screenshot({ path: 'test-results/payment-delivery-indicators.png' })
  await writeApi(page, 'POST', `payment-verifications/${pending.data.id}/resolve`, {
    idempotency_key: crypto.randomUUID(),
    revision: 1,
    action: 'approve',
  })
  await expect(card.getByText('Verificacion aprobada', { exact: true })).toBeVisible({
    timeout: 20_000,
  })
  await expect(card.locator('.delivery-state')).toHaveText('Sin asignar')
  await expect(page).toHaveURL(/\/terminal\/domicilios$/)
})

async function workspace(page: Page, channels = ['takeaway']) {
  await fixtureWorkspace(page, 'Payment reservations')
  const scope = await readApi<{ branches: { id: number }[] }>(page, 'operations/context')
  const method = await writeApi<{ data: { id: number; revision: number } }>(
    page,
    'POST',
    'payment-methods',
    {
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
        channels,
        allow_partial: true,
        allow_mixed: true,
        require_reference: false,
        usage_permission: null,
        verification_requirement: 'required',
        verification_separate_approver: false,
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
  const cash = await writeApi<{ data: { id: number } }>(
    page,
    'POST',
    `cash/registers/${registers.data[0].id}/open`,
    {
      idempotency_key: crypto.randomUUID(),
      opening_amount: '0',
      currency: 'COP',
    },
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
  return { scope, method, cash, order }
}

test('a collector sees aggregate holds without verifier access and can collect after rejection', async ({
  page,
  browser,
}) => {
  test.setTimeout(180_000)
  const { scope, method, cash, order } = await workspace(page)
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
  const role = await writeApi<{ id: number }>(page, 'POST', 'roles', {
    name: 'Cajero sin verificador',
    permissions: ['sales.collect', 'orders.view'],
  })
  const email = `collector-${crypto.randomUUID()}@example.test`
  const password = `Collector-${crypto.randomUUID()}A1`
  await writeApi(page, 'POST', 'employees', {
    idempotency_key: crypto.randomUUID(),
    name: 'Cajero de prueba',
    email,
    role_id: role.id,
    is_active: true,
    branch_ids: [scope.branches[0].id],
    password,
    password_confirmation: password,
  })
  const staff = await browser.newContext()
  const cashier = await staff.newPage()
  await cashier.goto('http://127.0.0.1:5199/ingresar')
  await cashier.getByLabel('Correo electr\u00f3nico', { exact: true }).fill(email)
  await cashier.getByLabel('Contrase\u00f1a', { exact: true }).fill(password)
  await cashier.getByRole('button', { name: 'Entrar a mi espacio', exact: true }).click()
  await expect(cashier).not.toHaveURL(/ingresar$/)
  await cashier.goto(`http://127.0.0.1:5199/pedidos/${order.data.id}/cobrar`)
  await expect(cashier.getByRole('status', { name: 'Importes en verificacion' })).toBeVisible({
    timeout: 30_000,
  })
  await cashier.getByLabel('Efectivo recibido', { exact: true }).fill('10')
  await expect(
    cashier.getByRole('button', { name: 'Confirmar cobro en efectivo', exact: true }),
  ).toBeDisabled()
  expect(
    (
      await cashier.request.get('http://127.0.0.1:5199/api/v1/payment-verifications', {
        headers: { Origin: 'http://127.0.0.1:5199', Accept: 'application/json' },
      })
    ).status(),
  ).toBe(403)
  await cashier.screenshot({ path: 'test-results/payment-reserved-collector.png', fullPage: true })
  await writeApi(page, 'POST', `payment-verifications/${pending.data.id}/resolve`, {
    idempotency_key: crypto.randomUUID(),
    revision: 1,
    action: 'reject',
    reason: 'Transferencia no confirmada',
  })
  await expect(cashier.getByRole('status', { name: 'Importes en verificacion' })).toHaveCount(0, {
    timeout: 15_000,
  })
  await expect(
    cashier.getByRole('button', { name: 'Confirmar cobro en efectivo', exact: true }),
  ).toBeEnabled()
  const collection = cashier.waitForResponse(
    (r) => r.url().endsWith(`/orders/${order.data.id}/collect`) && r.request().method() === 'POST',
  )
  await cashier.getByRole('button', { name: 'Confirmar cobro en efectivo', exact: true }).click()
  expect((await collection).status()).toBe(201)
  const final = await readApi<{ data: { sale_id: number } }>(page, `orders/${order.data.id}`)
  const sale = await readApi<{ data: { payments: unknown[]; balance_due: string } }>(
    page,
    `sales/${final.data.sale_id}`,
  )
  expect(sale.data.payments).toHaveLength(1)
  expect(Number(sale.data.balance_due)).toBe(0)
  await staff.close()
})

test('a lost verification response keeps the exact retry despite live pending holds', async ({
  page,
}) => {
  test.setTimeout(180_000)
  const { order } = await workspace(page)
  await page.goto(`/pedidos/${order.data.id}/cobrar`)
  await page.getByRole('button', { name: /M\u00e9todo:/ }).click()
  await page
    .getByRole('dialog')
    .getByRole('button', { name: 'Transferencia a verificar', exact: false })
    .click()
  const bodies: string[] = []
  await page.route(`**/api/v1/orders/${order.data.id}/payment-verifications`, async (route) => {
    bodies.push(route.request().postData()!)
    const response = await route.fetch()
    expect(response.status()).toBe(201)
    if (bodies.length === 1) await route.abort('failed')
    else await route.fulfill({ response })
  })
  await page.getByRole('button', { name: 'Enviar a verificacion', exact: true }).click()
  await expect(page.getByRole('button', { name: 'Reintentar cobro', exact: true })).toBeVisible()
  await expect(page.getByRole('status', { name: 'Importes en verificacion' })).toBeVisible({
    timeout: 20_000,
  })
  await expect(page.getByRole('button', { name: 'Reintentar cobro', exact: true })).toBeEnabled()
  await page.getByRole('button', { name: 'Reintentar cobro', exact: true }).click()
  await expect(page.getByRole('region', { name: 'Pago pendiente de verificacion' })).toBeVisible()
  expect(bodies).toHaveLength(2)
  expect(bodies[0]).toBe(bodies[1])
  const requests = await readApi<{ data: { id: number }[] }>(
    page,
    `payment-verifications?order_id=${order.data.id}`,
  )
  expect(requests.data).toHaveLength(1)
  const untouched = await readApi<{ data: { sale_id: number | null } }>(
    page,
    `orders/${order.data.id}`,
  )
  expect(untouched.data.sale_id).toBeNull()
  await writeApi(page, 'POST', `payment-verifications/${requests.data[0].id}/resolve`, {
    idempotency_key: crypto.randomUUID(),
    revision: 1,
    action: 'approve',
  })
  await expect(page.getByRole('region', { name: 'Pago pendiente de verificacion' })).toHaveCount(
    0,
    { timeout: 15_000 },
  )
})

test('prepared installments never appear as collected money in the payment summary', async ({
  page,
}) => {
  test.setTimeout(180_000)
  const { order, cash } = await workspace(page)
  const methods = await readApi<{ data: { id: number; revision: number; kind: string }[] }>(
    page,
    'payment-methods',
  )
  const method = methods.data.find((m) => m.kind === 'cash')!
  const sale = await writeApi<{ data: { id: number } }>(
    page,
    'POST',
    `orders/${order.data.id}/collect`,
    {
      idempotency_key: crypto.randomUUID(),
      cash_session_id: cash.data.id,
      cash_revision: 1,
      order_revision: 1,
      settings_revision: 2,
      discount_amount: '0',
      expected_total: '10',
      payment_amount: '2',
      received_amount: '2',
      payment_method_id: method.id,
      method_revision: method.revision,
    },
  )
  await page.goto(`/ventas/${sale.data.id}`)
  await page.getByRole('button', { name: 'Agregar pagos', exact: true }).click()
  const summary = page.getByRole('region', { name: 'Estado real de los pagos' })
  await expect(summary).toBeVisible()
  await expect(
    summary.locator('div').filter({ has: page.getByText('Total de la cuenta', { exact: true }) }),
  ).toContainText('$ 10,00')
  await expect(
    summary.locator('div').filter({ has: page.getByText('Cobrado neto', { exact: true }) }),
  ).toContainText('$ 2,00')
  await expect(
    summary.locator('div').filter({ has: page.getByText('Saldo pendiente real', { exact: true }) }),
  ).toContainText('$ 8,00')
  await expect(
    summary.locator('div').filter({ has: page.getByText('En verificacion', { exact: true }) }),
  ).toContainText('$ 0,00')
  await page.getByLabel('Importe a agregar', { exact: true }).fill('3')
  await page.getByLabel('Efectivo recibido para este pago', { exact: true }).fill('3')
  await page.getByRole('button', { name: 'Agregar pago al lote', exact: true }).click()
  await expect(
    summary.locator('div').filter({ has: page.getByText('Cobrado neto', { exact: true }) }),
  ).toContainText('$ 2,00')
  await expect(
    summary.locator('div').filter({ has: page.getByText('Saldo pendiente real', { exact: true }) }),
  ).toContainText('$ 8,00')
  await expect(page.getByText(/Disponible para preparar otros pagos:/)).toContainText('$ 5,00')
  await summary.screenshot({ path: 'test-results/payment-balance-summary.png' })
  const current = await readApi<{ data: { payments: unknown[]; balance_due: string } }>(
    page,
    `sales/${sale.data.id}`,
  )
  expect(current.data.payments).toHaveLength(1)
  expect(Number(current.data.balance_due)).toBe(8)
})

test('order cards receive real payment decisions without navigating away', async ({ page }) => {
  test.setTimeout(180_000)
  const { order, cash, method } = await workspace(page)
  let subscribed = false
  page.on('websocket', (socket) =>
    socket.on('framereceived', ({ payload }) => {
      if (String(payload).includes('pusher_internal:subscription_succeeded')) subscribed = true
    }),
  )
  await page.goto('/pedidos')
  await expect.poll(() => subscribed, { timeout: 30_000 }).toBe(true)
  const card = page.locator('.terminal-order-row').filter({ hasText: `#${order.data.id}` })
  const body = {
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
  }
  const pending = await writeApi<{ data: { id: number } }>(
    page,
    'POST',
    `orders/${order.data.id}/payment-verifications`,
    body,
  )
  await expect(card.getByText('Pago por verificar: 1', { exact: true })).toBeVisible()
  await writeApi(page, 'POST', `payment-verifications/${pending.data.id}/resolve`, {
    idempotency_key: crypto.randomUUID(),
    revision: 1,
    action: 'reject',
    reason: 'Verificacion rechazada por operador',
  })
  await expect(card.getByText('Verificacion rechazada', { exact: true })).toBeVisible()
  await expect(card.getByText('Verificacion rechazada', { exact: true })).toHaveCSS(
    'background-color',
    'rgb(255, 235, 237)',
  )
  await expect(card.getByText('Pago por verificar: 1', { exact: true })).toHaveCount(0)
  await card.screenshot({ path: 'test-results/payment-order-indicators.png' })
  const second = await writeApi<{ data: { id: number } }>(
    page,
    'POST',
    `orders/${order.data.id}/payment-verifications`,
    { ...body, idempotency_key: crypto.randomUUID() },
  )
  await writeApi(page, 'POST', `payment-verifications/${second.data.id}/resolve`, {
    idempotency_key: crypto.randomUUID(),
    revision: 1,
    action: 'approve',
  })
  await expect(card.getByText('Verificacion aprobada', { exact: true })).toBeVisible()
  await expect(page).toHaveURL(/\/pedidos$/)
})

test('table payment indicators preserve occupation until the existing release flow', async ({
  page,
}) => {
  test.setTimeout(180_000)
  const { scope, order, cash, method } = await workspace(page, ['takeaway', 'dine_in'])
  const source = await readApi<{ data: { items: { product_id: number }[] } }>(
    page,
    `orders/${order.data.id}`,
  )
  const room = await writeApi<{ data: { id: number } }>(page, 'POST', 'dining-rooms', {
    idempotency_key: crypto.randomUUID(),
    branch_id: scope.branches[0].id,
    name: 'Salon pagos',
    color: '#123456',
    is_active: true,
  })
  const table = await writeApi<{ data: { id: number } }>(
    page,
    'POST',
    `dining-rooms/${room.data.id}/tables`,
    {
      idempotency_key: crypto.randomUUID(),
      room_revision: 1,
      name: 'Mesa pagos',
      shape: 'square',
      capacity: 4,
      color: '#123456',
      is_active: true,
    },
  )
  const attention = await writeApi<{ data: { id: number } }>(page, 'POST', 'dining-sessions', {
    idempotency_key: crypto.randomUUID(),
    branch_id: scope.branches[0].id,
    tables: [{ id: table.data.id, revision: 1 }],
    guest_count: null,
    waiter_id: null,
    notes: '',
  })
  const dining = await writeApi<{ data: { id: number } }>(page, 'POST', 'orders', {
    idempotency_key: crypto.randomUUID(),
    branch_id: scope.branches[0].id,
    channel: 'dine_in',
    currency: 'COP',
    dining_session_id: attention.data.id,
    dining_session_revision: 1,
    items: [
      {
        product_id: source.data.items[0].product_id,
        product_revision: 1,
        quantity: 1,
        expected_unit_price: '10',
      },
    ],
  })
  const pending = await writeApi<{ data: { id: number } }>(
    page,
    'POST',
    `orders/${dining.data.id}/payment-verifications`,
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
  await page.goto('/pos')
  const card = page.locator('.digital-table').filter({ hasText: 'Mesa pagos' })
  await expect(card.getByText('Pago por verificar: 1', { exact: true })).toBeVisible({
    timeout: 45_000,
  })
  await expect(card).toHaveAttribute('data-state', 'occupied')
  const bounds = await card.boundingBox()
  const badge = await card.getByRole('group', { name: 'Verificacion de pagos' }).boundingBox()
  expect(badge!.y + badge!.height).toBeLessThanOrEqual(bounds!.y + bounds!.height)
  await card.screenshot({ path: 'test-results/payment-table-indicators.png' })
  await writeApi(page, 'POST', `payment-verifications/${pending.data.id}/resolve`, {
    idempotency_key: crypto.randomUUID(),
    revision: 1,
    action: 'approve',
  })
  await expect(card.getByText('Verificacion aprobada', { exact: true })).toBeVisible({
    timeout: 15_000,
  })
  await expect(card).toHaveAttribute('data-state', 'paid')
  const overview = await readApi<{ data: { session: { id: number } | null }[] }>(
    page,
    `dining-rooms/${room.data.id}/occupancy`,
  )
  expect(overview.data[0].session?.id).toBe(attention.data.id)
})
