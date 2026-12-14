import './payment-verifications.css'

export type PaymentIndicator = {
  pending_count: number
  latest_request_status: 'pending' | 'approved' | 'rejected' | 'cancelled' | null
}
export function PaymentIndicators({ checks }: { checks?: PaymentIndicator[] }) {
  const pending = checks?.reduce((sum, check) => sum + check.pending_count, 0) ?? 0
  const decisions = ['approved', 'rejected', 'cancelled'] as const
  if (
    !pending &&
    !checks?.some((c) => c.latest_request_status && c.latest_request_status !== 'pending')
  )
    return null
  const labels = {
    approved: 'Verificacion aprobada',
    rejected: 'Verificacion rechazada',
    cancelled: 'Verificacion cancelada',
  }
  return (
    <span className="payment-indicators" role="group" aria-label="Verificacion de pagos">
      {pending > 0 && <span className="pill amber">Pago por verificar: {pending}</span>}
      {decisions.map((state) => {
        const count = checks?.filter((c) => c.latest_request_status === state).length ?? 0
        return count > 0 ? (
          <span
            key={state}
            className={`pill ${state === 'approved' ? 'green' : state === 'rejected' ? 'red' : 'neutral'}`}
          >
            {labels[state]}
            {count > 1 ? `: ${count}` : ''}
          </span>
        ) : null
      })}
    </span>
  )
}
