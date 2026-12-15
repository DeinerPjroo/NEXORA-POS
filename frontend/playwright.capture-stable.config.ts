import { defineConfig } from '@playwright/test'
import base from './playwright.config'
process.env.NEXORA_E2E_STABLE_CAPTURE = '1'
const servers = Array.isArray(base.webServer)
  ? base.webServer
  : base.webServer
    ? [base.webServer]
    : []
export default defineConfig({
  ...base,
  webServer: [
    servers[0],
    {
      command:
        'node ../scripts/start-capture-preview.mjs --host 127.0.0.1 --port 5199 --strictPort',
      url: 'http://127.0.0.1:5199/__nexora_dev',
      reuseExistingServer: false,
      timeout: 60000,
      env: { NEXORA_CAPTURE_SERVER: '1', NEXORA_API_URL: 'http://127.0.0.1:8011' },
    },
  ],
})
