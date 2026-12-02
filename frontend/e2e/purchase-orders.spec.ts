import { test, expect } from '@playwright/test'
import { fixtureWorkspace, readApi, writeApi } from './helpers'

test('Compra: revision de base del servidor y reintento exacto sin recibir inventario', async ({
  page,
}) => {
  test.setTimeout(120_000)
  await fixtureWorkspace(page, 'Compras de prueba')
  const { data: supplier } = await writeApi<{ data: { id: number } }>(page, 'POST', 'suppliers', {
    idempotency_key: crypto.randomUUID(),
    revision: 0,
    code: 'PROV',
    name: 'Distribuidora de prueba',
    tax_id: null,
    contact_name: null,
    email: null,
    phone: null,
    address: null,
    notes: null,
    is_active: true,
    reason: 'Proveedor autorizado de prueba',
  })
  const { data: item } = await writeApi<{ data: { id: number } }>(page, 'POST', 'inventory/items', {
    idempotency_key: crypto.randomUUID(),
    name: 'Harina',
    code: 'HARINA',
    unit: 'kg',
  })
  await page.goto('/admin/compras')
  await page.getByRole('button', { name: 'Nueva orden de compra', exact: true }).click()
  const dialog = page.getByRole('dialog', { name: 'Nueva orden de compra', exact: true })
  await dialog.getByLabel('Proveedor', { exact: true }).selectOption(String(supplier.id))
  await dialog.getByLabel('Agregar insumo', { exact: true }).selectOption(String(item.id))
  await dialog.getByLabel('Cantidad de Harina', { exact: true }).fill('2.5')
  await dialog.getByLabel('Costo unitario de Harina', { exact: true }).fill('1000.1234')
  await dialog.getByLabel('Motivo del registro', { exact: true }).fill('Orden de compra autorizada')
  await dialog.getByRole('button', { name: 'Revisar orden', exact: true }).click()
  await expect(dialog.getByRole('cell', { name: '1000.1234 COP', exact: true })).toBeVisible()
  let lose = true
  const sent: string[] = []
  await page.route('**/api/v1/purchase-orders', async (route) => {
    if (route.request().method() !== 'POST') return route.continue()
    sent.push(route.request().postData()!)
    if (lose) {
      lose = false
      await route.fetch()
      await route.abort('failed')
    } else await route.continue()
  })
  await dialog.getByRole('button', { name: 'Registrar orden de compra', exact: true }).click()
  await expect(
    dialog.getByRole('button', { name: 'Reintentar exactamente', exact: true }),
  ).toBeVisible()
  await expect(dialog.getByRole('button', { name: 'Cerrar', exact: true })).toBeDisabled()
  await dialog.getByRole('button', { name: 'Reintentar exactamente', exact: true }).click()
  await expect(dialog).toHaveCount(0)
  expect(sent).toHaveLength(2)
  expect(sent[0]).toBe(sent[1])
  expect(JSON.parse(sent[0]).expected_base_total).toBe('2500.3100')
  const { branches } = await readApi<{ branches: { id: number }[] }>(
    page,
    'purchase-orders/context',
  )
  const { data: orders } = await readApi<{ data: { id: number; base_total: string }[] }>(
    page,
    `purchase-orders?branch_id=${branches[0].id}`,
  )
  expect(orders).toHaveLength(1)
  expect(orders[0].base_total).toBe('2500.3100')
  const { data: balance } = await readApi<{ data: { quantity: string } }>(
    page,
    `inventory/items/${item.id}/balance?branch_id=${branches[0].id}`,
  )
  expect(balance.quantity).toBe('0.0000')
  await page.getByRole('button', { name: 'Consultar orden', exact: true }).click()
  const detail = page.getByRole('dialog', { name: `Orden de compra #${orders[0].id}`, exact: true })
  await detail.getByRole('button', { name: 'Anular orden', exact: true }).click()
  await detail
    .getByLabel('Motivo de anulación', { exact: true })
    .fill('Cotización descartada por administración')
  let loseCancel = true
  const cancelled: string[] = []
  await page.route(`**/api/v1/purchase-orders/${orders[0].id}/cancel`, async (route) => {
    cancelled.push(route.request().postData()!)
    if (loseCancel) {
      loseCancel = false
      await route.fetch()
      await route.abort('failed')
    } else await route.continue()
  })
  await detail.getByRole('button', { name: 'Confirmar anulación', exact: true }).click()
  await expect(
    detail.getByRole('button', { name: 'Reintentar exactamente', exact: true }),
  ).toBeVisible()
  await expect(detail.getByRole('button', { name: 'Cerrar', exact: true })).toBeDisabled()
  await detail.getByRole('button', { name: 'Reintentar exactamente', exact: true }).click()
  await expect(detail.getByText('Estado: Anulada', { exact: true })).toBeVisible()
  expect(cancelled).toHaveLength(2)
  expect(cancelled[0]).toBe(cancelled[1])
  const { data: cancelledOrder } = await readApi<{
    data: { status: string; state_revision: number; base_total: string; events: unknown[] }
  }>(page, `purchase-orders/${orders[0].id}`)
  expect(cancelledOrder.status).toBe('cancelled')
  expect(cancelledOrder.state_revision).toBe(2)
  expect(cancelledOrder.base_total).toBe('2500.3100')
  expect(cancelledOrder.events).toHaveLength(1)
})
