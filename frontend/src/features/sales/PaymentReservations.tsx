import { useQuery } from '@tanstack/react-query'
import { ShieldCheck, RefreshCw } from 'lucide-react'
import { api } from '../../lib/api'
import { formatMoney } from '../../lib/money'
import { ErrorNotice } from '../../components/ui'
import { useSession } from '../auth/SessionProvider'
import { useOperationalRealtime } from '../operations/useOperationalRealtime'

export type PaymentReservations = {
  pending_count: number
  reserved_amount: string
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
}: {
  state: ReturnType<typeof usePaymentReservations>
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
