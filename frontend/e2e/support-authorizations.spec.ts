import { test, expect } from '@playwright/test'
import { fixtureWorkspace, readApi, writeApi } from './helpers'
import { fixtureCloud, writeCloud } from './cloud-helpers'

test('temporary support authorization recovers replay, diagnoses and revokes without impersonation', async ({
  page,
}) => {
  test.setTimeout(150_000)
  const errors: string[] = []
  page.on('pageerror', (e) => errors.push(e.message))
  await fixtureWorkspace(page, 'Autorizacion tecnica')
  const before = await readApi<{ user: { id: number } }>(page, 'auth/me')
  const branches = await readApi<{ id: number }[]>(page, 'support/branches')
  const created = await writeApi<{ data: { ticket_id: number } }>(page, 'POST', 'support/tickets', {
    branch_id: branches[0].id,
    subject: 'Revision autorizada',
    category: 'technical',
    priority: 'normal',
    body: 'Revisar estaciones',
    idempotency_key: crypto.randomUUID(),
  })
  const id = created.data.ticket_id
  const cloud = await fixtureCloud()
  await page.goto('/cloud')
  await page.getByLabel('Correo de plataforma', { exact: true }).fill(cloud.email)
  await page.getByLabel('Contrasena de plataforma', { exact: true }).fill(cloud.password)
  await page.getByRole('button', { name: 'Entrar a Nexora Cloud', exact: true }).click()
  await expect(
    page.getByRole('heading', { name: 'Bienvenido a Nexora Cloud', exact: true }),
  ).toBeVisible()
  await writeCloud(page, 'POST', `support/tickets/${id}`, {
    kind: 'assign',
    revision: 1,
    body: 'Revisare el caso',
    idempotency_key: crypto.randomUUID(),
  })
  async function open(cloudMode: boolean) {
    await page.goto(cloudMode ? '/cloud/soporte' : '/admin/soporte')
    await page.getByRole('button', { name: `Abrir NX-S${id}`, exact: true }).click()
    await expect(page.getByRole('article', { name: 'Detalle de soporte' })).toBeVisible()
  }
  await open(false)
  await page.getByRole('button', { name: 'Autorizar diagnostico', exact: true }).click()
  const dialog = page.getByRole('dialog')
  await dialog
    .getByLabel('Motivo de autorizacion')
    .fill('Revision temporal de estaciones de cocina')
  await dialog.getByLabel('Vigencia del diagnostico').selectOption('15')
  await page.setViewportSize({ width: 390, height: 844 })
  await expect(
    dialog.getByRole('button', { name: 'Confirmar autorizacion', exact: true }),
  ).toBeVisible()
  expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(
    true,
  )
  await page.setViewportSize({ width: 1280, height: 800 })
  await page.route(
    `**/api/v1/support/tickets/${id}/authorizations`,
    async (route) => {
      if (route.request().method() !== 'POST') return route.continue()
      const response = await route.fetch()
      expect(response.status()).toBe(201)
      await route.abort('failed')
    },
    { times: 1 },
  )
  await dialog.getByRole('button', { name: 'Confirmar autorizacion', exact: true }).click()
  await expect(
    dialog.getByRole('button', { name: 'Reintentar autorizacion', exact: true }),
  ).toBeVisible()
  await dialog.getByRole('button', { name: 'Reintentar autorizacion', exact: true }).click()
  await expect(dialog).toBeHidden()
  await expect(page.getByRole('region', { name: 'Autorizacion tecnica temporal' })).toContainText(
    'Autorizado hasta',
  )
  await open(true)
  await page.getByRole('button', { name: 'Consultar diagnostico autorizado', exact: true }).click()
  await expect(page.getByLabel('Resumen tecnico autorizado')).toContainText('Estaciones:')
  expect((await readApi<{ user: { id: number } }>(page, 'auth/me')).user.id).toBe(before.user.id)
  await page.screenshot({ path: '../.runtime/support-authorization-desktop.png', fullPage: true })
  await open(false)
  await page.getByRole('button', { name: 'Revocar autorizacion', exact: true }).click()
  await dialog.getByLabel('Motivo de autorizacion').fill('Revision tecnica finalizada')
  await dialog.getByRole('button', { name: 'Confirmar revocacion', exact: true }).click()
  await expect(dialog).toBeHidden()
  await open(true)
  await expect(page.getByRole('region', { name: 'Autorizacion tecnica temporal' })).toContainText(
    'Sin autorizacion vigente',
  )
  await expect(
    page.getByRole('button', { name: 'Consultar diagnostico autorizado', exact: true }),
  ).toHaveCount(0)
  expect(errors).toEqual([])
})
