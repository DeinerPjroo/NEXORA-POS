import { useEffect, useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { api } from '../../lib/api'
import { formatMoney } from '../../lib/money'
import { ErrorNotice, Field } from '../../components/ui'
import { useOperation } from '../operations/useOperation'
import { OperationNotice } from '../operations/OperationNotice'
import { Pagination } from '../catalog/catalog-ui'
import type { CatalogPage } from '../catalog/types'
import { useSession } from '../auth/SessionProvider'

type Context = {
  payment: { id: number; currency: string; method_name: string; method_kind: string }
  remaining: { recovered: string; recoverable: string }
  balance: { due: string; revision: number }
  sessions: { id: number; revision: number; register: { name: string } }[]
}
export function SupplierRecoveryForm({
  paymentId,
  payableId,
  orderId,
  onClose,
  onBusy,
}: {
  paymentId: number
  payableId: number
  orderId: number
  onClose: () => void
  onBusy: (busy: boolean) => void
}) {
  const client = useQueryClient()
  const [amount, setAmount] = useState('')
  const [reference, setReference] = useState('')
  const [reason, setReason] = useState('')
  const [sessionId, setSessionId] = useState<number | null>(null)
  const [confirmed, setConfirmed] = useState(false)
  const operation = useOperation(`supplier-payments/${paymentId}/recoveries`, async () => {
    await Promise.all([
      client.invalidateQueries({ queryKey: ['purchase-payable', orderId] }),
      client.invalidateQueries({ queryKey: ['supplier-payments', payableId] }),
      client.invalidateQueries({ queryKey: ['supplier-recoveries', paymentId] }),
      client.invalidateQueries({ queryKey: ['supplier-payables'] }),
      ...[
        'cash-registers',
        'cash-sessions',
        'cash-session',
        'cash-movements',
        'sales-cash',
        'pos-cash',
      ].map((key) => client.invalidateQueries({ queryKey: [key] })),
    ])
    onClose()
  })
  const q = useQuery({
    queryKey: ['supplier-recovery-context', paymentId],
    queryFn: ({ signal }) =>
      api<{ data: Context }>(`supplier-payments/${paymentId}/recovery-context`, { signal }),
    staleTime: Infinity,
    gcTime: 0,
    retry: false,
    refetchOnWindowFocus: false,
    refetchOnReconnect: false,
  })
  useEffect(() => {
    onBusy(operation.locked)
  }, [operation.locked, onBusy])
  const context = q.data?.data
  const cash = context?.payment.method_kind === 'cash'
  const selected = context?.sessions.find((s) => s.id === sessionId)
  return (
    <section className="form-stack">
      <h4>Recuperar dinero del pago #{paymentId}</h4>
      <p>
        Registra únicamente dinero ya recibido del proveedor. Conserva el pago original y no reabre
        deuda ni modifica inventario.
      </p>
      <ErrorNotice error={q.error ?? operation.error} />
      <OperationNotice uncertain={operation.uncertain} />
      {!operation.locked && (
        <button
          type="button"
          disabled={q.isFetching}
          onClick={() => {
            operation.reset()
            setConfirmed(false)
            setSessionId(null)
            void q.refetch()
          }}
        >
          Actualizar remanente y cajas
        </button>
      )}
      {context && !q.error && (
        <form
          className="form-stack"
          onSubmit={(e) => {
            e.preventDefault()
            operation.send({
              revision: context.balance.revision,
              expected_due: context.balance.due,
              expected_recoverable: context.remaining.recoverable,
              currency: context.payment.currency,
              amount,
              ...(cash && selected
                ? { cash_session_id: selected.id, cash_revision: selected.revision }
                : {}),
              reference: reference || null,
              reason,
              confirmed_received: confirmed,
            })
          }}
        >
          <strong>
            Disponible para recuperar:{' '}
            {formatMoney(context.remaining.recoverable, context.payment.currency)}
          </strong>
          <span>Método histórico: {context.payment.method_name}</span>
          <fieldset className="form-stack" disabled={operation.locked || q.isFetching}>
            {cash && (
              <Field label="Caja que recibió la recuperación">
                <select
                  required
                  value={sessionId ?? ''}
                  onChange={(e) => {
                    setSessionId(Number(e.target.value) || null)
                    setConfirmed(false)
                  }}
                >
                  <option value="">Selecciona una caja abierta</option>
                  {context.sessions.map((s) => (
                    <option key={s.id} value={s.id}>
                      {s.register.name} · Sesión #{s.id}
                    </option>
                  ))}
                </select>
              </Field>
            )}
            <Field label="Importe recibido del proveedor">
              <input
                required
                inputMode="decimal"
                pattern="[0-9]+(\.[0-9]{1,2})?"
                value={amount}
                onChange={(e) => {
                  setAmount(e.target.value)
                  setConfirmed(false)
                }}
              />
            </Field>
            <Field label="Referencia de recuperación">
              <input
                required={!cash}
                maxLength={120}
                value={reference}
                onChange={(e) => {
                  setReference(e.target.value)
                  setConfirmed(false)
                }}
              />
            </Field>
            <Field label="Motivo de recuperación">
              <textarea
                required
                minLength={3}
                maxLength={250}
                value={reason}
                onChange={(e) => setReason(e.target.value)}
              />
            </Field>
            <label>
              <input
                required
                type="checkbox"
                checked={confirmed}
                onChange={(e) => setConfirmed(e.target.checked)}
              />
              Confirmo que recibí realmente este dinero del proveedor.
            </label>
            <small>
              {cash
                ? 'Se registrará un ingreso en la caja seleccionada.'
                : 'Registro declarado por el operador; no envía dinero ni confirma una transacción bancaria.'}
            </small>
            <button
              className="button primary"
              type="submit"
              disabled={!confirmed || (cash && !selected)}
            >
              Confirmar recuperación recibida
            </button>
          </fieldset>
        </form>
      )}
      {operation.uncertain && (
        <button type="button" disabled={operation.isPending} onClick={() => operation.send({})}>
          Reintentar exactamente
        </button>
      )}
      <button type="button" disabled={operation.locked} onClick={onClose}>
        Volver al documento
      </button>
    </section>
  )
}

export function SupplierRecoveryHistory({
  paymentId,
  currency,
}: {
  paymentId: number
  currency: string
}) {
  const [page, setPage] = useState(1)
  const { session } = useSession()
  const q = useQuery({
    queryKey: ['supplier-recoveries', paymentId, page],
    queryFn: ({ signal }) =>
      api<
        CatalogPage<{
          id: number
          amount: string
          method_name: string
          reference: string | null
          reason: string
          actor_id: number
          created_at: string
        }>
      >(`supplier-payments/${paymentId}/recoveries?page=${page}`, { signal }),
  })
  return (
    <section>
      <h5>Recuperaciones del pago #{paymentId}</h5>
      <ErrorNotice error={q.error} />
      {!q.error &&
        q.data?.data.map((r) => (
          <p key={r.id}>
            Recuperación #{r.id} · {formatMoney(r.amount, currency)} · {r.method_name} ·{' '}
            {r.reference ?? 'Sin referencia'}
            <br />
            {r.reason} · Empleado #{r.actor_id} ·{' '}
            {new Date(r.created_at).toLocaleString('es-CO', {
              timeZone: session?.company.timezone,
            })}
          </p>
        ))}
      {!q.error && q.data?.meta.total === 0 && <p>Sin recuperaciones registradas.</p>}
      {q.data && q.data.meta.total > 0 && (
        <Pagination meta={q.data.meta} onPage={setPage} pending={q.isFetching} />
      )}
    </section>
  )
}
