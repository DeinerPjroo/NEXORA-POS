import { test, expect } from '@playwright/test'
import { fixtureWorkspace, readApi, writeApi } from './helpers'

test('private evidence reaches checkout and is applied once without cash income', async ({
  page,
}) => {
  test.setTimeout(180_000)
  await fixtureWorkspace(page, 'Payment evidence')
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
      evidence_upload: true,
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
  await page.getByRole('button', { name: 'Adjuntar comprobante', exact: true }).click()
  const photo = await page.evaluate(() => {
    const c = document.createElement('canvas')
    c.width = 400
    c.height = 600
    const ctx = c.getContext('2d')!
    ctx.fillStyle = 'white'
    ctx.fillRect(0, 0, 400, 600)
    ctx.fillStyle = 'black'
    ctx.font = '24px sans-serif'
    ctx.fillText('COMPROBANTE DEMO', 30, 80)
    return c.toDataURL('image/jpeg').split(',')[1]
  })
  const captureDialog = page.getByRole('dialog', { name: 'Comprobante del pago' })
  await captureDialog.locator('input[type=file]').setInputFiles({
    name: 'comprobante.jpg',
    mimeType: 'image/jpeg',
    buffer: Buffer.from(photo, 'base64'),
  })
  await expect(captureDialog.getByAltText('Vista previa del comprobante')).toBeVisible()
  await captureDialog.getByRole('button', { name: 'Adjuntar a este pago', exact: true }).click()
  await expect(captureDialog).toHaveCount(0)
  await expect(page.getByRole('button', { name: 'Comprobante adjunto', exact: true })).toBeVisible()
  await page.screenshot({
    path: 'test-results/payments-private-evidence-checkout.png',
    fullPage: true,
  })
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
  await page.goto('/ventas/historial')
  await page.getByRole('button', { name: 'Exportar comprobante cifrado', exact: true }).click()
  const exportDialog = page.getByRole('dialog', {
    name: 'Copia privada del comprobante',
    exact: true,
  })
  await exportDialog
    .getByLabel(/Clave del archivo/)
    .fill('Archive-private-fixture-password-1234567890')
  await exportDialog
    .getByLabel('Motivo de la copia', { exact: true })
    .fill('Copia de prueba autorizada')
  expect(await exportDialog.evaluate((node) => node.scrollWidth <= node.clientWidth + 1)).toBe(true)
  await exportDialog.screenshot({ path: 'test-results/payment-evidence-private-export.png' })
  const download = page.waitForEvent('download')
  await exportDialog.getByRole('button', { name: 'Descargar ZIP cifrado', exact: true }).click()
  expect((await download).suggestedFilename()).toBe('nexora-comprobantes.zip')
  await expect(exportDialog).toHaveCount(0)
  await page.getByRole('button', { name: 'Exportar comprobante cifrado', exact: true }).click()
  await expect(page.getByRole('dialog').getByLabel(/Clave del archivo/)).toHaveValue('')
  await page.getByRole('dialog').getByRole('button', { name: 'Cancelar', exact: true }).click()
  const original = await page.request.get(
    `/api/v1/payment-evidence/${sale.data.payment.evidence_id}`,
    { headers: { Origin: 'http://127.0.0.1:5199', Accept: 'application/json' } },
  )
  expect(original.ok()).toBe(true)
  expect(
    (await readApi<{ data: { expected_amount: string } }>(page, `cash/sessions/${cash.data.id}`))
      .data.expected_amount,
  ).toBe('0.0000')
})
