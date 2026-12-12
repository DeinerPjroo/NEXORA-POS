import { test, expect } from '@playwright/test'
import { fixtureCloud, writeCloud } from './cloud-helpers'
import { fixtureWorkspace, readApi } from './helpers'
test('manual company subscription keeps a fixed plan version and replays a lost response after plan changes', async ({
  page,
}) => {
  test.setTimeout(120_000)
  const companyName = `Suscripcion ${crypto.randomUUID().slice(0, 8)}`
  await fixtureWorkspace(page, companyName)
  const company = (await readApi<{ company: { id: number } }>(page, 'auth/me')).company
  const user = await fixtureCloud()
  await page.goto('/cloud')
  await page.getByLabel('Correo de plataforma', { exact: true }).fill(user.email)
  await page.getByLabel('Contrasena de plataforma', { exact: true }).fill(user.password)
  await page.getByRole('button', { name: 'Entrar a Nexora Cloud', exact: true }).click()
  await expect(
    page.getByRole('heading', { name: 'Bienvenido a Nexora Cloud', exact: true }),
  ).toBeVisible()
  const name = `Plan sub ${crypto.randomUUID().slice(0, 8)}`
  const conditions = {
    operation_id: crypto.randomUUID(),
    revision: 0,
    confirmed: true,
    reason: 'Plan de prueba',
    name,
    description: 'Condiciones de prueba',
    currency: 'COP',
    monthly_price: '100.10',
    annual_price: '1000.00',
    trial_days: 7,
    branch_limit: 1,
    employee_limit: 10,
    terminal_limit: 2,
    modules: ['pos', 'cash'],
    features: [],
    support_level: null,
    display_order: 0,
  }
  const created = await writeCloud<{ data: { id: number } }>(page, 'POST', 'plans', conditions)
  await writeCloud(page, 'POST', `plans/${created.data.id}/state`, {
    operation_id: crypto.randomUUID(),
    revision: 1,
    state: 'active',
    visible: false,
    reason: 'Activar para prueba',
    confirmed: true,
  })
  await page.goto(`/cloud/empresas/${company.id}`)
  await page.getByRole('button', { name: 'Suscripcion de empresa', exact: true }).click()
  await expect(
    page.getByText('Sin suscripcion registrada. Los accesos existentes se conservan.', {
      exact: true,
    }),
  ).toBeVisible()
  await page.getByRole('button', { name: 'Asignar suscripcion', exact: true }).click()
  const dialog = page.getByRole('dialog', { name: 'Asignar suscripcion', exact: true })
  await dialog.getByLabel('Buscar plan activo', { exact: true }).fill(name)
  await dialog.getByRole('button', { name: 'Buscar planes activos', exact: true }).click()
  await dialog.getByRole('button', { name: `Elegir ${name}`, exact: true }).click()
  await dialog.getByLabel('Periodo de suscripcion', { exact: true }).selectOption('monthly')
  await dialog
    .getByLabel('Motivo de asignacion', { exact: true })
    .fill('Asignacion manual de prueba')
  await dialog
    .getByLabel('Observaciones administrativas', { exact: true })
    .fill('Sin cobro ni cambios automaticos')
  await dialog
    .getByRole('checkbox', { name: 'Confirmo el plan, periodo e importe indicados.', exact: true })
    .check()
  await page.screenshot({ path: 'test-results/cloud-subscription-assign.png', fullPage: true })
  const attempts: unknown[] = []
  await page.route(`**/api/v1/cloud/companies/${company.id}/subscription`, async (route) => {
    if (route.request().method() !== 'POST') return route.continue()
    attempts.push(route.request().postDataJSON())
    const response = await route.fetch()
    if (attempts.length === 1) {
      await response.dispose()
      return route.abort('failed')
    }
    await route.fulfill({ response })
  })
  await dialog.getByRole('button', { name: 'Confirmar suscripcion', exact: true }).click()
  await expect(
    dialog.getByRole('button', { name: 'Reintentar asignacion', exact: true }),
  ).toBeVisible()
  await expect(dialog.getByLabel('Motivo de asignacion', { exact: true })).toBeDisabled()
  await writeCloud(page, 'PUT', `plans/${created.data.id}`, {
    ...conditions,
    operation_id: crypto.randomUUID(),
    revision: 2,
    monthly_price: '333.00',
  })
  await dialog.getByRole('button', { name: 'Reintentar asignacion', exact: true }).click()
  await expect.poll(() => attempts.length).toBe(2)
  expect(attempts[1]).toEqual(attempts[0])
  await expect(page.getByRole('heading', { name: `${name} / Activa`, exact: true })).toBeVisible()
  await expect(
    page.getByText('Importe contratado del periodo: 100.10 COP', { exact: true }),
  ).toBeVisible()
  await page.getByRole('button', { name: 'Historial de suscripcion', exact: true }).click()
  const history = page.getByRole('table', { name: 'Historial de suscripcion', exact: true })
  await expect(history.getByRole('cell').filter({ hasText: '100.10 COP' })).toBeVisible()
  await expect(history.getByRole('cell').filter({ hasText: '333.00 COP' })).toHaveCount(0)
  await expect(history.getByText('Asignacion inicial', { exact: false })).toBeVisible()
  await page.screenshot({ path: 'test-results/cloud-subscription-history.png', fullPage: true })
  await page.getByRole('button', { name: 'Renovar suscripcion', exact: true }).click()
  const renewalDialog = page.getByRole('dialog', { name: 'Renovar suscripcion', exact: true })
  await expect(renewalDialog.getByText('100.10 COP', { exact: true })).toBeVisible()
  await expect(renewalDialog.getByRole('button', { name: 'Elegir otro plan' })).toHaveCount(0)
  await renewalDialog
    .getByLabel('Motivo de renovacion', { exact: true })
    .fill('Renovacion manual de prueba')
  await renewalDialog
    .getByRole('checkbox', { name: 'Confirmo el plan, periodo e importe indicados.', exact: true })
    .check()
  await page.screenshot({ path: 'test-results/cloud-subscription-renewal.png', fullPage: true })
  const renewals: unknown[] = []
  await page.route(`**/api/v1/cloud/companies/${company.id}/subscription/renew`, async (route) => {
    renewals.push(route.request().postDataJSON())
    const response = await route.fetch()
    if (renewals.length === 1) {
      await response.dispose()
      return route.abort('failed')
    }
    await route.fulfill({ response })
  })
  await renewalDialog.getByRole('button', { name: 'Confirmar renovacion', exact: true }).click()
  await expect(
    renewalDialog.getByRole('button', { name: 'Reintentar renovacion', exact: true }),
  ).toBeVisible()
  await expect(renewalDialog.getByLabel('Motivo de renovacion', { exact: true })).toBeDisabled()
  await renewalDialog.getByRole('button', { name: 'Reintentar renovacion', exact: true }).click()
  await expect(renewalDialog).toHaveCount(0)
  expect(renewals).toHaveLength(2)
  expect(renewals[1]).toEqual(renewals[0])
  await expect(page.getByRole('heading', { name: `${name} / Activa`, exact: true })).toBeVisible()
  await expect(page.getByRole('article', { name: 'Proximo periodo de suscripcion' })).toContainText(
    '100.10 COP',
  )
  await page.getByRole('button', { name: 'Historial de suscripcion', exact: true }).click()
  await expect(history.getByRole('cell').filter({ hasText: '100.10 COP' })).toHaveCount(2)
  await page.getByRole('button', { name: 'Cambiar plan', exact: true }).click()
  const changeDialog = page.getByRole('dialog', { name: 'Cambiar plan', exact: true })
  await changeDialog.getByLabel('Buscar plan activo', { exact: true }).fill(name)
  await changeDialog.getByRole('button', { name: 'Buscar planes activos', exact: true }).click()
  await changeDialog.getByRole('button', { name: `Elegir ${name}`, exact: true }).click()
  await expect(changeDialog.getByText('333.00 COP', { exact: true })).toBeVisible()
  await expect(changeDialog.getByRole('option', { name: /^Prueba/ })).toHaveCount(0)
  await changeDialog
    .getByLabel('Motivo de cambio de plan', { exact: true })
    .fill('Nuevas condiciones futuras')
  await changeDialog
    .getByRole('checkbox', { name: 'Confirmo el plan, periodo e importe indicados.', exact: true })
    .check()
  await page.screenshot({ path: 'test-results/cloud-subscription-plan-change.png', fullPage: true })
  const changes: unknown[] = []
  await page.route(
    `**/api/v1/cloud/companies/${company.id}/subscription/change-plan`,
    async (route) => {
      changes.push(route.request().postDataJSON())
      const response = await route.fetch()
      if (changes.length === 1) {
        await response.dispose()
        return route.abort('failed')
      }
      await route.fulfill({ response })
    },
  )
  await changeDialog.getByRole('button', { name: 'Confirmar cambio de plan', exact: true }).click()
  await expect(
    changeDialog.getByRole('button', { name: 'Reintentar cambio de plan', exact: true }),
  ).toBeVisible()
  await expect(changeDialog.getByLabel('Motivo de cambio de plan', { exact: true })).toBeDisabled()
  await writeCloud(page, 'PUT', `plans/${created.data.id}`, {
    ...conditions,
    operation_id: crypto.randomUUID(),
    revision: 3,
    monthly_price: '444.00',
  })
  await changeDialog.getByRole('button', { name: 'Reintentar cambio de plan', exact: true }).click()
  await expect(changeDialog).toHaveCount(0)
  expect(changes).toHaveLength(2)
  expect(changes[1]).toEqual(changes[0])
  await expect(page.getByRole('article', { name: 'Ultimo periodo programado' })).toContainText(
    '333.00 COP',
  )
  await expect(page.getByRole('article', { name: 'Proximo periodo de suscripcion' })).toContainText(
    '100.10 COP',
  )
  await page.getByRole('button', { name: 'Historial de suscripcion', exact: true }).click()
  await expect(history.getByRole('cell').filter({ hasText: '333.00 COP' })).toHaveCount(1)
  await page.getByRole('button', { name: 'Cancelar suscripcion', exact: true }).click()
  const cancelDialog = page.getByRole('dialog', { name: 'Cancelar suscripcion', exact: true })
  await cancelDialog
    .getByLabel('Motivo del cambio de continuidad')
    .fill('Cancelar continuidad conservando periodos')
  await cancelDialog
    .getByRole('checkbox', {
      name: 'Confirmo el cambio sin modificar los periodos ni los pagos.',
      exact: true,
    })
    .check()
  await page.screenshot({
    path: 'test-results/cloud-subscription-cancellation.png',
    fullPage: true,
  })
  const stateAttempts: unknown[] = []
  await page.route(`**/api/v1/cloud/companies/${company.id}/subscription/state`, async (route) => {
    stateAttempts.push(route.request().postDataJSON())
    const response = await route.fetch()
    if (stateAttempts.length === 1) {
      await response.dispose()
      return route.abort('failed')
    }
    await route.fulfill({ response })
  })
  await cancelDialog
    .getByRole('button', { name: 'Confirmar cambio de continuidad', exact: true })
    .click()
  await expect(
    cancelDialog.getByRole('button', { name: 'Reintentar cambio de continuidad', exact: true }),
  ).toBeVisible()
  await expect(cancelDialog.getByLabel('Motivo del cambio de continuidad')).toBeDisabled()
  await cancelDialog
    .getByRole('button', { name: 'Reintentar cambio de continuidad', exact: true })
    .click()
  await expect(cancelDialog).toHaveCount(0)
  expect(stateAttempts[1]).toEqual(stateAttempts[0])
  await expect(
    page.getByRole('button', { name: 'Reactivar suscripcion', exact: true }),
  ).toBeVisible()
  await expect(
    page.getByRole('button', { name: 'Renovar suscripcion', exact: true }),
  ).toBeDisabled()
  await expect(page.getByRole('button', { name: 'Cambiar plan', exact: true })).toBeDisabled()
  await expect(page.getByRole('article', { name: 'Ultimo periodo programado' })).toContainText(
    '333.00 COP',
  )
  await page
    .getByRole('button', { name: 'Historial de cancelaciones y reactivaciones', exact: true })
    .click()
  const transitions = page.getByRole('table', { name: 'Cambios de continuidad', exact: true })
  await expect(transitions.getByText('Habilitada a Cancelada', { exact: true })).toBeVisible()
  await page.getByRole('button', { name: 'Reactivar suscripcion', exact: true }).click()
  const reactivateDialog = page.getByRole('dialog', { name: 'Reactivar suscripcion', exact: true })
  await reactivateDialog
    .getByLabel('Motivo del cambio de continuidad')
    .fill('Habilitar nuevos periodos')
  await reactivateDialog
    .getByRole('checkbox', {
      name: 'Confirmo el cambio sin modificar los periodos ni los pagos.',
      exact: true,
    })
    .check()
  await reactivateDialog
    .getByRole('button', { name: 'Confirmar cambio de continuidad', exact: true })
    .click()
  await expect(reactivateDialog).toHaveCount(0)
  await expect(page.getByRole('button', { name: 'Renovar suscripcion', exact: true })).toBeEnabled()
  await page.getByRole('button', { name: 'Renovar suscripcion', exact: true }).click()
  const afterReactivation = page.getByRole('dialog', { name: 'Renovar suscripcion', exact: true })
  await afterReactivation.getByLabel('Motivo de renovacion').fill('Renovar tras reactivacion')
  await afterReactivation
    .getByRole('checkbox', { name: 'Confirmo el plan, periodo e importe indicados.', exact: true })
    .check()
  await afterReactivation.getByRole('button', { name: 'Confirmar renovacion', exact: true }).click()
  await expect(afterReactivation).toHaveCount(0)
  expect(renewals[2]).toMatchObject({ revision: 5, expected_price: '333.00' })
  const business = await readApi<{ commercial_access: { state: string } }>(page, 'auth/me')
  expect(business.commercial_access.state).toBe('enabled')
  await page.setViewportSize({ width: 390, height: 844 })
  await expect
    .poll(() => page.evaluate(() => document.documentElement.scrollWidth <= innerWidth))
    .toBe(true)
})
