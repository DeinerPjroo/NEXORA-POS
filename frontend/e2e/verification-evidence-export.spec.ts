import { test, expect } from '@playwright/test'
import { fixtureWorkspace, readApi, writeApi } from './helpers'

test('mobile verifier exports pending and rejected proof without payment and hides it on lock', async ({
  page,
}) => {
  test.setTimeout(180_000)
  await fixtureWorkspace(page, 'Verification evidence export')
  const context = await readApi<{ branches: { id: number }[] }>(page, 'operations/context')
  const method = await writeApi<{ data: { id: number; revision: number } }>(
    page,
    'POST',
    'payment-methods',
    {
      idempotency_key: crypto.randomUUID(),
      code: 'proof-export',
      name: 'Transferencia de prueba',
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
        evidence_requirement: 'required',
        evidence_upload: true,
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
    sku: 'VERIFY-EXPORT',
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
  const capture = await writeApi<{ data: { id: number } }>(page, 'POST', 'payment-captures', {
    idempotency_key: crypto.randomUUID(),
    order_id: order.data.id,
    order_revision: 1,
    cash_session_id: cash.data.id,
    payment_method_id: method.data.id,
    method_revision: method.data.revision,
    amount: '10',
  })
  const photo = await page.evaluate(() => {
    const canvas = document.createElement('canvas')
    canvas.width = 100
    canvas.height = 100
    canvas.getContext('2d')!.fillRect(0, 0, 100, 100)
    return canvas.toDataURL('image/jpeg').split(',')[1]
  })
  const token = decodeURIComponent(
    (await page.context().cookies()).find((cookie) => cookie.name === 'XSRF-TOKEN')!.value,
  )
  const upload = await page.request.post(`/api/v1/payment-captures/${capture.data.id}/evidence`, {
    headers: { Origin: 'http://127.0.0.1:5199', Accept: 'application/json', 'X-XSRF-TOKEN': token },
    multipart: {
      idempotency_key: crypto.randomUUID(),
      image: {
        name: 'synthetic.jpg',
        mimeType: 'image/jpeg',
        buffer: Buffer.from(photo, 'base64'),
      },
    },
  })
  expect(upload.status()).toBe(201)
  const evidence = (await upload.json()).data as { id: number }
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
      evidence_id: evidence.id,
    },
  )
  await page.setViewportSize({ width: 390, height: 844 })
  await page.goto('/ventas/verificaciones')
  await page.getByRole('button', { name: new RegExp(`Pendiente.*#${pending.data.id}`) }).click()
  await page.getByRole('button', { name: 'Ver comprobante', exact: true }).click()
  const proof = page.getByRole('dialog', { name: 'Comprobante privado', exact: true })
  await expect(proof.getByAltText('Comprobante de la solicitud')).toBeVisible()
  await proof.getByRole('button', { name: 'Exportar comprobante cifrado', exact: true }).click()
  const copy = page.getByRole('dialog', { name: 'Copia privada del comprobante', exact: true })
  await copy.getByLabel(/Clave del archivo/).fill('Private-fixture-archive-password-1234567890')
  await copy.getByLabel('Motivo de la copia', { exact: true }).fill('Conservar solicitud pendiente')
  expect(await copy.evaluate((node) => node.scrollWidth <= node.clientWidth + 1)).toBe(true)
  const download = page.waitForEvent('download')
  await copy.getByRole('button', { name: 'Descargar ZIP cifrado', exact: true }).click()
  expect((await download).suggestedFilename()).toBe('nexora-comprobantes.zip')
  await expect(copy).toHaveCount(0)
  await proof.getByRole('button', { name: 'Cerrar', exact: true }).click()
  await page.getByRole('dialog').getByRole('button', { name: 'Cerrar', exact: true }).click()
  await writeApi(page, 'POST', `payment-verifications/${pending.data.id}/resolve`, {
    idempotency_key: crypto.randomUUID(),
    revision: 1,
    action: 'reject',
    reason: 'Solicitud de prueba rechazada',
  })
  await page.getByRole('button', { name: 'Rechazados', exact: true }).click()
  await page.getByRole('button', { name: new RegExp(`Rechazado.*#${pending.data.id}`) }).click()
  await page.getByRole('button', { name: 'Ver comprobante', exact: true }).click()
  await proof.getByRole('button', { name: 'Exportar comprobante cifrado', exact: true }).click()
  await expect(copy.getByLabel(/Clave del archivo/)).toHaveValue('')
  await copy.getByLabel(/Clave del archivo/).fill('Private-fixture-archive-password-1234567890')
  await copy.getByLabel('Motivo de la copia', { exact: true }).fill('Conservar solicitud rechazada')
  const rejectedDownload = page.waitForEvent('download')
  await copy.getByRole('button', { name: 'Descargar ZIP cifrado', exact: true }).click()
  await rejectedDownload
  expect((await readApi<{ data: unknown[] }>(page, 'sales')).data).toHaveLength(0)
  expect(
    (await readApi<{ data: { expected_amount: string } }>(page, `cash/sessions/${cash.data.id}`))
      .data.expected_amount,
  ).toBe('0.0000')
  await proof.screenshot({ path: 'test-results/verification-evidence-mobile.png' })
  await proof.getByRole('button', { name: 'Exportar comprobante cifrado', exact: true }).click()
  await copy.getByLabel(/Clave del archivo/).fill('Private-fixture-archive-password-1234567890')
  await writeApi(page, 'POST', 'auth/screen/lock', {})
  await page.evaluate(() => window.dispatchEvent(new Event('nexora:screen-locked')))
  await expect(page.getByRole('dialog', { name: 'Pantalla bloqueada' })).toBeVisible()
  await expect(copy).toHaveCount(0)
  await expect(proof).toHaveCount(0)
})
