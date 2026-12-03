import { test, expect } from '@playwright/test'
import { fixtureWorkspace, readApi } from './helpers'

test('Comisiones: regla prospectiva, historial y reintento exacto sin liquidar pagos', async ({
  page,
}) => {
  test.setTimeout(120_000)
  await fixtureWorkspace(page, 'Reglas de comisiones')
  const context = await readApi<{ branches: { id: number }[] }>(page, 'commission-policies/context')
  await page.goto('/admin/comisiones')
  await expect(
    page.getByText('Sin reglas registradas en esta sucursal.', { exact: true }),
  ).toBeVisible()
  await page.getByRole('button', { name: 'Configurar regla', exact: true }).click()
  const editor = page.getByRole('dialog', { name: 'Configurar regla de comisión', exact: true })
  await editor.getByRole('checkbox', { name: 'Habilitar regla de comisión', exact: true }).check()
  await editor.getByLabel('Porcentaje de comisión', { exact: true }).fill('4.50')
  await editor
    .getByLabel('Atribución de la comisión', { exact: true })
    .selectOption('initial_waiter')
  await editor
    .getByLabel('Motivo del cambio de comisión', { exact: true })
    .fill('Porcentaje acordado con restaurante')
  const sent: string[] = []
  let lose = true
  await page.route('**/api/v1/commission-policies', async (route) => {
    if (route.request().method() !== 'POST') return route.continue()
    sent.push(route.request().postData()!)
    if (lose) {
      lose = false
      await route.fetch()
      await route.abort('failed')
    } else await route.continue()
  })
  await editor.getByRole('button', { name: 'Guardar regla de comisión', exact: true }).click()
  await expect(
    editor.getByRole('button', { name: 'Reintentar exactamente', exact: true }),
  ).toBeVisible()
  await expect(editor.getByRole('button', { name: 'Cerrar', exact: true })).toBeDisabled()
  await expect(editor.getByLabel('Porcentaje de comisión', { exact: true })).toBeDisabled()
  await editor.getByRole('button', { name: 'Reintentar exactamente', exact: true }).click()
  await expect(editor).toHaveCount(0)
  const history = page.getByRole('table', {
    name: 'Historial de reglas de comisiones',
    exact: true,
  })
  await expect(history.getByRole('cell', { name: '4.5000%', exact: true })).toBeVisible()
  expect(sent).toHaveLength(2)
  expect(sent[0]).toBe(sent[1])
  const path = `commission-policies?branch_id=${context.branches[0].id}`
  const first = await readApi<{
    data: unknown[]
    latest: {
      revision: number
      percentage: string
      attribution: string
      effective_at: string
      created_at: string
    }
  }>(page, path)
  expect(first.data).toHaveLength(1)
  expect(first.latest).toMatchObject({
    revision: 1,
    percentage: '4.5000',
    attribution: 'initial_waiter',
  })
  expect(Date.parse(first.latest.effective_at)).toBeGreaterThan(Date.parse(first.latest.created_at))
  await page.getByRole('button', { name: 'Configurar regla', exact: true }).click()
  await editor.getByRole('checkbox', { name: 'Habilitar regla de comisión', exact: true }).uncheck()
  await editor
    .getByLabel('Motivo del cambio de comisión', { exact: true })
    .fill('Deshabilitar hacia adelante')
  await editor.getByRole('button', { name: 'Guardar regla de comisión', exact: true }).click()
  await expect(editor).toHaveCount(0)
  await expect(history.getByRole('cell', { name: 'Deshabilitada', exact: true })).toBeVisible()
  const second = await readApi<{
    data: { revision: number; percentage: string }[]
    latest: { revision: number; is_enabled: boolean }
  }>(page, path)
  expect(second.data).toHaveLength(2)
  expect(second.latest).toMatchObject({ revision: 2, is_enabled: false })
  expect(second.data[1]).toMatchObject({ revision: 1, percentage: '4.5000' })
})
