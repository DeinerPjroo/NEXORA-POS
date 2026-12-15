import { verifyCaptureCameraReturn } from './helpers'
import { test, expect } from '@playwright/test'
import { fixtureWorkspace, readApi, writeApi, insecurePhoneOrigin } from './helpers'

test('linked phone receives a queued request and sends its real photo to cashier', async ({
  page,
  browser,
}) => {
  test.setTimeout(180_000)
  await fixtureWorkspace(page, 'Capture linked phone')
  const context = await readApi<{ branches: { id: number; name: string }[] }>(
    page,
    'operations/context',
  )
  await page.goto('/ventas/instrumentos')
  await page.getByRole('button', { name: 'Nuevo instrumento', exact: true }).click()
  let dialog = page.getByRole('dialog').first()
  await dialog.getByLabel('Nombre', { exact: true }).fill('Bancolombia DEMO')
  await dialog.getByLabel('Codigo interno', { exact: true }).fill('demo-bank')
  await dialog.getByLabel('Entidad financiera', { exact: true }).fill('Bancolombia DEMO')
  await dialog.getByLabel('Titular', { exact: true }).fill('DATOS DE PRUEBA')
  await dialog.getByLabel('Numero de cuenta o billetera', { exact: true }).fill('DEMO-ACCOUNT-1234')
  await dialog.getByRole('button', { name: 'Guardar instrumento', exact: true }).click()
  await expect(page.getByRole('dialog')).toHaveCount(0)
  await page.getByRole('button', { name: 'Datafonos', exact: true }).click()
  await page.getByRole('button', { name: 'Nuevo instrumento', exact: true }).click()
  dialog = page.getByRole('dialog').first()
  await dialog.getByLabel('Nombre', { exact: true }).fill('Datafono DEMO')
  await dialog.getByLabel('Codigo interno', { exact: true }).fill('demo-card')
  await dialog.getByLabel('Proveedor', { exact: true }).fill('Proveedor DEMO')
  await dialog
    .getByLabel('Identificador comercial del dispositivo', { exact: true })
    .fill('DEMO-DEVICE-01')
  await dialog.getByLabel(context.branches[0].name, { exact: true }).check()
  await dialog.getByRole('button', { name: 'Elegir cuenta receptora', exact: true }).click()
  await page.getByRole('button', { name: /Bancolombia DEMO.*1234/ }).click()
  await dialog.getByRole('button', { name: 'Guardar instrumento', exact: true }).click()
  await expect(page.getByRole('dialog')).toHaveCount(0)
  await expect(
    page.getByRole('cell', { name: 'Datafono DEMO demo-card', exact: false }),
  ).toBeVisible()
  await writeApi<{ data: { id: number } }>(page, 'POST', 'payment-methods', {
    idempotency_key: crypto.randomUUID(),
    code: 'bank',
    name: 'Transferencia DEMO',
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
      instrument_requirement: 'required',
      instrument_kind: 'receiver',
      evidence_requirement: 'required',
      evidence_upload: false,
      evidence_qr: false,
      evidence_device: true,
    },
  })
  const category = await writeApi<{ id: number }>(page, 'POST', 'categories', {
    name: 'Menu',
    color: '#123456',
    is_active: true,
  })
  const product = await writeApi<{ data: { id: number } }>(page, 'POST', 'products', {
    name: 'Pizza',
    sku: 'BANK-PIZZA',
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
    branch_id: context.branches[0].id,
    channel: 'takeaway',
    currency: 'COP',
    items: [
      { product_id: product.data.id, product_revision: 1, quantity: 1, expected_unit_price: '10' },
    ],
  })
  await page.goto(`/pedidos/${order.data.id}/cobrar`)
  await page.getByRole('button', { name: /M\u00e9todo:/ }).click()
  await page
    .getByRole('dialog')
    .getByRole('button', { name: 'Transferencia DEMO', exact: false })
    .click()
  await page.getByRole('button', { name: 'Elegir cuenta receptora', exact: true }).click()
  await page.getByRole('button', { name: /Bancolombia DEMO.*1234/ }).click()
  await expect(
    page.getByRole('button', { name: 'Confirmar pago manual', exact: true }),
  ).toBeDisabled()
  await page.getByRole('button', { name: 'Foto con telefono vinculado', exact: true }).click()
  const deviceDialog = page.getByRole('dialog', {
    name: 'Foto con telefono vinculado',
    exact: true,
  })
  await deviceDialog
    .getByRole('button', { name: 'Vincular telefono a la caja', exact: true })
    .click()
  const pairDialog = page.getByRole('dialog', { name: 'Vincular telefono a caja', exact: true })
  const pairingResponse = page.waitForResponse(
    (r) => r.url().endsWith('/capture-devices/pairing') && r.request().method() === 'POST',
  )
  await pairDialog.getByRole('button', { name: 'Generar QR para vincular', exact: true }).click()
  const responseQr = await pairingResponse
  expect(responseQr.status()).toBe(201)
  const payload = (await responseQr.json()) as { data: { url: string } }
  await expect(pairDialog.getByAltText('QR para vincular telefono')).toBeVisible()
  const mobileContext = await browser.newContext({
    viewport: { width: 390, height: 844 },
    isMobile: true,
    hasTouch: true,
  })
  const lanPhone = process.env.NEXORA_E2E_PHONE_HTTP === '1'
  if (lanPhone) await insecurePhoneOrigin(mobileContext)
  const phone = await mobileContext.newPage()
  const authCalls: string[] = []
  const captureFrames: string[] = []
  phone.on('websocket', (socket) =>
    socket.on('framereceived', (event) => captureFrames.push(String(event.payload))),
  )
  phone.on('request', (r) => {
    if (r.url().includes('/auth/me')) authCalls.push(r.url())
  })
  // Keep the real scoped path/secret while routing only to the isolated test server.
  const url = new URL(payload.data.url)
  url.host = lanPhone ? '192.168.1.4:5197' : '127.0.0.1:5199'
  await phone.goto(url.href)
  await phone.bringToFront()
  if (lanPhone) {
    expect(await phone.evaluate(() => isSecureContext)).toBe(false)
    expect(await phone.evaluate(() => typeof crypto.randomUUID)).toBe('undefined')
  }
  await phone.getByLabel('Nombre del telefono', { exact: true }).fill('Telefono E2E')
  await phone.getByRole('button', { name: 'Vincular a la caja', exact: true }).click()
  await expect(phone.getByRole('heading', { name: 'Telefono E2E', exact: true })).toBeVisible({
    timeout: 30_000,
  })
  if (process.env.NEXORA_E2E_REVERB === '1' && !lanPhone)
    await expect(phone.getByRole('status', { name: 'Conexion Capture' })).toContainText(
      'Conectado en tiempo real',
      { timeout: 30_000 },
    )
  if (lanPhone)
    await expect(phone.getByRole('status', { name: 'Conexion Capture' })).toContainText(
      'Actualizacion automatica cada 5 segundos',
    )
  const cookies = await mobileContext.cookies()
  expect(cookies).toHaveLength(1)
  expect(cookies[0].name).toBe('nexora_capture_device')
  expect(cookies[0].httpOnly).toBe(true)
  expect(cookies[0].path).toBe('/api/v1/capture-public/device')
  expect(authCalls).toHaveLength(0)
  await expect(pairDialog).toHaveCount(0)
  await expect(
    deviceDialog.getByRole('button', { name: 'Solicitar fotografia a este telefono', exact: true }),
  ).toBeEnabled()
  await deviceDialog
    .getByRole('button', { name: 'Solicitar fotografia a este telefono', exact: true })
    .click()
  if (process.env.NEXORA_E2E_REVERB === '1' && !lanPhone) {
    await expect
      .poll(() => captureFrames.filter((frame) => frame.includes('capture.changed')).length, {
        timeout: 30_000,
      })
      .toBeGreaterThan(0)
    for (const frame of captureFrames) {
      const event = JSON.parse(frame) as { event: string; data: string }
      if (event.event === 'capture.changed')
        expect(JSON.parse(event.data)).toEqual({ refresh: true })
    }
  }
  await phone.bringToFront()
  await phone.getByRole('button', { name: /Solicitud 1.*Fotografiar comprobante/ }).click()
  await expect(phone.getByLabel('Foto para la solicitud', { exact: true })).toHaveAttribute(
    'capture',
    'environment',
  )
  const photo = await page.evaluate(() => {
    const c = document.createElement('canvas')
    c.width = 400
    c.height = 600
    const ctx = c.getContext('2d')!
    ctx.fillStyle = 'white'
    ctx.fillRect(0, 0, 400, 600)
    ctx.fillStyle = 'black'
    ctx.font = '24px sans-serif'
    ctx.fillText('FOTO COLA DEMO', 20, 80)
    return c.toDataURL('image/jpeg').split(',')[1]
  })
  await phone.getByLabel('Foto para la solicitud', { exact: true }).setInputFiles({
    name: 'cola.jpg',
    mimeType: 'image/jpeg',
    buffer: Buffer.from(photo, 'base64'),
  })
  await verifyCaptureCameraReturn(phone, 'Vista previa de esta solicitud')
  await expect(phone.locator('main')).toHaveCSS('overflow-y', 'auto')
  await phone.screenshot({ path: 'test-results/payments-capture-linked-phone.png', fullPage: true })
  await phone.getByRole('button', { name: 'Enviar esta fotografia', exact: true }).click()
  await expect(
    phone.getByRole('status').filter({ hasText: 'Fotografia recibida en caja.' }),
  ).toBeVisible()
  await expect(deviceDialog).toHaveCount(0)
  await expect(page.getByAltText('Comprobante recibido', { exact: true })).toBeVisible()
  await expect
    .poll(() =>
      page
        .getByAltText('Comprobante recibido', { exact: true })
        .evaluate((img: HTMLImageElement) => img.naturalWidth),
    )
    .toBeGreaterThan(0)
  await page.screenshot({
    path: 'test-results/payments-capture-device-cashier.png',
    fullPage: true,
  })
  await mobileContext.close()
  const collected = page.waitForResponse(
    (response) =>
      response.url().endsWith(`/orders/${order.data.id}/collect`) &&
      response.request().method() === 'POST',
  )
  await page.getByRole('button', { name: 'Confirmar pago manual', exact: true }).click()
  const response = await collected
  expect(response.status()).toBe(201)
  const sale = (await response.json()) as {
    data: { payment: { evidence_id: number; instrument_snapshot: { name: string } } }
  }
  expect(sale.data.payment.instrument_snapshot.name).toBe('Bancolombia DEMO')
  expect(sale.data.payment.evidence_id).toBeGreaterThan(0)
  const image = await page.evaluate(async (id) => {
    const response = await fetch(`/api/v1/payment-evidence/${id}`, { credentials: 'include' })
    return { status: response.status, cache: response.headers.get('cache-control') }
  }, sale.data.payment.evidence_id)
  expect(image.status).toBe(200)
  expect(image.cache).toContain('no-store')
  const balance = await readApi<{ data: { expected_amount: string } }>(
    page,
    `cash/sessions/${cash.data.id}`,
  )
  expect(balance.data.expected_amount).toBe('0.0000')
})
