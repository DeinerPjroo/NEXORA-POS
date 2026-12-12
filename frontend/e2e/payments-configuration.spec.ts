import { test, expect } from '@playwright/test'
import { fixtureWorkspace, readApi } from './helpers'

test('payment templates, safe uncertain edits and configuration history', async ({ page }) => {
  await fixtureWorkspace(page, 'Payments Config')
  await page.goto('/ventas/metodos')
  await page.getByRole('button', { name: 'Transferencia', exact: true }).click()
  let dialog = page.getByRole('dialog')
  await expect(dialog.getByLabel('Nombre del m\u00e9todo', { exact: true })).toHaveValue(
    'Transferencia',
  )
  await dialog.getByRole('button', { name: 'Guardar m\u00e9todo', exact: true }).click()
  await expect(dialog).toHaveCount(0)
  await page.getByRole('button', { name: 'Dat\u00e1fono', exact: true }).click()
  await page
    .getByRole('dialog')
    .getByRole('button', { name: 'Guardar m\u00e9todo', exact: true })
    .click()
  await expect(page.getByRole('dialog')).toHaveCount(0)
  await page.getByRole('button', { name: 'Editar m\u00e9todo Transferencia', exact: true }).click()
  dialog = page.getByRole('dialog')
  await dialog.getByLabel('Nombre del m\u00e9todo', { exact: true }).fill('Bancolombia demo')
  let lost = false
  await page.route('**/api/v1/payment-methods/*', async (route) => {
    if (route.request().method() === 'PUT' && !lost) {
      lost = true
      await route.fetch()
      await route.abort('failed')
    } else await route.continue()
  })
  await dialog.getByRole('button', { name: 'Guardar m\u00e9todo', exact: true }).click()
  await expect(
    dialog.getByRole('button', { name: 'Reintentar env\u00edo', exact: true }),
  ).toBeVisible()
  await expect(dialog.getByLabel('Nombre del m\u00e9todo', { exact: true })).toBeDisabled()
  await dialog.getByRole('button', { name: 'Reintentar env\u00edo', exact: true }).click()
  await expect(dialog).toHaveCount(0)
  const methods = await readApi<{ data: { name: string; revision: number; kind: string }[] }>(
    page,
    'payment-methods',
  )
  expect(methods.data.find((item) => item.name === 'Bancolombia demo')).toMatchObject({
    revision: 2,
    kind: 'non_cash',
  })
  await page.getByRole('button', { name: 'Historial de Bancolombia demo', exact: true }).click()
  await expect(
    page.getByRole('dialog').getByRole('cell', { name: 'Bancolombia demo', exact: false }),
  ).toBeVisible()
  await expect(page.getByRole('dialog').getByText('1\u20132 de 2', { exact: true })).toBeVisible()
  await page.screenshot({ path: 'test-results/payments-config-history.png', fullPage: true })
})
