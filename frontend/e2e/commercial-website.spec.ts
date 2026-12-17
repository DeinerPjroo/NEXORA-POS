import { test, expect } from '@playwright/test'
import { fixtureCloud, writeCloud } from './cloud-helpers'

test('public restaurant website is independent, responsive and uses the official ocean blue', async ({
  page,
}, info) => {
  test.setTimeout(120_000)
  const errors: string[] = []
  const privateCalls: string[] = []
  page.on('pageerror', (e) => errors.push(e.message))
  page.on('request', (r) => {
    if (/\/api\/v1\/(auth|orders|sales|dining|cloud)\//.test(r.url())) privateCalls.push(r.url())
  })
  await page.setViewportSize({ width: 1440, height: 1000 })
  await page.emulateMedia({ reducedMotion: 'reduce' })
  const current = await page.request.get('/api/v1/public/website')
  expect(current.ok()).toBe(true)
  const data = await current.json()
  await page.goto('/')
  await expect(
    page.getByRole('heading', { level: 1, name: data.config.hero.title, exact: true }),
  ).toBeVisible()
  expect(
    await page
      .locator('.commercial-hero .commercial-button')
      .first()
      .evaluate((e) => getComputedStyle(e).backgroundColor),
  ).toBe('rgb(23, 105, 203)')
  expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(
    true,
  )
  await page.screenshot({ path: `../.runtime/website-${info.project.name}-desktop.png` })
  await page.screenshot({
    path: `../.runtime/website-${info.project.name}-desktop-full.png`,
    fullPage: true,
  })
  for (const name of [
    'Mesas y salones',
    'Cocina KDS',
    'Nexora Payments',
    'Inventario',
    'Nexora Analytics',
    'Nexora Studio',
  ]) {
    await page.getByRole('tab', { name, exact: true }).click()
    await expect(page.getByRole('tabpanel')).toContainText('datos')
  }
  await page
    .getByRole('tabpanel')
    .getByRole('button', { name: 'Probar distribución amplia', exact: true })
    .click()
  await expect(
    page
      .getByRole('tabpanel')
      .getByRole('button', { name: 'Probar distribución compacta', exact: true }),
  ).toBeVisible()
  await page.getByRole('button', { name: 'Pizzerías', exact: false }).first().click()
  await expect(page.locator('.solution-detail')).toContainText('tamaños')
  await page.locator('#preguntas summary').first().click()
  await expect(page.locator('#preguntas details').first()).toHaveAttribute('open', '')
  await page.setViewportSize({ width: 768, height: 1024 })
  expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(
    true,
  )
  await page.setViewportSize({ width: 390, height: 844 })
  await page.evaluate(() => scrollTo(0, 0))
  await page.getByRole('button', { name: 'Abrir menú', exact: true }).click()
  await page
    .getByRole('navigation', { name: 'Navegación comercial' })
    .getByRole('link', { name: 'Contacto', exact: true })
    .click()
  await expect(page.getByRole('button', { name: 'Abrir menú', exact: true })).toHaveAttribute(
    'aria-expanded',
    'false',
  )
  await expect(page.getByRole('form', { name: 'Solicitud de demostración' })).toBeVisible()
  expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(
    true,
  )
  await page.goto('/')
  await expect(
    page.getByRole('heading', { level: 1, name: data.config.hero.title, exact: true }),
  ).toBeVisible()
  await page.screenshot({ path: `../.runtime/website-${info.project.name}-mobile.png` })
  await page.screenshot({
    path: `../.runtime/website-${info.project.name}-mobile-full.png`,
    fullPage: true,
  })
  await page.emulateMedia({ reducedMotion: 'reduce' })
  expect(
    await page.locator('.hero-product').evaluate((e) => getComputedStyle(e).animationName),
  ).toBe('none')
  expect(privateCalls).toEqual([])
  await page.goto('/ingresar')
  await expect(page.getByLabel('Correo electrónico', { exact: true })).toBeVisible()
  expect(errors).toEqual([])
})

test('commercial draft preview publishing and consented prospect follow-up work end to end', async ({
  page,
  context,
}, info) => {
  test.skip(
    info.project.name !== 'chromium',
    'El flujo administrativo se comprueba una vez en Chromium; WebKit cubre el sitio público.',
  )
  test.setTimeout(240_000)
  const owner = await fixtureCloud()
  await page.goto('/cloud')
  await page.getByLabel('Correo de plataforma', { exact: true }).fill(owner.email)
  await page.getByLabel('Contrasena de plataforma', { exact: true }).fill(owner.password)
  await page.getByRole('button', { name: 'Entrar a Nexora Cloud', exact: true }).click()
  await expect(
    page.getByRole('heading', { name: 'Bienvenido a Nexora Cloud', exact: true }),
  ).toBeVisible()
  const planName = `Comercial E2E ${crypto.randomUUID().slice(0, 6)}`
  const plan = await writeCloud<{ data: { id: number; public_id: string } }>(
    page,
    'POST',
    'plans',
    {
      operation_id: crypto.randomUUID(),
      revision: 0,
      reason: 'Plan comercial sintetico para pruebas',
      confirmed: true,
      name: planName,
      description: 'Datos ficticios de prueba; no oferta comercial real.',
      currency: 'COP',
      monthly_price: '99000.00',
      annual_price: '990000.00',
      trial_days: 0,
      branch_limit: 2,
      employee_limit: 5,
      terminal_limit: 2,
      branch_unlimited: false,
      employee_unlimited: false,
      terminal_unlimited: false,
      modules: ['pos', 'cash'],
      features: ['Solo prueba automatizada'],
      support_level: 'Prueba sintetica',
      display_order: 0,
    },
  )
  await writeCloud(page, 'POST', `plans/${plan.data.id}/state`, {
    operation_id: crypto.randomUUID(),
    revision: 1,
    state: 'active',
    visible: true,
    reason: 'Publicacion sintetica de prueba',
    confirmed: true,
  })
  await page.goto('/cloud/sitio-web')
  await expect(
    page.getByRole('heading', { name: 'Sitio web comercial', exact: true }),
  ).toBeVisible()
  await page.getByRole('button', { name: 'Contenido', exact: true }).click()
  const title = `Restaurante conectado ${crypto.randomUUID().slice(0, 6)}`
  await page.getByLabel('Título principal', { exact: true }).fill(title)
  const reason = page.getByLabel('Motivo del cambio del sitio', { exact: true })
  await reason.fill('Prueba de borrador y respuesta perdida')
  await page.getByRole('checkbox', { name: /Confirmo que revisé/ }).check()
  await page.route(
    '**/api/v1/cloud/website',
    async (route) => {
      if (route.request().method() !== 'POST') return route.continue()
      const r = await route.fetch()
      expect(r.ok()).toBe(true)
      await route.abort('failed')
    },
    { times: 1 },
  )
  await page.getByRole('button', { name: 'Guardar borrador', exact: true }).click()
  await expect(
    page.getByRole('button', { name: 'Reintentar operación', exact: true }),
  ).toBeVisible()
  await page.getByRole('button', { name: 'Reintentar operación', exact: true }).click()
  await expect(page.getByRole('status')).toContainText('Borrador guardado')
  const before = await page.request.get('/api/v1/public/website')
  expect((await before.json()).config.hero.title).not.toBe(title)
  await page.goto('/sitio/vista-previa')
  await expect(page.getByText('Vista previa privada', { exact: false })).toBeVisible()
  await expect(page.getByRole('heading', { level: 1, name: title, exact: true })).toBeVisible()
  await page.goto('/cloud/sitio-web')
  await page.getByRole('button', { name: 'Planes', exact: true }).click()
  await page.getByRole('checkbox', { name: planName, exact: true }).check()
  await page.getByLabel('Plan destacado', { exact: true }).selectOption({ label: planName })
  await page.getByRole('button', { name: 'SEO y legales', exact: true }).click()
  await page
    .getByLabel('Política de privacidad aprobada', { exact: true })
    .fill('PRUEBA AUTOMATIZADA. Texto sintetico, no documento legal de produccion.')
  await page
    .getByLabel('Tratamiento de datos aprobado', { exact: true })
    .fill('PRUEBA AUTOMATIZADA. Consentimiento sintetico para verificar el formulario.')
  await page
    .getByLabel('Términos y condiciones aprobados', { exact: true })
    .fill('PRUEBA AUTOMATIZADA. No constituye una oferta real.')
  await reason.fill('Textos sinteticos aprobados solo para E2E')
  await page.getByRole('checkbox', { name: /Confirmo que revisé/ }).check()
  await page.getByRole('button', { name: 'Guardar borrador', exact: true }).click()
  await expect(page.getByRole('status')).toContainText('Borrador guardado')
  await page.getByRole('button', { name: 'Publicar sitio', exact: true }).click()
  await expect(page.getByRole('status')).toContainText('Sitio publicado')
  const visitor = await context.browser()!.newContext()
  const web = await visitor.newPage()
  await web.goto('http://127.0.0.1:5199/')
  await expect(web.getByRole('heading', { level: 1, name: title, exact: true })).toBeVisible()
  const card = web
    .locator('.plan-grid article')
    .filter({ has: web.getByRole('heading', { name: planName, exact: true }) })
  await expect(card).toContainText('COP 99.000,00')
  await web.getByRole('button', { name: 'Anual', exact: true }).click()
  await expect(card).toContainText('COP 990.000,00')
  await web.setViewportSize({ width: 390, height: 844 })
  expect(await web.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true)
  await web.setViewportSize({ width: 1440, height: 1000 })
  const html = await web.request.get('http://127.0.0.1:8011/comercial')
  expect(html.ok()).toBe(true)
  expect(await html.text()).toContain(title)
  expect(html.headers()['x-robots-tag']).toBe('noindex, nofollow')
  await card.getByRole('link', { name: 'Solicitar información', exact: true }).click()
  const form = web.getByRole('form', { name: 'Solicitud de demostración' })
  await form.getByLabel('Nombre completo', { exact: true }).fill('Cliente comercial de prueba')
  await form
    .getByLabel('Nombre del establecimiento', { exact: true })
    .fill('Restaurante ficticio E2E')
  await form.getByLabel('Ciudad', { exact: true }).fill('Riohacha')
  await form.getByLabel('Departamento', { exact: true }).fill('La Guajira')
  await form
    .getByLabel('Correo electrónico', { exact: true })
    .fill(`commercial-${crypto.randomUUID()}@example.test`)
  await form.getByLabel('Teléfono o WhatsApp', { exact: true }).fill('3001234567')
  await form.getByRole('checkbox').check()
  await form.getByRole('button', { name: 'Solicitar demostración', exact: true }).click()
  await expect(web.getByRole('status')).toContainText('Ya tenemos tu solicitud')
  await page.goto('/cloud/prospectos')
  await expect(
    page.getByRole('heading', { name: 'Prospectos comerciales', exact: true }),
  ).toBeVisible()
  const row = page.getByRole('row').filter({ hasText: 'Restaurante ficticio E2E' }).first()
  await expect(row).toContainText('Cliente comercial de prueba')
  await row.getByRole('button', { name: 'Gestionar prospecto', exact: true }).click()
  await page.getByLabel('Nuevo estado del prospecto', { exact: true }).selectOption('qualified')
  await page
    .getByLabel('Motivo del seguimiento', { exact: true })
    .fill('Contacto de prueba calificado')
  await page.getByRole('dialog').getByRole('checkbox').check()
  await page.getByRole('button', { name: 'Confirmar seguimiento', exact: true }).click()
  await expect(row).toContainText('Calificado')
  await row.getByRole('button', { name: 'Historial del prospecto', exact: true }).click()
  await expect(page.getByRole('dialog')).toContainText('Contacto de prueba calificado')
  await expect(page.getByRole('dialog')).toContainText('Nuevo → Calificado')
  await page
    .getByRole('dialog')
    .getByRole('button', { name: /Cerrar/ })
    .click()
  await expect(
    row.getByRole('button', { name: 'Crear empresa desde prospecto', exact: true }),
  ).toBeVisible()
  await visitor.close()
})
