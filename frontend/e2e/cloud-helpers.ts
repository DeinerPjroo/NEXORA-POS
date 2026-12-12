import { expect, type Page } from '@playwright/test'
import { spawnSync } from 'node:child_process'
import { resolve } from 'node:path'
import { fileURLToPath } from 'node:url'
import { randomBytes } from 'node:crypto'
export async function fixtureCloud(expiredCompanyId?: number) {
  const backend = fileURLToPath(new URL('../../backend/', import.meta.url))
  const email = `cloud-${crypto.randomUUID()}@example.test`
  const password = `Cloud-${crypto.randomUUID()}A1!`
  const result = spawnSync('php', [resolve(backend, '../scripts/create-e2e-cloud-user.php')], {
    cwd: backend,
    input: JSON.stringify({
      name: 'Propietario Cloud',
      email,
      password,
      role: 'owner',
      ...(expiredCompanyId ? { expired_subscription_for_company_id: expiredCompanyId } : {}),
    }),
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

export async function writeCloud<T>(
  page: Page,
  method: 'POST' | 'PUT',
  path: string,
  body: unknown,
): Promise<T> {
  await page.request.get('/api/v1/cloud/csrf')
  const cookie = (await page.context().cookies()).find((c) => c.name === 'NEXORA-CLOUD-XSRF')!
  const response = await page.request.fetch(`/api/v1/cloud/${path}`, {
    method,
    data: body,
    headers: {
      Origin: 'http://127.0.0.1:5199',
      Accept: 'application/json',
      'X-XSRF-TOKEN': decodeURIComponent(cookie.value),
    },
  })
  expect(response.ok(), await response.text()).toBe(true)
  return response.json()
}
