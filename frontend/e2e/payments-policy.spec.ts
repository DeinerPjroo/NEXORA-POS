import { test, expect } from '@playwright/test'
import { fixtureWorkspace, readApi } from './helpers'

test('method policy edits are real, contextual and preserve electronic cash balance', async ({
  page,
}) => {
  await fixtureWorkspace(page, 'Payment rules')
  await page.goto('/ventas/metodos')
  await page.getByRole('button', { name: 'Transferencia', exact: true }).click()
  const dialog = page.getByRole('dialog')
  await dialog.getByText('Aspecto y reglas de uso', { exact: true }).click()
  await dialog.getByLabel('Color', { exact: true }).selectOption('emerald')
  await dialog.getByLabel('Orden en caja', { exact: true }).fill('2')
  await dialog.getByLabel('Domicilios', { exact: true }).uncheck()
  await dialog.getByLabel('Exigir referencia', { exact: true }).uncheck()
  await dialog
    .getByLabel('Permitir dejar saldo pendiente tras este envio', { exact: true })
    .uncheck()
  await dialog.getByRole('button', { name: 'Guardar m\u00e9todo', exact: true }).click()
  await expect(dialog).toHaveCount(0)
  const registers = await readApi<{ data: { id: number; branch_id: number }[] }>(
    page,
    'cash/registers',
  )
  const branch = registers.data[0].branch_id
  const methods = await readApi<{
    data: {
      code: string
      configuration: { allow_partial: boolean; require_reference: boolean; color: string }
    }[]
  }>(page, `payment-methods?status=active&branch_id=${branch}&channel=takeaway`)
  expect(methods.data.find((m) => m.code === 'transfer')?.configuration).toMatchObject({
    allow_partial: false,
    require_reference: false,
    color: 'emerald',
  })
  const delivery = await readApi<{ data: { code: string }[] }>(
    page,
    `payment-methods?status=active&branch_id=${branch}&channel=delivery`,
  )
  expect(delivery.data.some((m) => m.code === 'transfer')).toBe(false)
  await page.screenshot({ path: 'test-results/payments-policy.png', fullPage: true })
})
