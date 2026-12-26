import { test, expect } from '@playwright/test'
const id = '40000000-0000-4000-8000-000000000001'
const permissions = [
  'cloud.companies.view',
  'cloud.offline.view',
  'cloud.offline.manage',
  'cloud.offline.release',
  'cloud.offline.keys.manage',
]
const context = {
  policy: { revision: 1, window_seconds: 86400, device_limit: 2 },
  held_budgets: { employee: 2, device: 1 },
  commercial_revision: 1,
  windows: [86400, 259200, 604800, 1296000, 2592000],
  limit_kinds: ['employee', 'device'],
  limits: { employee: { configured: true, unlimited: false, limit: 3 } },
  branches: [{ id: 1, name: 'Sucursal de prueba' }],
  installations_total: 1,
  installations: [
    {
      installation_uuid: id,
      branch_id: 1,
      branch_uuid: id,
      revision: 3,
      manifest_revision: 1,
      state: 'active',
      effective_state: 'active',
      modality: 'local_cloud',
      security_hold: false,
      budgets: JSON.stringify({ employee: 2, device: 1 }),
      held_budgets: JSON.stringify({ employee: 2, device: 1 }),
      revocation_received_at: null,
      last_issuance: { expires_at: 1893456000, offline_deadline: 1893456000 },
    },
  ],
}
test('Cloud: forms, replay, scope, public keys and desktop/mobile layout', async ({ page }) => {
  const errors: string[] = []
  page.on('pageerror', (e) => errors.push(e.message))
  let denied = false
  const writes: Record<string, unknown>[] = []
  let lose = true
  await page.route('**/api/v1/**', async (route) => {
    const p = new URL(route.request().url()).pathname
    let body: unknown = {}
    let status = 200
    if (p.endsWith('/cloud/me'))
      body = { data: { id: 7, name: 'SIMULADO administrador', role: 'owner', permissions } }
    else if (p.endsWith('/cloud/csrf')) {
      await route.fulfill({ status: 204 })
      return
    } else if (p.endsWith('/cloud/companies/1'))
      body = {
        data: {
          id: 1,
          name: 'EMPRESA FICTICIA · DEMOSTRACIÓN',
          public_id: id,
          profile: { revision: 1, primary_admin_id: null },
          owners: [],
          branches: [],
          commercial_access: { state: 'enabled' },
          status: 'active',
          currency: 'COP',
          timezone: 'America/Bogota',
          created_at: '2026-12-26',
          business_type: 'restaurant',
        },
      }
    else if (p.endsWith('/offline/keys'))
      body = {
        data: {
          revision: 1,
          root_fingerprint: 'a'.repeat(64),
          root_public: 'PUBLICO_SIMULADO',
          bundle: 'BUNDLE_PUBLICO_SIMULADO',
          keys: [{ kid: 'demo-key', public_key: 'CLAVE_PUBLICA_SIMULADA', state: 'active' }],
        },
      }
    else if (p.includes('/history'))
      body = {
        data: {
          history_total: 1,
          history: [
            {
              revision: 1,
              status: 'active',
              kid: 'demo-key',
              digest: 'b'.repeat(64),
              created_at: '2026-12-26',
            },
          ],
          receipts: [],
        },
      }
    else if (p.includes('/actions/')) {
      const data = route.request().postDataJSON() as Record<string, unknown>
      writes.push(data)
      if (p.endsWith('/allocation.configure')) {
        await route.fulfill({
          status: 422,
          json: {
            message: 'Revisa los presupuestos',
            errors: { budgets: ['El presupuesto excede el límite.'] },
          },
        })
        return
      }
      if (lose) {
        lose = false
        await route.abort('connectionreset')
        return
      }
      body = { data: { state: 'active', manifest_revision: 2 } }
    } else if (p.endsWith('/offline')) {
      status = denied ? 403 : 200
      body = denied ? { message: 'Sin permiso comercial' } : { data: context }
    }
    await route.fulfill({ status, json: body })
  })
  await page.goto('/cloud/empresas/1')
  await page.getByRole('button', { name: 'Licencias offline', exact: true }).click()
  await expect(
    page.getByRole('heading', { name: 'Instalaciones y derechos comerciales' }),
  ).toBeVisible()
  await page.getByRole('button', { name: 'Consultar', exact: true }).click()
  await page.getByRole('button', { name: 'Emitir / renovar manifiesto', exact: true }).click()
  const modal = page.getByRole('dialog')
  await modal.getByRole('button', { name: 'Confirmar acción', exact: true }).click()
  expect(writes).toHaveLength(0)
  await modal.getByLabel('Motivo', { exact: true }).fill('SIMULADO renovación controlada')
  await modal.getByRole('checkbox').check()
  await modal.getByRole('button', { name: 'Confirmar acción', exact: true }).click()
  await expect(modal.getByRole('button', { name: 'Reintentar la misma operación' })).toBeVisible()
  await modal.getByRole('button', { name: 'Reintentar la misma operación' }).click()
  await expect(modal).toHaveCount(0)
  expect(writes).toHaveLength(2)
  expect(writes[0]).toEqual(writes[1])
  expect(writes[0]).not.toHaveProperty('current_password')
  await page.getByRole('button', { name: 'Consultar', exact: true }).click()
  await page.getByRole('button', { name: 'Preparar enrolamiento', exact: true }).click()
  await expect(page.getByLabel('Contraseña actual de Cloud')).toBeVisible()
  await expect(page.getByLabel('Código MFA', { exact: true })).toBeVisible()
  await page.getByRole('dialog').getByRole('button', { name: 'Cerrar', exact: true }).click()
  await page.getByRole('button', { name: 'Asignar presupuestos', exact: true }).click()
  await page.getByLabel('Presupuesto employee', { exact: true }).fill('999999')
  await page
    .getByRole('dialog')
    .getByLabel('Motivo', { exact: true })
    .fill('SIMULADO límite rechazado')
  await page.getByRole('dialog').getByRole('checkbox').check()
  await page
    .getByRole('dialog')
    .getByRole('button', { name: 'Confirmar acción', exact: true })
    .click()
  await expect(page.getByText('El presupuesto excede el límite.', { exact: true })).toBeVisible()
  await page.getByRole('dialog').getByRole('button', { name: 'Cerrar', exact: true }).click()
  await page.getByText('Catálogo de claves públicas y custodia', { exact: true }).click()
  await expect(page.getByText('CLAVE_PUBLICA_SIMULADA', { exact: true })).toBeVisible()
  await page.screenshot({
    path: `../.runtime/b4-panel-cloud-desktop-${Date.now()}.png`,
    fullPage: true,
  })
  await page.setViewportSize({ width: 390, height: 844 })
  await expect(page.locator('body')).toBeVisible()
  expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true)
  await page.screenshot({
    path: `../.runtime/b4-panel-cloud-mobile-${Date.now()}.png`,
    fullPage: true,
  })
  denied = true
  await page.getByRole('button', { name: 'Actualizar', exact: true }).click()
  await expect(page.getByText('Sin permiso comercial', { exact: true })).toBeVisible()
  await expect(page.locator('.offline-table')).toHaveCount(0)
  expect(errors).toEqual([])
})
test('Local: quarantine, missing trust and no financial authority on desktop/mobile', async ({
  page,
}) => {
  const errors: string[] = []
  page.on('pageerror', (e) => errors.push(e.message))
  let state = 'quarantined'
  await page.route('**/api/v1/**', async (route) => {
    const p = new URL(route.request().url()).pathname
    let body: unknown = []
    if (p.endsWith('/auth/me'))
      body = {
        user: { id: 1, name: 'SIMULADO propietario', email: 'owner@example.test' },
        role: { id: 1, name: 'Propietario', is_owner: true },
        company: {
          id: 1,
          name: 'EMPRESA FICTICIA',
          currency: 'COP',
          timezone: 'America/Bogota',
          locale: 'es-CO',
          business_type: 'restaurant',
        },
        permissions: ['settings.view', 'branches.manage'],
        local_identity: {
          user_id: 1,
          grant: id,
          permissions: ['settings.view', 'branches.manage'],
          expires_at: '2030-01-01',
          cloud_connection: 'not_checked',
          synchronized: false,
        },
        settings: { theme: { primary: '#1769CB', mode: 'light', radius: 'rounded' } },
        security: { locked: false, pin_enabled: false, revision: 1 },
      }
    else if (p.endsWith('/local-commercial/status'))
      body = {
        data: {
          company: 'EMPRESA FICTICIA',
          branch_id: 1,
          installation_uuid: id,
          plan: 'SIMULADO plan',
          modality: 'local_cloud',
          status: state,
          expires_at: 1893456000,
          last_validation: '2026-12-26',
          offline_remaining_seconds: 0,
          revision: 3,
          trust_state: state === 'restricted' ? 'unavailable' : 'verified',
          quarantined: state === 'quarantined',
          restriction: state === 'restricted' ? 'trust_or_journal_unavailable' : null,
          modules: ['pos', 'cash'],
          budgets: { employee: { assigned: 3, consumed: 2, remaining: 1 } },
          financial_operations_enabled: false,
          continuation_states: ['expired', 'offline_expired', 'scheduled'],
          continuation_requires: 'original receipt',
        },
      }
    await route.fulfill({ json: body })
  })
  await page.goto('/configuracion')
  await page.getByRole('button', { name: 'Información comercial local', exact: true }).click()
  await expect(page.getByText('Cuarentena temporal', { exact: true })).toBeVisible()
  await expect(
    page.getByText('Autoridad financiera productiva: no habilitada', { exact: true }),
  ).toBeVisible()
  await page.screenshot({
    path: `../.runtime/b4-panel-local-desktop-${Date.now()}.png`,
    fullPage: true,
  })
  await page.setViewportSize({ width: 390, height: 844 })
  await expect
    .poll(() => page.evaluate(() => document.documentElement.scrollWidth <= innerWidth))
    .toBe(true)
  await page.screenshot({
    path: `../.runtime/b4-panel-local-mobile-${Date.now()}.png`,
    fullPage: true,
  })
  state = 'restricted'
  await page.getByRole('button', { name: 'Actualizar', exact: true }).click()
  await expect(page.getByText('Confianza o evidencia no disponible', { exact: true })).toBeVisible()
  state = 'expired'
  await page.getByRole('button', { name: 'Actualizar', exact: true }).click()
  await expect(page.getByText('Contrato vencido', { exact: true })).toBeVisible()
  expect(errors).toEqual([])
})
