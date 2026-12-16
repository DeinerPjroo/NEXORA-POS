import {
  CaptureDeviceMobilePage,
  CaptureDevicePairPage,
} from './features/sales/CaptureDeviceMobilePage'
import { CaptureMobilePage } from './features/sales/CaptureMobilePage'
import './features/sales/capture.css'
import React from 'react'
import ReactDOM from 'react-dom/client'
import { BrowserRouter, Navigate, useLocation } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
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
const App = React.lazy(() => import('./App'))
const CloudApplication = React.lazy(() =>
  import('./features/cloud/CloudApplication').then((m) => ({ default: m.CloudApplication })),
)
const PublicSite = React.lazy(() => import('./features/public/PublicSite'))
function ApplicationRoot() {
  const { pathname } = useLocation()
  if (
    [
      '/',
      '/sitio',
      '/comercial',
      '/planes',
      '/explorar',
      '/demostracion',
      '/sitio/vista-previa',
      '/legal/privacidad',
      '/legal/terminos',
      '/legal/tratamiento',
    ].includes(pathname)
  )
    return (
      <React.Suspense fallback={<main>Cargando NEXORA POS...</main>}>
        <PublicSite />
      </React.Suspense>
    )
  if (pathname === '/capture/device') return <Navigate to="/captura-vinculada" replace />
  if (pathname.startsWith('/vincular-captura/')) return <CaptureDevicePairPage />
  if (pathname === '/captura-vinculada') return <CaptureDeviceMobilePage />
  if (pathname.startsWith('/capturar/')) return <CaptureMobilePage />
  if (pathname === '/cloud' || pathname.startsWith('/cloud/'))
    return (
      <React.Suspense fallback={<main>Cargando Nexora Cloud...</main>}>
        <CloudApplication />
      </React.Suspense>
    )
  return (
    <SessionProvider>
      <React.Suspense fallback={<main>Cargando NEXORA POS...</main>}>
        <App />
      </React.Suspense>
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
