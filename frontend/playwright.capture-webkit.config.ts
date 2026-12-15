import { defineConfig, devices } from '@playwright/test'
import base from './playwright.config'

// Preserve cookies and multipart bytes through real HTTP, not WebKit request interception.
process.env.NEXORA_E2E_REAL_PHONE_HTTP = '1'
process.env.NEXORA_E2E_PHONE_HTTP = '1'
const servers = Array.isArray(base.webServer)
  ? base.webServer
  : base.webServer
    ? [base.webServer]
    : []
export default defineConfig({
  ...base,
  projects: [{ name: 'webkit', use: { ...devices['Desktop Safari'] } }],
  webServer: [
    ...servers,
    {
      command: 'node ../scripts/start-e2e-capture-proxy.mjs',
      url: 'http://192.168.1.4:5197/__nexora_e2e_capture',
      reuseExistingServer: false,
      timeout: 15000,
      env: { NEXORA_E2E_CAPTURE_PROXY: '1' },
    },
  ],
})
