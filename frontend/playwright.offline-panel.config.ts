import { defineConfig, devices } from '@playwright/test'
export default defineConfig({
  testDir: './e2e',
  testMatch: 'offline-license-panel.spec.ts',
  workers: 1,
  timeout: 45000,
  reporter: 'list',
  outputDir: `../.runtime/b4-panel-browser-${Date.now()}`,
  use: {
    baseURL: 'http://127.0.0.1:5298',
    ...devices['Desktop Chrome'],
    trace: 'retain-on-failure',
  },
  webServer: {
    command: 'node node_modules/vite/bin/vite.js --host 127.0.0.1 --port 5298 --strictPort',
    url: 'http://127.0.0.1:5298',
    reuseExistingServer: false,
    timeout: 30000,
  },
})
