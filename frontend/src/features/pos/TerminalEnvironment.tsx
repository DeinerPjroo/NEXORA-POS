import { PaymentNotifications } from '../sales/PaymentNotifications'
import {
  Armchair,
  Monitor,
  ClipboardList,
  ShoppingBag,
  Truck,
  Wallet,
  ChefHat,
  CalendarDays,
  LockKeyhole,
  LogOut,
  Maximize,
  Settings2,
  UserRound,
} from 'lucide-react'
import { createContext, useContext, useEffect, useState } from 'react'
import type { ReactNode } from 'react'
import { Link, useLocation } from 'react-router-dom'
import { useCan, useSession } from '../auth/SessionProvider'
import { adminPath, terminalPath } from '../auth/home'
import { CommercialRightsNotice } from '../auth/CommercialRightsNotice'
import { posPermissions } from './pos-permissions'
import './environment.css'

const TerminalGuard = createContext<React.Dispatch<
  React.SetStateAction<{ navigation: boolean; controls: boolean }>
> | null>(null)
const TerminalOrders = createContext<React.Dispatch<
  React.SetStateAction<(() => void) | null>
> | null>(null)
export function useTerminalOrders(open: (() => void) | null) {
  const register = useContext(TerminalOrders)
  useEffect(() => {
    register?.(() => open)
    return () => register?.(null)
  }, [register, open])
}
export function useTerminalGuard(navigation: boolean, controls: boolean) {
  const setGuard = useContext(TerminalGuard)
  useEffect(() => {
    setGuard?.({ navigation, controls })
    return () => setGuard?.({ navigation: false, controls: false })
  }, [setGuard, navigation, controls])
}

export function isTerminalRoute(path: string) {
  return (
    /^\/(terminal|pos|pedidos|caja)(\/|$)/.test(path) ||
    /^\/salones\/(atenciones|reservas)(\/|$)/.test(path) ||
    /^\/ventas\/\d+(\/|$)/.test(path)
  )
}

export function TerminalEnvironment({
  children,
  onLock,
  onLogout,
}: {
  children: ReactNode
  onLock: () => void
  onLogout: () => void
}) {
  const { session } = useSession()
  const can = useCan()
  const { pathname } = useLocation()
  const isKitchen = pathname === '/terminal/cocina'
  const admin = session ? adminPath(session) : null
  const home = session ? terminalPath(session) : '/ingresar'
  const [guard, setGuard] = useState({ navigation: false, controls: false })
  const [openOrders, setOpenOrders] = useState<(() => void) | null>(null)
  const ordersPath = pathname.startsWith('/terminal/domicilios')
    ? '/pedidos?canal=delivery'
    : pathname === '/terminal/recogidas'
      ? '/pedidos?canal=takeaway'
      : pathname === '/terminal/mesas' || pathname.startsWith('/pos')
        ? '/pedidos?canal=dine_in'
        : '/pedidos'
  useEffect(() => {
    document.body.classList.add('terminal-active')
    return () => document.body.classList.remove('terminal-active')
  }, [])
  const links = [
    { to: '/terminal/mesas', label: 'Mesas', icon: Armchair, permission: 'dining.view' },
    { to: '/pos', label: 'Terminal POS', icon: Monitor, permission: 'sales.collect' },
    { to: '/pedidos', label: 'Pedidos', icon: ClipboardList, permission: 'orders.view' },
    {
      to: '/terminal/recogidas',
      label: 'Para llevar',
      icon: ShoppingBag,
      permission: 'orders.view',
    },
    { to: '/terminal/domicilios', label: 'Domicilios', icon: Truck, permission: 'orders.view' },
    { to: '/caja', label: 'Caja rápida', icon: Wallet, permission: 'cash.view' },
    { to: '/terminal/cocina', label: 'Cocina', icon: ChefHat, permission: 'kitchen.view' },
    {
      to: '/salones/reservas',
      label: 'Reservas',
      icon: CalendarDays,
      permission: 'dining.reserve',
    },
  ]
  const navigationProps = {
    'aria-disabled': guard.navigation || undefined,
    tabIndex: guard.navigation ? -1 : undefined,
    onClick: (event: React.MouseEvent) => {
      if (guard.navigation) event.preventDefault()
    },
  }
  return (
    <TerminalGuard.Provider value={setGuard}>
      <TerminalOrders.Provider value={setOpenOrders}>
        <section
          className="terminal-environment"
          data-environment="terminal"
          data-screen={
            isKitchen
              ? 'kitchen'
              : pathname.includes('cobrar')
                ? 'payment'
                : pathname.includes('mesas')
                  ? 'tables'
                  : 'operation'
          }
        >
          <header className="terminal-header" inert={guard.controls}>
            <Link to={home} {...navigationProps} className="terminal-brand">
              NEXORA <span>{isKitchen ? 'KITCHEN' : 'TERMINAL'}</span>
            </Link>
            <nav aria-label="Navegación operativa">
              {links
                .filter(
                  (link) =>
                    can(link.permission) &&
                    (link.to !== '/pos' ||
                      (posPermissions.every(can) && can('dining.view') && can('dining.operate'))) &&
                    (link.to !== '/terminal/domicilios' ||
                      can('orders.manage') ||
                      can('deliveries.operate')),
                )
                .map((link) => (
                  <Link
                    key={link.to}
                    to={link.to === '/pedidos' ? ordersPath : link.to}
                    {...navigationProps}
                    onClick={(event) => {
                      navigationProps.onClick(event)
                      if (!event.defaultPrevented && link.to === '/pedidos' && openOrders) {
                        event.preventDefault()
                        openOrders()
                      }
                    }}
                    title={
                      guard.navigation
                        ? 'Guarda o envía el pedido antes de cambiar de sección'
                        : undefined
                    }
                    aria-current={
                      pathname === link.to ||
                      (link.to === '/pedidos' && pathname.startsWith('/pedidos/')) ||
                      (link.to === '/caja' && pathname.startsWith('/caja/')) ||
                      (link.to === '/pos' && pathname.startsWith('/pos/')) ||
                      (link.to === '/terminal/domicilios' &&
                        pathname.startsWith('/terminal/domicilios/'))
                        ? 'page'
                        : undefined
                    }
                  >
                    <link.icon size={17} aria-hidden="true" />
                    <span>{link.label}</span>
                  </Link>
                ))}
            </nav>
            <CommercialRightsNotice compact />
            {(can('payments.verification.view') || can('payments.verification.request')) && (
              <PaymentNotifications
                disabled={guard.navigation || guard.controls || pathname.endsWith('/cobrar')}
              />
            )}
            <span className="terminal-operator" title={session?.user.name}>
              <UserRound size={16} aria-hidden="true" />
              <span>{session?.user.name}</span>
            </span>
            <button type="button" aria-label="Bloquear pantalla" onClick={onLock}>
              <LockKeyhole size={17} aria-hidden="true" />
              <span>Bloquear</span>
            </button>
            <button
              type="button"
              aria-label="Cerrar sesión"
              disabled={guard.navigation}
              onClick={onLogout}
            >
              <LogOut size={17} aria-hidden="true" />
              <span>Salir</span>
            </button>
            <button
              type="button"
              aria-label="Pantalla completa"
              onClick={() => {
                const action = document.fullscreenElement
                  ? document.exitFullscreen()
                  : document.documentElement.requestFullscreen()
                void action.catch(() => {})
              }}
            >
              <Maximize size={18} aria-hidden="true" />
            </button>
            {admin && (
              <Link to={admin} {...navigationProps}>
                <Settings2 size={16} aria-hidden="true" />
                <span>Admin</span>
              </Link>
            )}
          </header>
          <div className="terminal-content">{children}</div>
          <footer className="terminal-footer">
            <span>Nexora POS · El futuro de tu restaurante.</span>
            <span>Operación de restaurante</span>
          </footer>
        </section>
      </TerminalOrders.Provider>
    </TerminalGuard.Provider>
  )
}
