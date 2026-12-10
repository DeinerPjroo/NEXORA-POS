import { test, expect } from '@playwright/test'
import { spawnSync } from 'node:child_process'
import { resolve } from 'node:path'
import { fileURLToPath } from 'node:url'
import { randomBytes } from 'node:crypto'
import { fixtureWorkspace } from './helpers'
async function fixtureCloud() {
  const backend = fileURLToPath(new URL('../../backend/', import.meta.url))
  const email = `cloud-${crypto.randomUUID()}@example.test`
  const password = `Cloud-${crypto.randomUUID()}A1!`
  const result = spawnSync('php', [resolve(backend, '../scripts/create-e2e-cloud-user.php')], {
    cwd: backend,
    input: JSON.stringify({ name: 'Propietario Cloud', email, password, role: 'owner' }),
    encoding: 'utf8',
    windowsHide: true,
    env: {
      ...process.env,
      NEXORA_E2E_FIXTURE: '1',
      APP_ENV: 'testing',
      APP_DEBUG: 'false',
      APP_KEY: `base64:${randomBytes(32).toString('base64')}`,
      DB_CONNECTION: 'sqlite',
      DB_DATABASE: resolve(backend, 'database/e2e.sqlite'),
      DB_URL: '',
      SESSION_DRIVER: 'array',
      CACHE_STORE: 'array',
      MAIL_MAILER: 'array',
      QUEUE_CONNECTION: 'sync',
      BCRYPT_ROUNDS: '4',
    },
  })
  expect(result.status, result.stderr).toBe(0)
  return { email, password }
}
test('Cloud has an independent login, CSRF, audit and sessions without logging the restaurant out', async ({
  page,
}) => {
  test.setTimeout(120_000)
  const companyName = `Empresa Cloud ${crypto.randomUUID().slice(0, 8)}`
  await fixtureWorkspace(page, companyName)
  const user = await fixtureCloud()
  const restaurantRequests: string[] = []
  page.on('request', (r) => {
    if (r.url().endsWith('/api/v1/auth/me')) restaurantRequests.push(r.url())
  })
  await page.goto('/cloud')
  await expect(
    page.getByRole('heading', { name: 'Acceso de plataforma', exact: true }),
  ).toBeVisible()
  expect(restaurantRequests).toHaveLength(0)
  await page.getByLabel('Correo de plataforma', { exact: true }).fill(user.email)
  await page.getByLabel('Contrasena de plataforma', { exact: true }).fill(user.password)
  await page.getByRole('button', { name: 'Entrar a Nexora Cloud', exact: true }).click()
  await expect(
    page.getByRole('heading', { name: 'Bienvenido a Nexora Cloud', exact: true }),
  ).toBeVisible()
  await page.getByRole('link', { name: 'Empresas', exact: true }).click()
  await page.getByLabel('Buscar empresa', { exact: true }).fill(companyName)
  await page.getByRole('button', { name: 'Buscar empresas', exact: true }).click()
  const companies = page.getByRole('table', { name: 'Empresas de Nexora Cloud', exact: true })
  await expect(companies.getByRole('row')).toHaveCount(2)
  await page.getByRole('link', { name: `Ver ${companyName}`, exact: true }).click()
  await expect(page.getByRole('heading', { name: companyName, exact: true })).toBeVisible()
  await expect(
    page.getByRole('heading', { name: 'Administradores propietarios', exact: true }),
  ).toBeVisible()
  await page.getByRole('link', { name: 'Volver a empresas', exact: true }).click()
  await expect(page.getByLabel('Buscar empresa', { exact: true })).toHaveValue(companyName)
  await page.screenshot({ path: 'test-results/cloud-companies.png', fullPage: true })
  const cookie = (await page.context().cookies()).find((c) => c.name === 'nexora_cloud_session')!
  expect(cookie.httpOnly).toBe(true)
  expect(cookie.path).toBe('/api/v1/cloud')
  expect(cookie.sameSite).toBe('Strict')
  const forged = await page.request.post('/api/v1/cloud/logout', {
    data: {},
    headers: {
      Origin: 'https://example.invalid',
      'Sec-Fetch-Site': 'cross-site',
      Accept: 'application/json',
    },
  })
  expect(forged.status()).toBe(419)
  await page.getByRole('link', { name: 'Auditoria', exact: true }).click()
  await expect(page.getByRole('table', { name: 'Auditoria Cloud' })).toContainText(
    'cloud.auth.login',
  )
  await page.getByRole('link', { name: 'Sesiones', exact: true }).click()
  await expect(page.getByText('Este dispositivo', { exact: true })).toBeVisible()
  await page.screenshot({ path: 'test-results/cloud-sessions.png', fullPage: true })
  await page.getByRole('button', { name: 'Revocar sesion actual', exact: true }).click()
  await page.getByLabel('Motivo de revocacion', { exact: true }).fill('Cerrar este dispositivo')
  await page.getByRole('button', { name: 'Confirmar revocacion', exact: true }).click()
  await expect(
    page.getByRole('heading', { name: 'Acceso de plataforma', exact: true }),
  ).toBeVisible()
  await page.goto('/inicio')
  await expect(page.getByRole('button', { name: 'Bloquear pantalla', exact: true })).toBeVisible()
  await page.goto('/cloud')
  await expect(
    page.getByRole('heading', { name: 'Acceso de plataforma', exact: true }),
  ).toBeVisible()
  await page.setViewportSize({ width: 390, height: 844 })
  await expect
    .poll(() => page.evaluate(() => document.documentElement.scrollWidth <= innerWidth))
    .toBe(true)
})
