import { useQuery } from '@tanstack/react-query'
import { ShieldCheck, RefreshCw } from 'lucide-react'
import { api } from '../../lib/api'
import { formatMoney, moneyUnits, unitsToMoney } from '../../lib/money'
import { ErrorNotice } from '../../components/ui'
import { useSession } from '../auth/SessionProvider'
import { useOperationalRealtime } from '../operations/useOperationalRealtime'

export type PaymentReservations = {
  pending_count: number
  reserved_amount: string
  reserved_tip_amount?: string
  currency: string
  initial_pending: boolean
  accounts: { account_id: number; amount: string }[]
}
export function usePaymentReservations(orderId: number, branchId: number) {
  const { screenBlocked } = useSession()
  useOperationalRealtime(String(branchId), false, 'payments')
  return useQuery({
    queryKey: ['payment-reservations', orderId],
    queryFn: ({ signal }) =>
      api<{ data: PaymentReservations }>(`orders/${orderId}/payment-reservations`, { signal }),
    enabled: !screenBlocked,
    refetchInterval: screenBlocked ? false : 5000,
  })
}
export function PaymentReservationNotice({
  state,
  balance,
}: {
  state: ReturnType<typeof usePaymentReservations>
  balance?: { effective_total: string; net_paid_amount: string; balance_due: string }
}) {
  if (state.error)
    return (
      <div className="form-stack">
        <ErrorNotice error={state.error} />
        <button type="button" className="button secondary" onClick={() => void state.refetch()}>
          <RefreshCw size={15} />
          Actualizar pagos pendientes
        </button>
      </div>
    )
  if (state.isPending)
    return (
      <p className="small muted" role="status">
        Comprobando pagos pendientes...
      </p>
    )
  const held = state.data?.data
  const available =
    balance && held ? moneyUnits(balance.balance_due) - moneyUnits(held.reserved_amount) : 0n
  if (balance && held)
    return (
      <section className="payment-balance-summary" aria-label="Estado real de los pagos">
        <div>
          <span>Total de la cuenta</span>
          <strong>{formatMoney(balance.effective_total, held.currency)}</strong>
        </div>
        <div>
          <span>Cobrado neto</span>
          <strong>{formatMoney(balance.net_paid_amount, held.currency)}</strong>
        </div>
        <div>
          <span>Saldo pendiente real</span>
          <strong>{formatMoney(balance.balance_due, held.currency)}</strong>
        </div>
        <div>
          <span>En verificacion</span>
          <strong>{formatMoney(held.reserved_amount, held.currency)}</strong>
        </div>
        <div>
          <span>Disponible para nuevos pagos</span>
          <strong>
            {formatMoney(unitsToMoney(available > 0n ? available : 0n), held.currency)}
          </strong>
        </div>
        <small>
          Las solicitudes pendientes y los pagos preparados todavia no son dinero cobrado.
        </small>
      </section>
    )
  if (!held?.pending_count) return null
  return (
    <div className="notice" role="status" aria-label="Importes en verificacion">
      <ShieldCheck size={20} />
      <div>
        <strong>{formatMoney(held.reserved_amount, held.currency)} en verificacion</strong>
        <p>
          {held.pending_count}{' '}
          {held.pending_count === 1 ? 'solicitud pendiente' : 'solicitudes pendientes'}. Estos
          importes todavia no estan cobrados.
        </p>
        {held.initial_pending && (
          <small>Resuelve la solicitud inicial antes de preparar otro cobro de este pedido.</small>
        )}
      </div>
    </div>
  )
}
