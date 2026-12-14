import { useEffect, useRef, useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { Link } from 'react-router-dom'
import { Bell } from 'lucide-react'
import { api } from '../../lib/api'
import { ErrorNotice, Modal } from '../../components/ui'
import { useCan, useSession } from '../auth/SessionProvider'
import { useOperationContext } from '../operations/OperationalBranchPicker'
import { useOperationalRealtime } from '../operations/useOperationalRealtime'
import { formatMoney } from '../../lib/money'
import type { PaymentVerification } from './PaymentVerifications'

type Update = {
  id: number
  request_id: number
  order_id: number
  action: string
  created_at: string
}
type Feed = { data: Update[]; cursor: number; has_more: boolean; pending_count: number }
const labels: Record<string, string> = {
  requested: 'Solicitud pendiente',
  created: 'Solicitud pendiente',
  approved: 'Pago aprobado',
  rejected: 'Pago rechazado',
  cancelled: 'Solicitud cancelada',
}
export function PaymentNotifications({ disabled }: { disabled: boolean }) {
  const { session, screenBlocked } = useSession()
  const can = useCan()
  const context = useOperationContext()
  const [branch, setBranch] = useState('')
  const [open, setOpen] = useState(false)
  const scope = `${session?.company.id}:${session?.user.id}:${session?.permissions.slice().sort().join(',')}`
  const selected = branch || String(context.data?.branches[0]?.id ?? '')
  return selected ? (
    <NotificationBranch
      key={`${scope}:${selected}`}
      scope={scope}
      branch={selected}
      open={open}
      setOpen={setOpen}
      branches={context.data?.branches ?? []}
      onBranch={setBranch}
      disabled={disabled}
      blocked={screenBlocked}
      canCollect={can('sales.collect') && can('orders.view')}
    />
  ) : null
}
function NotificationBranch({
  scope,
  branch,
  open,
  setOpen,
  branches,
  onBranch,
  disabled,
  blocked,
  canCollect,
}: {
  scope: string
  branch: string
  open: boolean
  setOpen: (value: boolean) => void
  branches: { id: number; name: string }[]
  onBranch: (branch: string) => void
  disabled: boolean
  blocked: boolean
  canCollect: boolean
}) {
  const [page, setPage] = useState(1)
  const [status, setStatus] = useState('pending')
  const [cursor, setCursor] = useState<number | undefined>()
  const [updates, setUpdates] = useState<Update[]>([])
  const [unread, setUnread] = useState(0)
  const processed = useRef(0)
  useOperationalRealtime(branch, blocked || disabled, 'payments')
  const feed = useQuery({
    queryKey: ['payment-updates', scope, branch, cursor],
    queryFn: ({ signal }) =>
      api<Feed>(
        `payment-verifications/updates?branch_id=${branch}${cursor === undefined ? '' : `&cursor=${cursor}`}`,
        { signal },
      ),
    enabled: !blocked && !disabled,
    staleTime: 0,
    gcTime: 0,
    refetchInterval: blocked || disabled ? false : 5000,
  })
  useEffect(() => {
    if (!feed.data) return
    const data = feed.data
    const fresh = data.data.filter((item) => item.id > processed.current)
    if (fresh.length) {
      setUpdates((previous) => [...fresh.slice().reverse(), ...previous].slice(0, 20))
      setUnread((previous) => previous + fresh.length)
    }
    processed.current = Math.max(processed.current, data.cursor)
    setCursor(data.cursor)
  }, [feed.data])
  const pending = useQuery({
    queryKey: ['payment-verifications', 'terminal-notifications', scope, branch, status, page],
    queryFn: ({ signal }) =>
      api<{ data: PaymentVerification[]; meta: { total: number; last_page: number } }>(
        `payment-verifications?branch_id=${branch}&status=${status}&page=${page}`,
        { signal },
      ),
    enabled: open && !blocked && !disabled,
    refetchInterval: open && !blocked && !disabled ? 5000 : false,
  })
  if (blocked) return null
  return (
    <>
      <button
        type="button"
        disabled={disabled}
        onClick={() => {
          setOpen(true)
          setUnread(0)
        }}
        aria-label={`Avisos de pagos: ${unread} nuevos`}
        title={`Sucursal: ${branches.find((item) => String(item.id) === branch)?.name ?? branch}`}
      >
        <Bell size={17} />
        <span>
          Pagos {feed.data?.pending_count ?? ''}
          {unread > 0 ? ` | ${unread} nuevos` : ''}
        </span>
      </button>
      {open && !disabled && (
        <Modal title="Avisos de pagos" onClose={() => setOpen(false)}>
          <label>
            Sucursal
            <select
              aria-label="Sucursal de avisos"
              value={branch}
              onChange={(e) => onBranch(e.target.value)}
            >
              {branches.map((item) => (
                <option key={item.id} value={item.id}>
                  {item.name}
                </option>
              ))}
            </select>
          </label>
          <ErrorNotice error={feed.error || pending.error} />
          {!feed.error && !pending.error && (
            <>
              <label>
                Estado de solicitudes
                <select
                  aria-label="Estado de solicitudes"
                  value={status}
                  onChange={(e) => {
                    setStatus(e.target.value)
                    setPage(1)
                  }}
                >
                  <option value="pending">Pendientes</option>
                  <option value="approved">Aprobadas</option>
                  <option value="rejected">Rechazadas</option>
                  <option value="cancelled">Canceladas</option>
                  <option value="all">Todas</option>
                </select>
              </label>
              <h3>Solicitudes ({pending.data?.meta.total ?? 0})</h3>
              <p className="small muted">
                Las solicitudes pendientes no son ingresos. Se muestran 20 por pagina del historial
                completo.
              </p>
              {pending.data?.data.map((item) => (
                <p key={item.id}>
                  Pedido #{item.order_id} | {formatMoney(item.amount, item.currency)} |{' '}
                  {labels[item.status] ?? item.status}{' '}
                  {canCollect && (
                    <Link to={`/pedidos/${item.order_id}/cobrar`} onClick={() => setOpen(false)}>
                      Recuperar cobro
                    </Link>
                  )}
                </p>
              ))}
              <div className="operation-actions">
                <button
                  type="button"
                  disabled={page <= 1 || pending.isFetching}
                  onClick={() => setPage(page - 1)}
                >
                  Anterior
                </button>
                <span>Pagina {page}</span>
                <button
                  type="button"
                  disabled={
                    !pending.data || page >= pending.data.meta.last_page || pending.isFetching
                  }
                  onClick={() => setPage(page + 1)}
                >
                  Siguiente
                </button>
              </div>
              <h3>Novedades desde que abriste la terminal</h3>
              {updates.map((item) => (
                <p key={item.id}>
                  {labels[item.action] ?? 'Solicitud actualizada'} | Pedido #{item.order_id}
                </p>
              ))}
              {!updates.length && <p>Sin novedades en esta sesion.</p>}
            </>
          )}
          <p className="small muted">
            Los avisos no abren cobros automaticamente. Verificacion aprobada no implica que toda la
            cuenta este saldada.
          </p>
        </Modal>
      )}
    </>
  )
}
