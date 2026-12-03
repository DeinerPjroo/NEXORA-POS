import { test, expect } from '@playwright/test'
import { fixtureWorkspace, readApi } from './helpers'

test('Fidelización: regla explícita, versiones y reintento exacto sin otorgar puntos', async ({
  page,
}) => {
  test.setTimeout(90_000)
  await fixtureWorkspace(page, 'Reglas de fidelización')
  await page.goto('/admin/fidelizacion')
  await expect(
    page.getByText('Sin regla vigente. Puntos deshabilitados.', { exact: true }),
  ).toBeVisible()
  await page.getByRole('button', { name: 'Configurar puntos', exact: true }).click()
  const dialog = page.getByRole('dialog', { name: 'Configurar regla de puntos', exact: true })
  await expect(
    dialog.getByRole('checkbox', { name: 'Habilitar regla de puntos', exact: true }),
  ).not.toBeChecked()
  await expect(dialog.getByLabel('Importe neto por bloque (COP)', { exact: true })).toHaveValue('')
  await dialog.getByRole('checkbox', { name: 'Habilitar regla de puntos', exact: true }).check()
  await dialog.getByLabel('Importe neto por bloque (COP)', { exact: true }).fill('10000')
  await dialog.getByLabel('Puntos por bloque completo', { exact: true }).fill('2')
  await dialog
    .getByLabel('Motivo de la regla de puntos', { exact: true })
    .fill('Condiciones acordadas por restaurante')
  const bodies: string[] = []
  let lose = true
  await page.route('**/api/v1/loyalty-policies', async (route) => {
    if (route.request().method() !== 'POST') return route.continue()
    bodies.push(route.request().postData()!)
    if (lose) {
      lose = false
      await route.fetch()
      await route.abort('failed')
    } else await route.continue()
  })
  await dialog.getByRole('button', { name: 'Guardar regla de puntos', exact: true }).click()
  await expect(dialog.getByLabel('Puntos por bloque completo', { exact: true })).toBeDisabled()
  await dialog.getByRole('button', { name: 'Reintentar regla', exact: true }).click()
  await expect(dialog).not.toBeVisible()
  expect(bodies).toHaveLength(2)
  expect(bodies[0]).toBe(bodies[1])
  const table = page.getByRole('table', { name: 'Historial de reglas de puntos', exact: true })
  await expect(table.getByRole('row')).toHaveCount(2)
  await page.getByRole('button', { name: 'Configurar puntos', exact: true }).click()
  await expect(dialog.getByLabel('Importe neto por bloque (COP)', { exact: true })).toHaveValue(
    '10000',
  )
  await dialog.getByRole('checkbox', { name: 'Habilitar regla de puntos', exact: true }).uncheck()
  await dialog
    .getByLabel('Motivo de la regla de puntos', { exact: true })
    .fill('Suspender acumulación futura')
  await dialog.getByRole('button', { name: 'Guardar regla de puntos', exact: true }).click()
  await expect(dialog).not.toBeVisible()
  await expect(table.getByRole('row')).toHaveCount(3)
  const context = await readApi<{ branches: { id: number }[] }>(page, 'loyalty-policies/context')
  const rules = await readApi<{ latest: { is_enabled: boolean }; meta: { total: number } }>(
    page,
    `loyalty-policies?branch_id=${context.branches[0].id}`,
  )
  expect(rules.latest.is_enabled).toBe(false)
  expect(rules.meta.total).toBe(2)
})
