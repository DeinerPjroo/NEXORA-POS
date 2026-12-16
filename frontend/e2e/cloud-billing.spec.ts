import { test, expect } from '@playwright/test'
import { fixtureCloud } from './cloud-helpers'
import { fixtureWorkspace, readApi } from './helpers'

test('Cloud internal invoice supports partial payment, credit and justified reversal', async ({
  page,
}) => {
  test.setTimeout(150_000)
  const errors: string[] = []
  page.on('pageerror', (e) => errors.push(e.message))
  await fixtureWorkspace(page, 'Facturacion comercial')
  const { company } = await readApi<{ company: { id: number } }>(page, 'auth/me')
  const user = await fixtureCloud(company.id)
  await page.goto('/cloud')
  await page.getByLabel('Correo de plataforma', { exact: true }).fill(user.email)
  await page.getByLabel('Contrasena de plataforma', { exact: true }).fill(user.password)
  await page.getByRole('button', { name: 'Entrar a Nexora Cloud', exact: true }).click()
  await expect(
    page.getByRole('heading', { name: 'Bienvenido a Nexora Cloud', exact: true }),
  ).toBeVisible()
  await page.goto(`/cloud/empresas/${company.id}`)
  await page.getByRole('button', { name: 'Facturacion SaaS', exact: true }).click()
  await page.getByRole('button', { name: 'Emitir documento interno', exact: true }).click()
  const dialog = page.getByRole('dialog')
  const period = dialog.getByLabel('Periodo contractual a documentar')
  await expect(period.locator('option')).toHaveCount(2)
  await period.selectOption({ index: 1 })
  await dialog.getByRole('checkbox').check()
  await dialog.getByRole('button', { name: 'Confirmar documento interno', exact: true }).click()
  await expect(dialog).toBeHidden()
  await page.getByRole('button', { name: /Ver documento NC-/ }).click()
  const detail = page.getByRole('article', { name: 'Detalle de documento SaaS' })
  await expect(detail).toBeVisible()
  async function movement(button: string | RegExp, amount: string) {
    await detail.getByRole('button', { name: button, exact: typeof button === 'string' }).click()
    await dialog.getByLabel('Importe comercial SaaS').fill(amount)
    if (await dialog.getByLabel('Referencia del pago comercial').count())
      await dialog.getByLabel('Referencia del pago comercial').fill('PRUEBA INTERNA')
    await dialog
      .getByLabel('Motivo de la operacion comercial')
      .fill('Operacion de prueba autorizada')
    await dialog.getByRole('checkbox').check()
    await dialog
      .getByRole('button', { name: 'Confirmar movimiento comercial', exact: true })
      .click()
    await expect(dialog).toBeHidden()
  }
  await movement('Registrar pago comercial', '4.00')
  await expect(detail.getByRole('table')).toContainText('Pago manual')
  await movement('Registrar ajuste comercial', '1.00')
  await expect(detail.getByRole('table')).toContainText('Ajuste autorizado')
  const payment = detail.getByRole('row').filter({ hasText: 'Pago manual' })
  const reverse = await payment.getByRole('button').innerText()
  await movement(reverse, '1.00')
  await expect(detail.getByRole('table')).toContainText('Reversion de pago')
  await expect(detail.locator('strong')).toHaveText(/6,00/)
  const download = page.waitForEvent('download')
  await page.getByRole('button', { name: 'Exportar Excel SaaS', exact: true }).click()
  expect((await download).suggestedFilename()).toMatch(/\.xlsx$/)
  await page.getByRole('button', { name: 'Vista PDF SaaS', exact: true }).click()
  await expect(page.getByRole('dialog')).toBeVisible()
  expect((await page.pdf()).subarray(0, 4).toString()).toBe('%PDF')
  await page.screenshot({ path: 'test-results/cloud-billing.png', fullPage: true })
  expect(errors).toEqual([])
})
