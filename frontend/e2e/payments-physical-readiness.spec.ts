import { test, expect } from '@playwright/test'
import { fixtureWorkspace, readApi, writeApi } from './helpers'

test('physical demo settings expose upload QR linked phone and optional verification in real checkout', async ({
  page,
}) => {
  test.setTimeout(180_000)
  await fixtureWorkspace(page, 'Physical Capture readiness')
  const scope = await readApi<{ branches: { id: number }[] }>(page, 'operations/context')
  await writeApi(page, 'POST', 'payment-methods', {
    idempotency_key: crypto.randomUUID(),
    code: 'transfer-demo',
    name: 'Transferencia',
    kind: 'non_cash',
    is_active: true,
    configuration: {
      schema_version: 1,
      icon: 'wallet',
      color: 'ocean',
      sort_order: 0,
      branch_ids: null,
      channels: ['dine_in', 'takeaway', 'delivery'],
      allow_partial: true,
      allow_mixed: true,
      require_reference: true,
      usage_permission: null,
      instrument_requirement: 'optional',
      instrument_kind: 'receiver',
      evidence_requirement: 'optional',
      evidence_upload: true,
      evidence_qr: true,
      evidence_device: true,
      verification_requirement: 'optional',
      verification_separate_approver: false,
    },
  })
  const category = await writeApi<{ id: number }>(page, 'POST', 'categories', {
    name: 'Menu',
    color: '#123456',
    is_active: true,
  })
  const product = await writeApi<{ data: { id: number } }>(page, 'POST', 'products', {
    name: 'Pizza prueba',
    sku: 'CAPTURE-READY',
    category_id: category.id,
    sale_price: '5',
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
      { product_id: product.data.id, product_revision: 1, quantity: 1, expected_unit_price: '5' },
    ],
  })
  await page.goto(`/pedidos/${order.data.id}/cobrar`)
  await page.getByRole('button', { name: /M\u00e9todo:/ }).click()
  await page
    .getByRole('dialog')
    .getByRole('button', { name: 'Transferencia', exact: false })
    .click()
  await page.getByLabel('Referencia del pago', { exact: true }).fill('COMPROBANTE-PRUEBA')
  await expect(
    page.getByRole('button', { name: 'Adjuntar comprobante', exact: true }),
  ).toBeVisible()
  await expect(
    page.getByRole('button', { name: 'Foto desde el telefono (QR)', exact: true }),
  ).toBeVisible()
  await expect(
    page.getByRole('button', { name: 'Foto con telefono vinculado', exact: true }),
  ).toBeVisible()
  const review = page.getByRole('checkbox', {
    name: 'Enviar a verificacion antes de cobrar',
    exact: true,
  })
  await expect(review).not.toBeChecked()
  await expect(
    page.getByRole('button', { name: 'Confirmar pago manual', exact: true }),
  ).toBeEnabled()
  await page.screenshot({
    path: 'test-results/physical-capture-checkout-controls.png',
    fullPage: true,
  })
  await review.check()
  await expect(
    page.getByRole('button', { name: 'Enviar a verificacion', exact: true }),
  ).toBeEnabled()
  await page.getByRole('button', { name: 'Foto desde el telefono (QR)', exact: true }).click()
  const qr = page.getByRole('dialog', { name: 'Nexora Capture', exact: true })
  const issued = page.waitForResponse(
    (r) => /payment-captures\/\d+\/qr$/.test(r.url()) && r.request().method() === 'POST',
  )
  await qr.getByRole('button', { name: 'Generar QR temporal', exact: true }).click()
  const data = (await (await issued).json()) as { data: { url: string } }
  expect(new URL(data.data.url).origin).toBe('http://192.168.1.4:5198')
  await expect(qr.getByAltText('QR temporal de Nexora Capture')).toBeVisible()
  await qr.getByRole('button', { name: 'Cerrar', exact: true }).click()
  await expect(qr).toHaveCount(0)
  await page.getByRole('button', { name: 'Foto con telefono vinculado', exact: true }).click()
  const device = page.getByRole('dialog', { name: 'Foto con telefono vinculado', exact: true })
  await device.getByRole('button', { name: 'Vincular telefono a la caja', exact: true }).click()
  const pairing = page.getByRole('dialog', { name: 'Vincular telefono a caja', exact: true })
  await pairing.getByRole('button', { name: 'Generar QR para vincular', exact: true }).click()
  await expect(pairing.getByAltText('QR para vincular telefono')).toBeVisible()
  const final = await readApi<{ data: { sale_id: number | null } }>(page, `orders/${order.data.id}`)
  expect(final.data.sale_id).toBeNull()
})
