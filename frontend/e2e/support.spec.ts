import { test, expect } from '@playwright/test'
import { fixtureWorkspace, readApi } from './helpers'
import { fixtureCloud } from './cloud-helpers'

test('Admin and Cloud share an audited support conversation, recover an uncertain create and reopen', async ({
  page,
}) => {
  test.setTimeout(150_000)
  const errors: string[] = []
  page.on('pageerror', (e) => errors.push(e.message))
  await fixtureWorkspace(page, 'Soporte operativo')
  const cloud = await fixtureCloud()
  const subject = `Impresora ${crypto.randomUUID()}`
  await page.goto('/admin/soporte')
  await page.getByRole('button', { name: 'Nueva solicitud', exact: true }).click()
  const dialog = page.getByRole('dialog')
  await expect(dialog.getByLabel('Sucursal de la solicitud').locator('option')).toHaveCount(2)
  await dialog.getByLabel('Sucursal de la solicitud').selectOption({ index: 1 })
  await dialog.getByLabel('Asunto de soporte').fill(subject)
  await dialog.getByLabel('Descripcion de soporte').fill('La impresora de cocina no responde.')
  await page.route(
    '**/api/v1/support/tickets',
    async (route) => {
      const response = await route.fetch()
      expect(response.status()).toBe(201)
      await route.abort('failed')
    },
    { times: 1 },
  )
  await dialog.getByRole('button', { name: 'Enviar a soporte', exact: true }).click()
  await expect(
    dialog.getByRole('button', { name: 'Reintentar solicitud', exact: true }),
  ).toBeVisible()
  await dialog.getByRole('button', { name: 'Reintentar solicitud', exact: true }).click()
  await expect(dialog).toBeHidden()
  let detail = page.getByRole('article', { name: 'Detalle de soporte' })
  await expect(detail.getByRole('heading')).toContainText(subject)
  const id = Number((await detail.getByRole('heading').innerText()).match(/NX-S(\d+)/)![1])
  await page.goto('/cloud')
  await page.getByLabel('Correo de plataforma', { exact: true }).fill(cloud.email)
  await page.getByLabel('Contrasena de plataforma', { exact: true }).fill(cloud.password)
  await page.getByRole('button', { name: 'Entrar a Nexora Cloud', exact: true }).click()
  await expect(
    page.getByRole('heading', { name: 'Bienvenido a Nexora Cloud', exact: true }),
  ).toBeVisible()
  await page.goto('/cloud/soporte')
  await page.getByLabel('Buscar solicitud').fill(subject)
  await page.getByRole('button', { name: 'Consultar soporte', exact: true }).click()
  await page.getByRole('button', { name: `Abrir NX-S${id}`, exact: true }).click()
  detail = page.getByRole('article', { name: 'Detalle de soporte' })
  await expect(detail).toContainText('La impresora de cocina no responde.')
  async function action(button: string, body: string, status?: string) {
    await detail.getByRole('button', { name: button, exact: true }).click()
    await dialog.getByLabel('Mensaje o motivo de soporte').fill(body)
    if (status) await dialog.getByLabel('Nuevo estado de soporte').selectOption(status)
    await dialog.getByRole('button', { name: 'Enviar a soporte', exact: true }).click()
    await expect(dialog).toBeHidden()
    await expect(detail.getByRole('list', { name: 'Conversacion de soporte' })).toContainText(body)
  }
  await action('Asignarme solicitud', 'Atendere la solicitud de impresora.')
  await expect(detail).toContainText('Responsable: Propietario Cloud')
  await action('Responder solicitud', 'Revisa el cable de la impresora y confirma.')
  await action('Cambiar estado', 'Conexion revisada y confirmada.', 'resolved')
  await page.goto('/admin/soporte')
  await page.getByLabel('Buscar solicitud').fill(subject)
  await page.getByRole('button', { name: 'Consultar soporte', exact: true }).click()
  await page.getByRole('button', { name: `Abrir NX-S${id}`, exact: true }).click()
  detail = page.getByRole('article', { name: 'Detalle de soporte' })
  await expect(detail).toContainText('Revisa el cable de la impresora y confirma.')
  await action('Reabrir solicitud', 'La falla reaparecio despues de reiniciar.')
  await expect(
    detail.getByRole('button', { name: 'Responder solicitud', exact: true }),
  ).toBeVisible()
  const final = await readApi<{ ticket: { status: string }; events: { total: number } }>(
    page,
    `support/tickets/${id}`,
  )
  expect(final.ticket.status).toBe('open')
  expect(final.events.total).toBe(5)
  await page.screenshot({ path: 'test-results/support-conversation.png', fullPage: true })
  expect(errors).toEqual([])
})
