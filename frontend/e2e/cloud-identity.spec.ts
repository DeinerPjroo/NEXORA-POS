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
  await page.getByRole('button', { name: 'Nueva empresa', exact: true }).click()
  const create = page.getByRole('dialog', { name: 'Nueva empresa', exact: true })
  const createdName = `Alta Cloud ${crypto.randomUUID().slice(0, 8)}`
  await create.getByLabel('Nombre de empresa', { exact: true }).fill(createdName)
  await create.getByLabel('Moneda inicial', { exact: true }).selectOption('USD')
  await create.getByLabel('Zona horaria inicial', { exact: true }).fill('UTC')
  await create.getByLabel('Primera sucursal', { exact: true }).fill('Principal')
  await create.getByLabel('Nombre del propietario', { exact: true }).fill('Propietario nuevo')
  await create
    .getByLabel('Correo del propietario', { exact: true })
    .fill(`owner-${crypto.randomUUID()}@example.test`)
  await create.getByLabel('Contrasena inicial', { exact: true }).fill('InicialSegura123!')
  await create.getByLabel('Repetir contrasena inicial', { exact: true }).fill('InicialSegura123!')
  await create.getByLabel('Motivo del alta', { exact: true }).fill('Alta autorizada de prueba')
  await create.getByRole('checkbox').check()
  await page.screenshot({ path: 'test-results/cloud-company-create.png', fullPage: true })
  const attempts: unknown[] = []
  await page.route('**/api/v1/cloud/companies', async (route) => {
    if (route.request().method() !== 'POST') return route.continue()
    attempts.push(route.request().postDataJSON())
    const response = await route.fetch()
    if (attempts.length === 1) {
      await response.dispose()
      return route.abort('failed')
    }
    await route.fulfill({ response })
  })
  await create.getByRole('button', { name: 'Crear empresa', exact: true }).click()
  await expect(create.getByRole('button', { name: 'Reintentar alta', exact: true })).toBeVisible()
  await expect(create.getByLabel('Nombre de empresa', { exact: true })).toBeDisabled()
  await create.getByRole('button', { name: 'Reintentar alta', exact: true }).click()
  await expect.poll(() => attempts.length).toBe(2)
  expect(attempts[1]).toEqual(attempts[0])
  await expect(page.getByRole('heading', { name: createdName, exact: true })).toBeVisible()
  await expect(
    page.getByRole('heading', { name: 'Administradores propietarios', exact: true }),
  ).toBeVisible()
  await page.getByRole('button', { name: 'Editar empresa', exact: true }).click()
  const edit = page.getByRole('dialog', { name: 'Editar empresa', exact: true })
  await edit.getByLabel('Nombre de empresa', { exact: true }).fill(`${createdName} renovada`)
  await edit.getByLabel('Tipo de negocio', { exact: true }).selectOption('pizzeria')
  await edit.getByLabel('Motivo del cambio', { exact: true }).fill('Actualizacion autorizada')
  await edit.getByRole('checkbox').check()
  await page.screenshot({ path: 'test-results/cloud-company-edit.png', fullPage: true })
  await edit.getByRole('button', { name: 'Guardar cambios', exact: true }).click()
  await expect(
    page.getByRole('heading', { name: `${createdName} renovada`, exact: true }),
  ).toBeVisible()
  await expect(page.getByText('Tipo: pizzeria', { exact: true })).toBeVisible()
  await page.getByRole('button', { name: 'Historial de empresa', exact: true }).click()
  const history = page.getByRole('table', { name: 'Historial de empresa', exact: true })
  await expect(history).toContainText('Actualizacion autorizada')
  await expect(history).toContainText(`${createdName} renovada`)
  await expect(history).toContainText('Alta autorizada de prueba')
  await page.getByRole('button', { name: 'Suspender empresa', exact: true }).click()
  const access = page.getByRole('dialog', { name: 'Acceso comercial', exact: true })
  await access.getByLabel('Motivo del cambio', { exact: true }).fill('Suspension manual de prueba')
  await access.getByRole('checkbox').check()
  await access.getByRole('button', { name: 'Confirmar acceso', exact: true }).click()
  await expect(page.getByText('Suspendida \u00b7 solo consulta', { exact: true })).toBeVisible()
  await page.screenshot({ path: 'test-results/cloud-company-suspended.png', fullPage: true })
  await page.getByRole('button', { name: 'Reactivar empresa', exact: true }).click()
  await access
    .getByLabel('Motivo del cambio', { exact: true })
    .fill('Reactivacion manual de prueba')
  await access.getByRole('checkbox').check()
  await access.getByRole('button', { name: 'Confirmar acceso', exact: true }).click()
  await expect(page.getByText('Habilitado', { exact: true })).toBeVisible()
  await page.getByRole('button', { name: 'Editar perfil comercial', exact: true }).click()
  const profile = page.getByRole('dialog', { name: 'Perfil comercial', exact: true })
  await profile.getByLabel('Razon social', { exact: true }).fill('Empresa comercial declarada')
  await profile.getByLabel('Tipo de identificacion', { exact: true }).fill('NIT')
  await profile.getByLabel('Identificacion tributaria', { exact: true }).fill('001234-5')
  await profile.getByLabel('Contacto comercial', { exact: true }).fill('Contacto de prueba')
  await profile.getByLabel('Correo de contacto', { exact: true }).fill('contacto@example.test')
  await profile.getByLabel('Telefono de contacto', { exact: true }).fill('3000000000')
  await profile.getByLabel('Direccion comercial', { exact: true }).fill('Calle de prueba')
  await profile.getByLabel('Ciudad', { exact: true }).fill('Riohacha')
  await profile
    .getByLabel('Administrador principal', { exact: true })
    .selectOption({ label: 'Propietario nuevo' })
  await profile
    .getByLabel('Motivo del cambio', { exact: true })
    .fill('Actualizacion del perfil comercial')
  await profile.getByRole('checkbox').check()
  await page.screenshot({ path: 'test-results/cloud-company-profile.png', fullPage: true })
  await profile.getByRole('button', { name: 'Guardar cambios', exact: true }).click()
  await expect(page.getByText('Empresa comercial declarada', { exact: true })).toBeVisible()
  await expect(
    page.getByText('Administrador principal: Propietario nuevo', { exact: true }),
  ).toBeVisible()
  await page.getByRole('button', { name: 'Actualizar historial', exact: true }).click()
  await expect(history).toContainText('Perfil comercial')
  await expect(history).toContainText('001234-5')
  await page.getByRole('button', { name: 'Nueva sucursal', exact: true }).click()
  const newBranch = page.getByRole('dialog', { name: 'Nueva sucursal', exact: true })
  await newBranch.getByLabel('Nombre de sucursal', { exact: true }).fill('Sucursal Norte Cloud')
  await newBranch.getByLabel('Codigo de sucursal', { exact: true }).fill('norte')
  await newBranch.getByLabel('Direccion', { exact: true }).fill('Calle Norte')
  await newBranch.getByLabel('Ciudad', { exact: true }).fill('Riohacha')
  await newBranch.getByLabel('Telefono', { exact: true }).fill('3000000000')
  await newBranch
    .getByLabel('Motivo del cambio', { exact: true })
    .fill('Alta de sucursal autorizada')
  await newBranch.getByRole('checkbox').check()
  await newBranch.getByRole('button', { name: 'Guardar sucursal', exact: true }).click()
  await expect(page.getByText('Sucursal Norte Cloud', { exact: true })).toBeVisible()
  await page.getByRole('button', { name: 'Editar Sucursal Norte Cloud', exact: true }).click()
  const editBranch = page.getByRole('dialog', { name: 'Editar sucursal', exact: true })
  await editBranch.getByLabel('Nombre de sucursal', { exact: true }).fill('Sucursal Norte renovada')
  await editBranch
    .getByLabel('Motivo del cambio', { exact: true })
    .fill('Actualizar nombre de sucursal')
  await editBranch.getByRole('checkbox').check()
  await page.screenshot({ path: 'test-results/cloud-branch-editor.png', fullPage: true })
  await editBranch.getByRole('button', { name: 'Guardar sucursal', exact: true }).click()
  await expect(page.getByText('Sucursal Norte renovada', { exact: true })).toBeVisible()
  await page.getByRole('button', { name: 'Actualizar historial', exact: true }).click()
  await expect(history).toContainText('Actualizar nombre de sucursal')
  await page
    .getByRole('button', { name: 'Desactivar Sucursal Norte renovada', exact: true })
    .click()
  const branchState = page.getByRole('dialog', { name: 'Desactivar sucursal', exact: true })
  await branchState
    .getByLabel('Motivo del cambio', { exact: true })
    .fill('Desactivar sucursal sin pendientes')
  await branchState.getByRole('checkbox').check()
  await branchState.getByRole('button', { name: 'Confirmar estado', exact: true }).click()
  await expect(
    page.getByRole('button', { name: 'Activar Sucursal Norte renovada', exact: true }),
  ).toBeVisible()
  await page.screenshot({ path: 'test-results/cloud-branch-inactive.png', fullPage: true })
  await page.getByRole('button', { name: 'Activar Sucursal Norte renovada', exact: true }).click()
  const reactivateBranch = page.getByRole('dialog', { name: 'Activar sucursal', exact: true })
  await reactivateBranch
    .getByLabel('Motivo del cambio', { exact: true })
    .fill('Activar sucursal autorizada')
  await reactivateBranch.getByRole('checkbox').check()
  await reactivateBranch.getByRole('button', { name: 'Confirmar estado', exact: true }).click()
  await expect(
    page.getByRole('button', { name: 'Desactivar Sucursal Norte renovada', exact: true }),
  ).toBeVisible()
  await page.getByRole('button', { name: 'Resumen y configuracion', exact: true }).click()
  const overview = page.getByRole('table', { name: 'Resumen empresarial', exact: true })
  await expect(
    overview.getByRole('row').filter({ hasText: 'Sucursales registradas' }),
  ).toContainText('2')
  await expect(overview.getByRole('row').filter({ hasText: 'Cuentas registradas' })).toContainText(
    '1',
  )
  await expect(page.getByText('Moneda: USD', { exact: true }).last()).toBeVisible()
  await expect(page.getByText('Zona horaria: UTC', { exact: true })).toBeVisible()
  await expect(
    page.getByText('Administrador principal activo designado: Si', { exact: true }),
  ).toBeVisible()
  await page.screenshot({ path: 'test-results/cloud-company-overview.png', fullPage: true })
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
    'cloud.branch.state',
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
