import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { api } from '../../lib/api'
import { ErrorNotice, Field } from '../../components/ui'
import { formatMoney } from '../../lib/money'

export type RedemptionSelection = {
  loyalty_points: string
  loyalty_policy_revision: number
  expected_loyalty_balance: string
}
type Context = {
  available: boolean
  reason?: string
  customer_name?: string
  balance?: string
  policy_revision?: number
  points_per_block?: string
  discount_per_block?: string
  currency?: string
}

export function LoyaltyRedemptionControl({
  orderId,
  currency,
  locked,
  applied,
  quoted,
  onApply,
}: {
  orderId: number
  currency: string
  locked: boolean
  applied: RedemptionSelection | null
  quoted?: { points: string; discount_amount: string } | null
  onApply: (selection: RedemptionSelection | null) => void
}) {
  const [open, setOpen] = useState(false)
  const [points, setPoints] = useState('')
  const q = useQuery({
    queryKey: ['loyalty-redemption-context', orderId],
    enabled: open && !locked,
    queryFn: ({ signal }) =>
      api<{ data: Context }>(`orders/${orderId}/loyalty-context`, { signal }),
    refetchOnWindowFocus: false,
    refetchOnReconnect: false,
    staleTime: Infinity,
  })
  const c = q.data?.data
  return (
    <section aria-label="Canje de puntos">
      <button type="button" disabled={locked} onClick={() => setOpen(!open)} aria-expanded={open}>
        Canjear puntos
      </button>
      {applied && (
        <>
          <p>
            {quoted
              ? `Canje en cotización: ${quoted.points} puntos · ${formatMoney(quoted.discount_amount, currency)} de descuento`
              : 'Canje seleccionado · requiere cotización válida'}
          </p>
          <button
            type="button"
            disabled={locked}
            onClick={() => {
              onApply(null)
              setPoints('')
            }}
          >
            Quitar canje
          </button>
        </>
      )}
      {open && (
        <>
          <ErrorNotice error={q.error} />
          {q.isPending && <p>Consultando puntos…</p>}
          {c?.available ? (
            <>
              <p>
                {c.customer_name} · Saldo: {c.balance} puntos.
              </p>
              <p>
                Bloques de {c.points_per_block} puntos por{' '}
                {formatMoney(c.discount_per_block!, c.currency!)} de descuento. No se combina con
                otro descuento. Los puntos canjeados se reintegran solo al cerrar una devolución
                completa; no se devuelven como efectivo.
              </p>
              <Field label="Puntos a canjear">
                <input
                  inputMode="numeric"
                  maxLength={30}
                  value={points}
                  disabled={locked}
                  onChange={(e) => setPoints(e.target.value)}
                />
              </Field>
              <button
                type="button"
                disabled={locked || q.isFetching || !/^[1-9][0-9]{0,29}$/.test(points)}
                onClick={() =>
                  onApply({
                    loyalty_points: points,
                    loyalty_policy_revision: c.policy_revision!,
                    expected_loyalty_balance: c.balance!,
                  })
                }
              >
                Aplicar canje al total
              </button>
            </>
          ) : (
            c && <p>{c.reason}</p>
          )}
          <button type="button" disabled={locked || q.isFetching} onClick={() => void q.refetch()}>
            Actualizar puntos
          </button>
        </>
      )}
    </section>
  )
}
