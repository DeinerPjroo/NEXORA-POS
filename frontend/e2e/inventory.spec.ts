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
  await history.getByRole('button', { name: 'Cerrar', exact: true }).click()
  await row.getByRole('button', { name: 'Contar Harina panadera', exact: true }).click()
  const count = page.getByRole('dialog', { name: 'Conteo físico: Harina panadera', exact: true })
  await count.getByLabel('Cantidad física contada').fill('0.9')
  await count.getByLabel('Motivo del conteo').fill('Conteo fisico verificado')
  await count.getByRole('checkbox').check()
  const counts: string[] = []
  await page.route('**/api/v1/inventory/items/*/counts', async (route) => {
    if (route.request().method() !== 'POST') return route.continue()
    counts.push(route.request().postData()!)
    const response = await route.fetch()
    if (counts.length === 1) await route.abort('failed')
    else await route.fulfill({ response })
  })
  await count.getByRole('button', { name: 'Confirmar conteo', exact: true }).click()
  await expect(count.getByRole('button', { name: 'Reintentar mismo conteo' })).toBeVisible()
  await expect(count.getByRole('button', { name: 'Volver', exact: true })).toBeDisabled()
  await expect(count.getByLabel('Cantidad física contada')).toBeDisabled()
  await count.getByRole('button', { name: 'Reintentar mismo conteo' }).click()
  await expect(count).toHaveCount(0)
  expect(counts).toHaveLength(2)
  expect(counts[0]).toBe(counts[1])
  await expect(row).toContainText('0.9000')
  await row.getByRole('button', { name: 'Contar Harina panadera', exact: true }).click()
  await count.getByLabel('Cantidad física contada').fill('0.9')
  await count.getByLabel('Motivo del conteo').fill('Segundo conteo sin diferencias')
  await count.getByRole('checkbox').check()
  await count.getByRole('button', { name: 'Confirmar conteo', exact: true }).click()
  await expect(count).toHaveCount(0)
  await row.getByRole('button', { name: 'Kardex de Harina panadera', exact: true }).click()
  await expect(history).toContainText('Diferencia: -0.3500')
  await expect(history).toContainText('Diferencia: 0.0000')
  await history.getByRole('button', { name: 'Cerrar', exact: true }).click()
  await row.getByRole('button', { name: 'Lotes de Harina panadera', exact: true }).click()
  const lots = page.getByRole('dialog', {
    name: 'Recepciones por lote: Harina panadera',
    exact: true,
  })
  await expect(lots).toContainText('Sin recepciones con lote')
  await lots.getByRole('button', { name: 'Registrar entrada con lote', exact: true }).click()
  await lots.getByLabel('Código del lote').fill('LOTE-E2E')
  await lots.getByLabel('Cantidad recibida del lote').fill('1.2')
  await lots.getByLabel('Fecha de vencimiento', { exact: true }).fill('2099-01-01')
  await lots.getByLabel('Motivo de la recepción').fill('Recepcion fisica del lote comprobada')
  await lots.getByRole('checkbox').check()
  const receipts: string[] = []
  await page.route('**/api/v1/inventory/items/*/lot-receipts', async (route) => {
    if (route.request().method() !== 'POST') return route.continue()
    receipts.push(route.request().postData()!)
    const response = await route.fetch()
    if (receipts.length === 1) await route.abort('failed')
    else await route.fulfill({ response })
  })
  await lots.getByRole('button', { name: 'Confirmar entrada con lote', exact: true }).click()
  await expect(lots.getByRole('button', { name: 'Reintentar misma recepción' })).toBeVisible()
  await expect(
    lots.getByRole('button', { name: 'Volver a recepciones', exact: true }),
  ).toBeDisabled()
  await lots.getByRole('button', { name: 'Reintentar misma recepción' }).click()
  await expect(lots).toContainText('LOTE-E2E')
  await expect(lots).toContainText('1.2000')
  await expect(lots).toContainText('Vence después de 7 días')
  expect(receipts).toHaveLength(2)
  expect(receipts[0]).toBe(receipts[1])
  await expect(lots).toContainText('Sin verificar')
  await lots.getByRole('button', { name: 'Asignar LOTE-E2E', exact: true }).click()
  const assignment = page.getByRole('dialog', {
    name: 'Asignar existencias: LOTE-E2E',
    exact: true,
  })
  await assignment.getByLabel('Cantidad física asignada al lote').fill('0.8')
  await assignment
    .getByLabel('Motivo de la operación por lote')
    .fill('Saldo por lote verificado fisicamente')
  await assignment.getByRole('checkbox').check()
  const allocations: string[] = []
  await page.route('**/api/v1/inventory/lot-receipts/*/allocations', async (route) => {
    allocations.push(route.request().postData()!)
    const response = await route.fetch()
    if (allocations.length === 1) await route.abort('failed')
    else await route.fulfill({ response })
  })
  await assignment.getByRole('button', { name: 'Confirmar asignación', exact: true }).click()
  await expect(assignment.getByRole('button', { name: 'Reintentar misma operación' })).toBeVisible()
  await expect(
    assignment.getByRole('button', { name: 'Volver al lote', exact: true }),
  ).toBeDisabled()
  await assignment.getByRole('button', { name: 'Reintentar misma operación' }).click()
  await expect(assignment).toHaveCount(0)
  expect(allocations).toHaveLength(2)
  expect(allocations[0]).toBe(allocations[1])
  await expect(lots).toContainText('0.8000')
  await lots.getByRole('button', { name: 'Retirar LOTE-E2E', exact: true }).click()
  const withdrawal = page.getByRole('dialog', { name: 'Salida de lote: LOTE-E2E', exact: true })
  await withdrawal.getByLabel('Cantidad que retiras del lote').fill('0.2')
  await withdrawal
    .getByLabel('Motivo de la operación por lote')
    .fill('Salida fisica de lote para uso')
  await withdrawal.getByRole('checkbox').check()
  await withdrawal.getByRole('button', { name: 'Confirmar salida de lote', exact: true }).click()
  await expect(withdrawal).toHaveCount(0)
  await expect(lots).toContainText('0.6000')
  await lots.getByRole('button', { name: 'Historial de LOTE-E2E', exact: true }).click()
  const lotHistory = page.getByRole('dialog', { name: 'Historial de lote: LOTE-E2E', exact: true })
  await expect(lotHistory).toContainText('Asignación verificada')
  await expect(lotHistory).toContainText('Salida para uso')
  await lotHistory.getByRole('button', { name: 'Cerrar', exact: true }).click()
  await lots.getByRole('button', { name: 'Trasladar lote LOTE-E2E', exact: true }).click()
  const lotTransfer = page.getByRole('dialog', { name: 'Traslado de lote: LOTE-E2E', exact: true })
  await expect(lotTransfer).toContainText('2099-01-01')
  await lotTransfer.getByLabel('Sucursal de destino').selectOption(String(destination.id))
  await lotTransfer.getByLabel('Cantidad a trasladar').fill('0.3')
  await lotTransfer.getByLabel('Motivo del traslado').fill('Traslado fisico de lote confirmado')
  await lotTransfer.getByRole('checkbox').check()
  const lotTransfers: string[] = []
  await page.route('**/api/v1/inventory/lot-receipts/*/transfers', async (route) => {
    lotTransfers.push(route.request().postData()!)
    const response = await route.fetch()
    if (lotTransfers.length === 1) await route.abort('failed')
    else await route.fulfill({ response })
  })
  await lotTransfer.getByRole('button', { name: 'Confirmar traslado', exact: true }).click()
  await expect(lotTransfer.getByRole('button', { name: 'Reintentar mismo traslado' })).toBeVisible()
  await expect(lotTransfer.getByRole('button', { name: 'Volver', exact: true })).toBeDisabled()
  await lotTransfer.getByRole('button', { name: 'Reintentar mismo traslado' }).click()
  await expect(lotTransfer).toHaveCount(0)
  expect(lotTransfers).toHaveLength(2)
  expect(lotTransfers[0]).toBe(lotTransfers[1])
  await expect(lots).toContainText('0.3000')
  const destinationStock = await readApi<{ data: { id: number; quantity: string }[] }>(
    page,
    `inventory?branch_id=${destination.id}`,
  )
  expect(destinationStock.data[0].quantity).toBe('1.0500')
  const destinationLots = await readApi<{
    data: {
      lot_code: string
      expires_on: string
      timezone: string
      assigned_quantity: string
      source_lot_receipt_id: number
      inventory_transfer_id: number
    }[]
  }>(
    page,
    `inventory/items/${destinationStock.data[0].id}/lot-receipts?branch_id=${destination.id}`,
  )
  expect(destinationLots.data[0]).toMatchObject({
    lot_code: 'LOTE-E2E',
    expires_on: '2099-01-01',
    timezone: 'America/Bogota',
    assigned_quantity: '0.3000',
  })
  expect(destinationLots.data[0].source_lot_receipt_id).toBeGreaterThan(0)
  expect(destinationLots.data[0].inventory_transfer_id).toBeGreaterThan(0)
  await lots.getByRole('button', { name: 'Contar lote LOTE-E2E', exact: true }).click()
  const lotCount = page.getByRole('dialog', { name: 'Conteo de lote: LOTE-E2E', exact: true })
  await lotCount.getByLabel('Cantidad física contada del lote').fill('0.25')
  await lotCount
    .getByLabel('Motivo de la operación por lote')
    .fill('Conteo fisico del lote verificado')
  await lotCount.getByRole('checkbox').check()
  const lotCounts: string[] = []
  await page.route('**/api/v1/inventory/lot-receipts/*/counts', async (route) => {
    lotCounts.push(route.request().postData()!)
    const response = await route.fetch()
    if (lotCounts.length === 1) await route.abort('failed')
    else await route.fulfill({ response })
  })
  await lotCount.getByRole('button', { name: 'Confirmar conteo de lote', exact: true }).click()
  await expect(lotCount.getByRole('button', { name: 'Reintentar misma operación' })).toBeVisible()
  await expect(lotCount.getByRole('button', { name: 'Volver al lote', exact: true })).toBeDisabled()
  await lotCount.getByRole('button', { name: 'Reintentar misma operación' }).click()
  await expect(lotCount).toHaveCount(0)
  expect(lotCounts).toHaveLength(2)
  expect(lotCounts[0]).toBe(lotCounts[1])
  await expect(lots).toContainText('0.2500')
  await lots.getByRole('button', { name: 'Contar lote LOTE-E2E', exact: true }).click()
  await lotCount.getByLabel('Cantidad física contada del lote').fill('0.25')
  await lotCount
    .getByLabel('Motivo de la operación por lote')
    .fill('Conteo del lote sin diferencias')
  await lotCount.getByRole('checkbox').check()
  await lotCount.getByRole('button', { name: 'Confirmar conteo de lote', exact: true }).click()
  await expect(lotCount).toHaveCount(0)
  await lots.getByRole('button', { name: 'Historial de LOTE-E2E', exact: true }).click()
  await expect(lotHistory).toContainText('Conteo físico de lote')
  await lotHistory.getByRole('button', { name: 'Cerrar', exact: true }).click()
  await lots.getByRole('button', { name: 'Cerrar', exact: true }).click()
  await expect(row).toContainText('1.5500')
  await row.getByRole('button', { name: 'Kardex de Harina panadera', exact: true }).click()
  await expect(history).toContainText('Lote LOTE-E2E')
  await expect(history).toContainText('Salida de lote #')
  await expect(history).toContainText('Conteo de lote #')
  await expect(history).toContainText('Global calculado')
  expect((await readApi<{ data: unknown[] }>(page, 'sales')).data).toEqual([])
  expect(errors).toEqual([])
})
