import { test, expect } from '@playwright/test'
import { fixtureWorkspace, readApi } from './helpers'

test('Cupones: condiciones protegidas, reintento exacto y archivo', async ({ page }) => {
  test.setTimeout(90_000)
  await fixtureWorkspace(page, 'Cupones Admin')
  await page.goto('/admin/cupones')
  await page.getByRole('button', { name: 'Nuevo cupón', exact: true }).click()
  const modal = page.getByRole('dialog', { name: 'Nuevo cupón', exact: true })
  await modal.getByLabel('Código', { exact: true }).fill('LOUIS5')
  await modal.getByLabel('Nombre', { exact: true }).fill('Campaña Louis')
  await modal.getByLabel('Descuento fijo (COP)', { exact: true }).fill('5000.00')
  await modal.getByLabel('Compra mínima (subtotal de productos)', { exact: true }).fill('30000.00')
  await modal.getByLabel('Máximo de usos en la sucursal', { exact: true }).fill('20')
  const today = new Intl.DateTimeFormat('en-CA', {
    timeZone: 'America/Bogota',
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
  }).format(new Date())
  await modal.getByLabel('Desde', { exact: true }).fill(today)
  await modal
    .getByLabel('Hasta (inclusive)', { exact: true })
    .fill(`${Number(today.slice(0, 4)) + 1}-12-31`)
  await modal.getByLabel('Recogida', { exact: true }).check()
  await modal.getByLabel('Motivo', { exact: true }).fill('Campaña autorizada')
  const sent: string[] = []
  let lose = true
  await page.route('**/api/v1/coupons', async (route) => {
    if (route.request().method() !== 'POST') return route.continue()
    sent.push(route.request().postData()!)
    if (lose) {
      lose = false
      await route.fetch()
      await route.abort('failed')
    } else await route.continue()
  })
  await modal.getByRole('button', { name: 'Guardar cupón', exact: true }).click()
  await expect(modal.getByLabel('Nombre', { exact: true })).toBeDisabled()
  await modal.getByRole('button', { name: 'Reintentar cupón', exact: true }).click()
  await expect(modal).not.toBeVisible()
  expect(sent).toHaveLength(2)
  expect(sent[0]).toBe(sent[1])
  await page.getByRole('button', { name: 'Editar LOUIS5', exact: true }).click()
  const edit = page.getByRole('dialog', { name: 'Editar cupón LOUIS5', exact: true })
  await expect(edit.getByLabel('Descuento fijo (COP)', { exact: true })).toHaveCount(0)
  await edit.getByLabel('Cupón activo', { exact: true }).uncheck()
  await edit.getByLabel('Motivo', { exact: true }).fill('Finalizar campaña')
  await edit.getByRole('button', { name: 'Guardar cupón', exact: true }).click()
  await expect(edit).not.toBeVisible()
  await page.getByLabel('Estado', { exact: true }).selectOption('all')
  await expect(page.getByRole('table', { name: 'Cupones' })).toContainText('Archivado')
  const ctx = await readApi<{ branches: { id: number }[] }>(page, 'coupons/context')
  const result = await readApi<{ data: { revision: number; discount_amount: string }[] }>(
    page,
    `coupons?branch_id=${ctx.branches[0].id}&status=all`,
  )
  expect(result.data).toHaveLength(1)
  expect(result.data[0]).toMatchObject({ revision: 2, discount_amount: '5000.0000' })
})
