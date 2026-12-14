import {
  CaptureDeviceMobilePage,
  CaptureDevicePairPage,
} from './features/sales/CaptureDeviceMobilePage'
import { CaptureMobilePage } from './features/sales/CaptureMobilePage'
import './features/sales/capture.css'
import { CloudApplication } from './features/cloud/CloudApplication'
import React from 'react'
import ReactDOM from 'react-dom/client'
import { BrowserRouter, Navigate, useLocation } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import App from './App'
import { ApiError } from './lib/api'
import { ToastProvider } from './components/ui'
import { SessionProvider } from './features/auth/SessionProvider'
import './styles.css'

const client = new QueryClient({
  defaultOptions: {
    queries: {
      retry: (count, error) => count < 1 && (!(error instanceof ApiError) || error.status >= 500),
      refetchOnWindowFocus: true,
      staleTime: 15_000,
    },
  },
})
function ApplicationRoot() {
  const { pathname } = useLocation()
  if (pathname === '/capture/device') return <Navigate to="/captura-vinculada" replace />
  if (pathname.startsWith('/vincular-captura/')) return <CaptureDevicePairPage />
  if (pathname === '/captura-vinculada') return <CaptureDeviceMobilePage />
  if (pathname.startsWith('/capturar/')) return <CaptureMobilePage />
  if (pathname === '/cloud' || pathname.startsWith('/cloud/')) return <CloudApplication />
  return (
    <SessionProvider>
      <App />
    </SessionProvider>
  )
}
ReactDOM.createRoot(document.getElementById('root')!).render(
  <React.StrictMode>
    <QueryClientProvider client={client}>
      <BrowserRouter>
        <ToastProvider>
          <ApplicationRoot />
        </ToastProvider>
      </BrowserRouter>
    </QueryClientProvider>
  </React.StrictMode>,
)
