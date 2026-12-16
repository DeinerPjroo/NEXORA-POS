import { test, expect } from '@playwright/test'
import { fixtureWorkspace, readApi } from './helpers'
import { fixtureCloud } from './cloud-helpers'

test('unavailable support notices keep ticket lists usable', async ({ page }) => {
  const user = await fixtureCloud()
  await page.goto('/cloud')
  await page.getByLabel('Correo de plataforma', { exact: true }).fill(user.email)
  await page.getByLabel('Contrasena de plataforma', { exact: true }).fill(user.password)
  await page.getByRole('button', { name: 'Entrar a Nexora Cloud', exact: true }).click()
  await expect(
    page.getByRole('heading', { name: 'Bienvenido a Nexora Cloud', exact: true }),
  ).toBeVisible()
  await page.route('**/api/v1/cloud/support/notices*', (route) =>
    route.fulfill({
      status: 503,
      contentType: 'application/json',
      body: JSON.stringify({ message: 'Avisos pendientes de activacion.' }),
    }),
  )
  await page.goto('/cloud/soporte')
  await expect(page.getByRole('region', { name: 'Avisos de soporte' })).toContainText(
    'Puedes seguir trabajando con las solicitudes.',
  )
  await expect(page.getByRole('table', { name: 'Solicitudes de soporte' })).toBeVisible()
})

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
  const image = {
    name: 'support.png',
    mimeType: 'image/png',
    buffer: Buffer.from(
      await page.evaluate(() => {
        const canvas = document.createElement('canvas')
        canvas.width = canvas.height = 64
        const ctx = canvas.getContext('2d')!
        ctx.fillStyle = '#1673c9'
        ctx.fillRect(0, 0, 64, 64)
        return canvas.toDataURL('image/png').split(',')[1]
      }),
      'base64',
    ),
  }
  await dialog.getByLabel('Imagen de soporte opcional').setInputFiles(image)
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
  const notices = page.getByRole('region', { name: 'Avisos de soporte' })
  await expect(
    notices.getByRole('button', { name: `Ver aviso NX-S${id}`, exact: true }),
  ).toBeVisible()
  await expect(
    page
      .getByRole('navigation', { name: 'Navegacion de plataforma' })
      .getByLabel('Avisos de soporte pendientes'),
  ).toBeVisible()
  await page.getByLabel('Buscar solicitud').fill(subject)
  await page.getByRole('button', { name: 'Consultar soporte', exact: true }).click()
  await page.getByRole('button', { name: `Abrir NX-S${id}`, exact: true }).click()
  detail = page.getByRole('article', { name: 'Detalle de soporte' })
  await expect(detail).toContainText('La impresora de cocina no responde.')
  await notices.getByRole('button', { name: `Marcar visto NX-S${id}`, exact: true }).click()
  await expect(
    notices.getByRole('button', { name: `Marcar visto NX-S${id}`, exact: true }),
  ).toHaveCount(0)
  const firstDownload = page.waitForEvent('download')
  await detail.getByRole('link', { name: /Descargar imagen/ }).click()
  expect((await firstDownload).suggestedFilename()).toMatch(/\.png$/)
  async function action(button: string, body: string, status?: string) {
    await detail.getByRole('button', { name: button, exact: true }).click()
    await dialog.getByLabel('Mensaje o motivo de soporte').fill(body)
    if (button === 'Responder solicitud')
      await dialog.getByLabel('Imagen de soporte opcional').setInputFiles(image)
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
  await expect(
    notices.getByRole('button', { name: `Ver aviso NX-S${id}`, exact: true }),
  ).toBeVisible()
  await notices.getByRole('button', { name: `Marcar visto NX-S${id}`, exact: true }).click()
  await expect(
    notices.getByRole('button', { name: `Marcar visto NX-S${id}`, exact: true }),
  ).toHaveCount(0)
  await page.getByLabel('Buscar solicitud').fill(subject)
  await page.getByRole('button', { name: 'Consultar soporte', exact: true }).click()
  await page.getByRole('button', { name: `Abrir NX-S${id}`, exact: true }).click()
  detail = page.getByRole('article', { name: 'Detalle de soporte' })
  await expect(detail).toContainText('Revisa el cable de la impresora y confirma.')
  await expect(detail.getByRole('link', { name: /Descargar imagen/ })).toHaveCount(2)
  const adminDownload = page.waitForEvent('download')
  await detail
    .getByRole('link', { name: /Descargar imagen/ })
    .first()
    .click()
  expect((await adminDownload).suggestedFilename()).toMatch(/\.png$/)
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
  await page.goto('/cloud/soporte')
  await expect(
    notices.getByRole('button', { name: `Ver aviso NX-S${id}`, exact: true }),
  ).toBeVisible()
  await page.reload()
  await expect(
    notices.getByRole('button', { name: `Ver aviso NX-S${id}`, exact: true }),
  ).toBeVisible()
  await page.screenshot({ path: 'test-results/support-conversation.png', fullPage: true })
  expect(errors).toEqual([])
})
