import { test, expect } from '@playwright/test'
import { fixtureWorkspace, readApi, writeApi } from './helpers'

test('Studio publishes payment presentation into terminal without recording preview payments', async ({
  page,
}) => {
  test.setTimeout(180_000)
  await fixtureWorkspace(page, 'Studio payments')
  await page.goto('/admin/studio/cobros')
  const editor = page.getByRole('region', { name: 'Editor de cobros', exact: true })
  await editor.getByRole('button', { name: 'Cobro tactil', exact: true }).click()
  const preview = page.frameLocator('iframe')
  await expect(preview.locator('.digital-payment-methods > button').first()).toHaveCSS(
    'min-height',
    '80px',
  )
  await expect(preview.getByRole('button', { name: /Confirmar/ })).toBeDisabled()
  expect((await readApi<{ data: unknown[] }>(page, 'sales')).data).toHaveLength(0)
  await editor.getByRole('button', { name: 'Guardar borrador', exact: true }).click()
  await editor.getByRole('button', { name: /^Publicar dise/ }).click()
  await expect(editor).toContainText('Publicado 2')
  const category = await writeApi<{ id: number }>(page, 'POST', 'categories', {
    name: 'Menu',
    color: '#123456',
    is_active: true,
  })
  await writeApi(page, 'POST', 'products', {
    name: 'Pizza Studio',
    sku: 'STUDIO-PAY',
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
    tip_enabled: false,
  })
  const registers = await readApi<{ data: { id: number }[] }>(page, 'cash/registers')
  await writeApi(page, 'POST', `cash/registers/${registers.data[0].id}/open`, {
    idempotency_key: crypto.randomUUID(),
    opening_amount: '0',
    currency: 'COP',
  })
  await page.goto('/terminal/recogidas')
  await page.getByRole('button', { name: 'Agregar Pizza Studio', exact: true }).click()
  await page.getByRole('button', { name: 'GUARDAR RECOGIDA', exact: true }).click()
  await page.getByRole('button', { name: 'Pedidos', exact: true }).click()
  await page.locator('.pos-pickup-card').click()
  await page.getByRole('button', { name: 'Cobrar pedido', exact: true }).click()
  const checkout = page.getByRole('region', { name: 'Cobro en terminal', exact: true })
  await expect(checkout.locator('.studio-payment-controls')).toBeVisible()
  await expect(checkout.locator('.digital-payment-methods > button').first()).toHaveCSS(
    'min-height',
    '80px',
  )
  await expect(checkout.locator('.cash-tender-keypad')).toBeVisible()
  await page.getByLabel('Efectivo recibido', { exact: true }).fill('20')
  await expect(checkout.locator('.digital-change-due > strong')).toHaveCSS('font-size', '52px')
  await checkout.screenshot({ path: 'test-results/studio-payments.png' })
  expect((await readApi<{ data: unknown[] }>(page, 'sales')).data).toHaveLength(0)
})
