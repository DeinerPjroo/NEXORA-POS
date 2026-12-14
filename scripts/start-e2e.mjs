import { randomBytes } from 'node:crypto'
import { closeSync, existsSync, openSync } from 'node:fs'
import { dirname, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'
import { spawn, spawnSync } from 'node:child_process'

// Nunca lee ni modifica credenciales .env. Solo usa la base SQLite dedicada de E2E.
const root = resolve(dirname(fileURLToPath(import.meta.url)), '..')
const cwd = resolve(root, 'backend')
const database = resolve(cwd, 'database/e2e.sqlite')
if (!existsSync(database)) closeSync(openSync(database, 'wx'))
const env = {
  ...process.env, APP_ENV: 'local', APP_DEBUG: 'false', APP_KEY: `base64:${randomBytes(32).toString('base64')}`,
  APP_URL: 'http://127.0.0.1:8011', FRONTEND_URL: 'http://127.0.0.1:5199',
  DB_CONNECTION: 'sqlite', DB_DATABASE: database, DB_URL: '', SESSION_DRIVER: 'database', CACHE_STORE: 'database',
  SANCTUM_STATEFUL_DOMAINS: '127.0.0.1:5199,127.0.0.1:8011,192.168.1.4:5197', SESSION_SECURE_COOKIE: 'false',
  SESSION_DOMAIN: 'null', MAIL_MAILER: 'log', QUEUE_CONNECTION: 'sync', BCRYPT_ROUNDS: '4',
  NEXORA_CAPTURE_URL: 'http://192.168.1.4:5198',
  PAYMENT_EVIDENCE_ROOT: resolve(root, '.runtime/e2e-payment-evidence'),
  CATALOG_MEDIA_ROOT: resolve(root, '.runtime/e2e-catalog'),
  CACHE_PREFIX: `nexora-e2e-${randomBytes(8).toString('hex')}-`,
  ...(process.env.NEXORA_E2E_REVERB === '1' ? {
    BROADCAST_CONNECTION: 'reverb', REVERB_APP_ID: 'nexora-e2e', REVERB_APP_KEY: 'nexora-e2e-key',
    REVERB_APP_SECRET: 'nexora-e2e-test-only-secret', REVERB_HOST: '127.0.0.1', REVERB_PORT: '8086',
    REVERB_SCHEME: 'http', REVERB_SERVER_HOST: '127.0.0.1', REVERB_SERVER_PORT: '8086',
    REVERB_ALLOWED_ORIGINS: '127.0.0.1,192.168.1.4',
  } : { BROADCAST_CONNECTION: 'null' }),
}
const migrate = spawnSync('php', ['artisan', 'migrate', '--seed', '--force', '--no-interaction'], { cwd, env, stdio: 'inherit', windowsHide: true })
if (migrate.status !== 0) process.exit(migrate.status ?? 1)
const server = spawn('php', ['artisan', 'serve', '--host=127.0.0.1', '--port=8011', '--no-reload'], { cwd, env, stdio: 'inherit', windowsHide: true })
const reverb = process.env.NEXORA_E2E_REVERB === '1'
  ? spawn('php', ['artisan', 'reverb:start'], { cwd, env, stdio: 'inherit', windowsHide: true }) : null
server.on('exit', (code) => process.exit(code ?? 0))
for (const signal of ['SIGINT', 'SIGTERM']) process.on(signal, () => { reverb?.kill(); server.kill() })
process.on('exit', () => reverb?.kill())
