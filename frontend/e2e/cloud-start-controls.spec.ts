import { test, expect } from '@playwright/test'
import { fixtureCloud } from './cloud-helpers'
import { fixtureWorkspace, readApi } from './helpers'

test('licencia vencida restringe nuevos inicios sin quitar permisos ni suspender empresa', async ({
  page,
}) => {
  await fixtureWorkspace(page, 'Control comercial')
  const before = await readApi<{ company: { id: number }; permissions: string[] }>(page, 'auth/me')
  await fixtureCloud(before.company.id)
  await page.goto('/caja')
  await expect(page.getByRole('button', { name: 'Abrir caja', exact: true })).toBeDisabled()
  await expect(page.getByLabel('Condiciones de licencia')).toBeVisible()
  await page.goto('/pedidos?canal=takeaway')
  await expect(page.getByRole('button', { name: 'Nuevo pedido', exact: true })).toBeDisabled()
  const after = await readApi<{
    permissions: string[]
    commercial_access: { state: string }
    commercial_rights: { coverage_state: string; modules: { cash: { can_start: boolean } } }
  }>(page, 'auth/me')
  expect(after.permissions).toEqual(before.permissions)
  expect(after.commercial_access.state).toBe('enabled')
  expect(after.commercial_rights.coverage_state).toBe('expired')
  expect(after.commercial_rights.modules.cash.can_start).toBe(false)
  await page.screenshot({ path: 'test-results/cloud-start-controls.png', fullPage: true })
})
