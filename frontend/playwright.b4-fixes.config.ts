import { defineConfig } from '@playwright/test'
import { resolve } from 'node:path'

// Directed frontend contracts only. No Laravel/SQL server or real fixture.
export default defineConfig({
  testDir: './e2e',
  testMatch: 'offline-history-fixes.spec.ts',
  workers: 1,
  timeout: 60_000,
  expect: { timeout: 15_000 },
  reporter: 'list',
  outputDir: `../.runtime/b4-final-20261226/ui-directed-${Date.now()}`,
  use: {
    browserName: 'firefox',
    baseURL: 'http://127.0.0.1:5199',
    launchOptions: {
      executablePath: resolve('../.runtime/b4-final-20261226/browser/firefox/firefox.exe'),
    },
    trace: process.env.NEXORA_B4_TRACE === '1' ? 'retain-on-failure' : 'off',
    screenshot: 'only-on-failure',
  },
  webServer: {
    command: 'node node_modules/vite/bin/vite.js --host 127.0.0.1 --port 5199 --strictPort',
    url: 'http://127.0.0.1:5199',
    reuseExistingServer: false,
    env: { NEXORA_API_URL: 'http://127.0.0.1:1' },
  },
})
