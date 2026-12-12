import { test, expect } from '@playwright/test'
import { fixtureCloud } from './cloud-helpers'
import { fixtureWorkspace, readApi, writeApi } from './helpers'

test('restricted cash opening keeps the prior account and blocks manual movements', async ({
  page,
}) => {
  await fixtureWorkspace(page, 'Continuidad de caja')
  const category = await writeApi<{ id: number }>(page, 'POST', 'categories', {
    name: 'Menu',
    color: '#123456',
    is_active: true,
  })
  const product = await writeApi<{ data: { id: number } }>(page, 'POST', 'products', {
    name: 'Pizza previa',
    sku: 'CONT-1',
    category_id: category.id,
    sale_price: '10',
    currency: 'COP',
    is_active: true,
    is_available: true,
  })
  const registers = await readApi<{ data: { id: number; branch_id: number }[] }>(
    page,
    'cash/registers',
  )
  const order = await writeApi<{ data: { id: number } }>(page, 'POST', 'orders', {
    idempotency_key: crypto.randomUUID(),
    branch_id: registers.data[0].branch_id,
    channel: 'takeaway',
    currency: 'COP',
    items: [
      { product_id: product.data.id, product_revision: 1, quantity: 1, expected_unit_price: '10' },
    ],
  })
  const identity = await readApi<{ company: { id: number } }>(page, 'auth/me')
  await fixtureCloud(identity.company.id)
  await page.goto('/caja')
  await expect(page.getByRole('button', { name: 'Abrir caja', exact: true })).toBeDisabled()
  await page.getByRole('button', { name: 'Atender cuenta previa', exact: true }).click()
  const dialog = page.getByRole('dialog')
  await dialog.getByLabel('N\u00famero del pedido', { exact: true }).fill(String(order.data.id))
  await dialog.getByRole('button', { name: 'Consultar cuenta', exact: true }).click()
  await expect(dialog.getByText(`Pedido #${order.data.id}`, { exact: false })).toBeVisible()
  await dialog.getByLabel('Motivo', { exact: true }).fill('Terminar cuenta anterior')
  await dialog.getByLabel('Confirmo el uso exclusivo para esta cuenta.', { exact: true }).check()
  await dialog.getByLabel('Base inicial de caja', { exact: true }).fill('0')
  await page.screenshot({ path: 'test-results/cloud-cash-completion-form.png', fullPage: true })
  await dialog.getByRole('button', { name: 'Confirmar apertura', exact: true }).click()
  await expect(
    page.getByText(`Caja exclusiva del pedido #${order.data.id}`, { exact: false }),
  ).toBeVisible()
  await expect(page.getByRole('button', { name: 'Registrar ingreso', exact: true })).toHaveCount(0)
  await expect(page.getByRole('button', { name: 'Registrar egreso', exact: true })).toHaveCount(0)
  await expect(page.getByRole('button', { name: 'Cerrar caja', exact: true })).toBeVisible()
})
