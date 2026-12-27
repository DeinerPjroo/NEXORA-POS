import { test, expect, type Page } from '@playwright/test'

const ids = ['40000000-0000-4000-8000-000000000001', '40000000-0000-4000-8000-000000000002']
const permissions = ['cloud.companies.view', 'cloud.offline.view', 'cloud.offline.manage']
async function fixture(page: Page, invalid = false) {
  const history: string[] = [],
    invalidRequests: string[] = [],
    pageerrors: string[] = []
  let responseMode = 'ok'
  let removed = false
  page.on('pageerror', (e) => pageerrors.push(e.message))
  await page.route('**/api/v1/**', async (route) => {
    const p = new URL(route.request().url()).pathname
    let data: unknown = {},
      status = 200
    if (p.endsWith('/cloud/me'))
      data = { data: { id: 7, name: 'SIMULADO', role: 'owner', permissions } }
    else if (p.endsWith('/cloud/csrf')) {
      await route.fulfill({ status: 204 })
      return
    } else if (p.endsWith('/cloud/companies/1'))
      data = {
        data: {
          id: 1,
          name: 'SIMULADO',
          public_id: ids[0],
          profile: { revision: 1, primary_admin_id: null },
          owners: [],
          branches: [],
          commercial_access: { state: 'enabled' },
          status: 'active',
          currency: 'COP',
          timezone: 'America/Bogota',
          business_type: 'restaurant',
        },
      }
    else if (p.endsWith('/offline/keys')) data = { data: { revision: 1, keys: [] } }
    else if (p.endsWith('/history')) {
      history.push(p)
      if (!ids.some((id) => p === `/api/v1/cloud/companies/1/offline/${id}/history`))
        invalidRequests.push(p)
      if (responseMode === 'http') {
        status = 503
        data = { message: 'Historial no disponible temporalmente' }
      } else if (responseMode === 'malformed') data = { data: { history: null } }
      else data = { data: { history: [], history_total: 0, receipts: [] } }
    } else if (p.includes('/actions/')) data = { data: { revision: 2 } }
    else if (p.endsWith('/offline'))
      data = {
        data: {
          policy: { revision: 1, window_seconds: 86400, device_limit: 2 },
          held_budgets: {},
          commercial_revision: 1,
          windows: [86400],
          limit_kinds: ['employee', 'device'],
          limits: {},
          branches: [],
          installations_total: removed ? 0 : 2,
          installations: removed
            ? []
            : ids.map((id, index) => ({
                installation_uuid: invalid && index === 0 ? 'undefined' : id,
                branch_id: 1,
                branch_uuid: id,
                revision: 3,
                manifest_revision: 1,
                state: 'active',
                effective_state: 'active',
                modality: 'local_cloud',
                security_hold: false,
                budgets: '{}',
                held_budgets: '{}',
                revocation_received_at: null,
              })),
        },
      }
    await route.fulfill({ status, json: data })
  })
  await page.goto('/cloud/empresas/1')
  await page.getByRole('button', { name: 'Licencias offline', exact: true }).click()
  await expect(page.getByRole('button', { name: 'Consultar', exact: true })).toHaveCount(2)
  return {
    remove: () => {
      removed = true
    },
    history,
    invalidRequests,
    pageerrors,
    mode: (value: string) => {
      responseMode = value
    },
  }
}
async function policy(page: Page, save: boolean) {
  await page.getByRole('button', { name: 'Configurar ventana', exact: true }).click()
  const dialog = page.getByRole('dialog')
  if (save) {
    await dialog.getByLabel('Motivo', { exact: true }).fill('SIMULADO contrato dirigido')
    await dialog.getByRole('checkbox').check()
    await dialog.getByRole('button', { name: 'Confirmar acción', exact: true }).click()
  } else await dialog.getByRole('button', { name: 'Cerrar', exact: true }).click()
  await expect(dialog).toHaveCount(0)
  await page.waitForLoadState('networkidle')
}
test('historial: sin selección, guardar, cambiar, cerrar y perder selección', async ({ page }) => {
  const f = await fixture(page)
  await policy(page, true)
  expect(f.history).toHaveLength(0)
  await page.getByRole('button', { name: 'Consultar', exact: true }).first().click()
  await expect.poll(() => f.history.length).toBe(1)
  await policy(page, true)
  expect(f.history).toHaveLength(1)
  await page.getByRole('button', { name: 'Consultar', exact: true }).first().click()
  await expect.poll(() => f.history.length).toBe(2)
  await page.getByRole('button', { name: 'Consultar', exact: true }).nth(1).click()
  await expect.poll(() => f.history.at(-1)).toContain(ids[1])
  const before = f.history.length
  await policy(page, false)
  expect(f.history).toHaveLength(before)
  await page.getByLabel('Modalidad', { exact: true }).selectOption('web')
  await page.waitForLoadState('networkidle')
  expect(f.history).toHaveLength(before)
  await page.getByRole('button', { name: 'Consultar', exact: true }).first().click()
  await expect(
    page.getByRole('heading', { name: 'Instalación seleccionada', exact: true }),
  ).toBeVisible()
  await page.waitForLoadState('networkidle')
  const beforeRemoval = f.history.length
  f.remove()
  await page.getByRole('button', { name: 'Actualizar', exact: true }).click()
  await expect(
    page.getByText('No hay instalaciones registradas en esta empresa.', { exact: true }),
  ).toBeVisible()
  await expect(
    page.getByRole('heading', { name: 'Instalación seleccionada', exact: true }),
  ).toHaveCount(0)
  expect(f.history).toHaveLength(beforeRemoval)
  expect(f.invalidRequests).toEqual([])
  expect(f.pageerrors).toEqual([])
})
test('historial: rechaza identificador inválido y maneja HTTP inesperado', async ({ page }) => {
  const f = await fixture(page, true)
  await page.getByRole('button', { name: 'Consultar', exact: true }).first().click()
  await page.waitForLoadState('networkidle')
  expect(f.history).toHaveLength(0)
  f.mode('http')
  await page.getByRole('button', { name: 'Consultar', exact: true }).nth(1).click()
  await expect(
    page.getByText('Historial no disponible temporalmente', { exact: true }),
  ).toBeVisible()
  expect(f.invalidRequests).toEqual([])
  expect(f.pageerrors).toEqual([])
})
test('historial: respuesta200 malformada no rompe el panel', async ({ page }) => {
  const f = await fixture(page)
  f.mode('malformed')
  await page.getByRole('button', { name: 'Consultar', exact: true }).first().click()
  await expect(
    page.getByText('El servidor devolvió un historial comercial inválido.', { exact: true }),
  ).toBeVisible()
  expect(f.invalidRequests).toEqual([])
  expect(f.pageerrors).toEqual([])
})
