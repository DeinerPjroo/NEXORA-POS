import { test, expect } from '@playwright/test'
import { fixtureWorkspace, readApi, writeApi } from './helpers'
test('Inventario: insumo, entrada con respuesta perdida, salida y kardex real', async ({
  page,
}) => {
  test.setTimeout(150_000)
  const errors: string[] = []
  page.on('pageerror', (e) => errors.push(e.message))
  await fixtureWorkspace(page, 'Inventario real')
  const destination = await writeApi<{ id: number }>(page, 'POST', 'branches', {
    name: 'Sucursal destino',
    code: 'DEST',
    is_active: true,
  })
  await page.goto('/inventario')
  await page.getByRole('button', { name: 'Nuevo insumo', exact: true }).click()
  const create = page.getByRole('dialog', { name: 'Nuevo insumo', exact: true })
  await create.getByLabel('Nombre del insumo').fill('Harina panadera')
  await create.getByLabel('Código del insumo').fill('HARINA')
  await create.getByLabel('Unidad del insumo').selectOption('kg')
  await create.getByRole('button', { name: 'Confirmar registro' }).click()
  await expect(create).toHaveCount(0)
  const row = page.getByRole('row').filter({ hasText: 'Harina panadera' })
  await expect(row).toContainText('0.0000')
  await row.getByRole('button', { name: 'Movimiento de Harina panadera', exact: true }).click()
  const modal = page.getByRole('dialog', { name: 'Movimiento: Harina panadera', exact: true })
  await modal.getByLabel('Cantidad del movimiento').fill('2.5')
  await modal.getByLabel('Motivo del movimiento').fill('Ingreso fisico comprobado')
  const payloads: string[] = []
  await page.route('**/api/v1/inventory/items/*/movements', async (route) => {
    if (route.request().method() !== 'POST') return route.continue()
    payloads.push(route.request().postData()!)
    const response = await route.fetch()
    if (payloads.length === 1) await route.abort('failed')
    else await route.fulfill({ response })
  })
  await modal.getByRole('button', { name: 'Confirmar registro' }).click()
  await expect(modal.getByRole('button', { name: 'Reintentar mismo registro' })).toBeVisible()
  await expect(modal.getByRole('button', { name: 'Volver', exact: true })).toBeDisabled()
  await modal.getByRole('button', { name: 'Reintentar mismo registro' }).click()
  await expect(modal).toHaveCount(0)
  expect(payloads).toHaveLength(2)
  expect(payloads[0]).toBe(payloads[1])
  await expect(row).toContainText('2.5000')
  await row.getByRole('button', { name: 'Movimiento de Harina panadera', exact: true }).click()
  await modal.getByLabel('Tipo de movimiento').selectOption('out')
  await modal.getByLabel('Cantidad del movimiento').fill('0.5')
  await modal.getByLabel('Motivo del movimiento').fill('Salida manual comprobada')
  await modal.getByRole('button', { name: 'Confirmar registro' }).click()
  await expect(modal).toHaveCount(0)
  await expect(row).toContainText('2.0000')
  await row.getByRole('button', { name: 'Kardex de Harina panadera', exact: true }).click()
  const history = page.getByRole('dialog', { name: 'Kardex: Harina panadera', exact: true })
  await expect(history).toContainText('Ingreso fisico comprobado')
  await expect(history).toContainText('Salida manual comprobada')
  await history.getByRole('button', { name: 'Cerrar', exact: true }).click()
  await row.getByRole('button', { name: 'Trasladar Harina panadera', exact: true }).click()
  const transfer = page.getByRole('dialog', { name: 'Traslado: Harina panadera', exact: true })
  await transfer.getByLabel('Sucursal de destino').selectOption(String(destination.id))
  await expect(transfer).toContainText('Existencias consultadas en destino: 0.0000')
  await transfer.getByLabel('Cantidad a trasladar').fill('0.75')
  await transfer.getByLabel('Motivo del traslado').fill('Traslado fisico completado')
  await transfer.getByRole('checkbox').check()
  const transfers: string[] = []
  await page.route('**/api/v1/inventory/items/*/transfers', async (route) => {
    transfers.push(route.request().postData()!)
    const response = await route.fetch()
    if (transfers.length === 1) await route.abort('failed')
    else await route.fulfill({ response })
  })
  await transfer.getByRole('button', { name: 'Confirmar traslado', exact: true }).click()
  await expect(transfer.getByRole('button', { name: 'Reintentar mismo traslado' })).toBeVisible()
  await expect(transfer.getByRole('button', { name: 'Volver', exact: true })).toBeDisabled()
  await expect(transfer.getByLabel('Sucursal de destino')).toBeDisabled()
  await transfer.getByRole('button', { name: 'Reintentar mismo traslado' }).click()
  await expect(transfer).toHaveCount(0)
  expect(transfers).toHaveLength(2)
  expect(transfers[0]).toBe(transfers[1])
  await expect(row).toContainText('1.2500')
  const stock = await readApi<{ data: { quantity: string }[] }>(
    page,
    `inventory?branch_id=${destination.id}`,
  )
  expect(stock.data[0].quantity).toBe('0.7500')
  await row.getByRole('button', { name: 'Kardex de Harina panadera', exact: true }).click()
  await expect(history).toContainText('Traslado #')
  expect((await readApi<{ data: unknown[] }>(page, 'sales')).data).toEqual([])
  expect(errors).toEqual([])
})
