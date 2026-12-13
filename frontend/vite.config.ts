import { defineConfig } from 'vite'
import react from '@vitejs/plugin-react'
import tailwindcss from '@tailwindcss/vite'
import { fileURLToPath } from 'node:url'

export default defineConfig({
  cacheDir:
    process.env.NEXORA_CAPTURE_SERVER === '1'
      ? 'node_modules/.vite-capture'
      : process.env.NEXORA_API_URL === 'http://127.0.0.1:8011'
        ? 'node_modules/.vite-e2e'
        : 'node_modules/.vite-dev',
  plugins: [
    react(),
    tailwindcss(),
    {
      name: 'nexora-dev-identity',
      configureServer(server) {
        server.middlewares.use((request, response, next) => {
          if (request.url?.split('?')[0] !== '/__nexora_dev') return next()
          response.setHeader('Content-Type', 'application/json')
          response.setHeader('Cache-Control', 'no-store')
          response.end(
            JSON.stringify({
              application: 'nexora-pos',
              kind: 'vite-development',
              capture: process.env.NEXORA_CAPTURE_SERVER === '1',
            }),
          )
        })
      },
    },
  ],
  server: {
    fs:
      process.env.NEXORA_CAPTURE_SERVER === '1'
        ? {
            strict: true,
            allow: [fileURLToPath(new URL('.', import.meta.url))],
            deny: [
              '.env',
              '.env.*',
              '*.{crt,pem}',
              '**/.git/**',
              '**/.runtime/**',
              '**/backend/**',
              '**/e2e/**',
              '**/test-results/**',
              '**/playwright-report/**',
            ],
          }
        : undefined,
    port: 5174,
    strictPort: true,
    proxy: {
      '/api': {
        target: process.env.NEXORA_API_URL ?? 'http://127.0.0.1:8001',
        changeOrigin: false,
      },
      '/sanctum': {
        target: process.env.NEXORA_API_URL ?? 'http://127.0.0.1:8001',
        changeOrigin: false,
      },
    },
  },
})
