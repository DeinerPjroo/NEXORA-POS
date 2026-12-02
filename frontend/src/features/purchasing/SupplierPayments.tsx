import { useEffect, useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { api } from '../../lib/api'
import { formatMoney } from '../../lib/money'
import { ErrorNotice, Field } from '../../components/ui'
import { useOperation } from '../operations/useOperation'
import { OperationNotice } from '../operations/OperationNotice'
import type { CatalogPage } from '../catalog/types'
import { Pagination } from '../catalog/catalog-ui'
import { useCan, useSession } from '../auth/SessionProvider'
import { SupplierRecoveryHistory } from './SupplierRecoveries'

type Context = {
  payable: { id: number; currency: string; document_number: string }
  balance: { due: string; revision: number }
  methods: { id: number; name: string; kind: string; revision: number }[]
  sessions: { id: number; revision: number; register: { name: string } }[]
}

export function SupplierPaymentForm({
  payableId,
  orderId,
  onClose,
  onBusy,
}: {
  payableId: number
  orderId: number
  onClose: () => void
  onBusy: (busy: boolean) => void
}) {
  const client = useQueryClient()
  const [methodId, setMethodId] = useState<number | null>(null)
  const [sessionId, setSessionId] = useState<number | null>(null)
  const [amount, setAmount] = useState('')
  const [reference, setReference] = useState('')
  const [reason, setReason] = useState('')
  const [confirmed, setConfirmed] = useState(false)
  const operation = useOperation(`supplier-payables/${payableId}/payments`, async () => {
    await Promise.all([
      client.invalidateQueries({ queryKey: ['purchase-payable', orderId] }),
      client.invalidateQueries({ queryKey: ['supplier-payments', payableId] }),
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
    queryKey: ['supplier-payment-context', payableId],
    queryFn: ({ signal }) =>
      api<{ data: Context }>(`supplier-payables/${payableId}/payment-context`, { signal }),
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
  const method = context?.methods.find((m) => m.id === methodId)
  const cashSession = context?.sessions.find((s) => s.id === sessionId)
  return (
    <section className="form-stack">
      <h4>Abonar o pagar al proveedor</h4>
      <ErrorNotice error={q.error ?? operation.error} />
      <OperationNotice uncertain={operation.uncertain} />
      {!operation.locked && (
        <button
          type="button"
          disabled={q.isFetching}
          onClick={() => {
            operation.reset()
            setConfirmed(false)
            setMethodId(null)
            setSessionId(null)
            void q.refetch()
          }}
        >
          Actualizar saldo y cajas
        </button>
      )}
      {context && !q.error && (
        <form
          className="form-stack"
          onSubmit={(e) => {
            e.preventDefault()
            if (!method) return
            operation.send({
              revision: context.balance.revision,
              expected_due: context.balance.due,
              currency: context.payable.currency,
              amount,
              payment_method_id: method.id,
              method_revision: method.revision,
              ...(method.kind === 'cash' && cashSession
                ? { cash_session_id: cashSession.id, cash_revision: cashSession.revision }
                : {}),
              reference: reference || null,
              reason,
              confirmed_payment: confirmed,
            })
          }}
        >
          <strong>
            Saldo pendiente: {formatMoney(context.balance.due, context.payable.currency)}
          </strong>
          <fieldset className="form-stack" disabled={operation.locked || q.isFetching}>
            <Field label="Método de pago al proveedor">
              <select
                required
                value={methodId ?? ''}
                onChange={(e) => {
                  setMethodId(Number(e.target.value) || null)
                  setSessionId(null)
                  setReference('')
                  setConfirmed(false)
                }}
              >
                <option value="">Selecciona un método</option>
                {context.methods.map((m) => (
                  <option key={m.id} value={m.id}>
                    {m.name}
                  </option>
                ))}
              </select>
            </Field>
            {method?.kind === 'cash' && (
              <Field label="Caja para pagar al proveedor">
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
            <Field label="Importe del pago al proveedor">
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
            <Field label="Referencia del pago al proveedor">
              <input
                required={method?.kind === 'non_cash'}
                maxLength={120}
                value={reference}
                onChange={(e) => {
                  setReference(e.target.value)
                  setConfirmed(false)
                }}
              />
            </Field>
            <Field label="Motivo del pago al proveedor">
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
              Confirmo que realicé este pago al proveedor.
            </label>
            <small>
              {method?.kind === 'cash'
                ? 'Se registrará un egreso en la caja seleccionada.'
                : 'Se registra tu confirmación y referencia; el sistema no envía dinero ni verifica el banco.'}
            </small>
            <button
              type="submit"
              className="button primary"
              disabled={!confirmed || !method || (method.kind === 'cash' && !cashSession)}
            >
              Registrar pago al proveedor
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

export function SupplierPaymentHistory({
  payableId,
  currency,
  onRecover,
  disabled,
}: {
  payableId: number
  currency: string
  onRecover: (paymentId: number) => void
  disabled: boolean
}) {
  const can = useCan()
  const [expanded, setExpanded] = useState<number | null>(null)
  const [page, setPage] = useState(1)
  const { session } = useSession()
  const q = useQuery({
    queryKey: ['supplier-payments', payableId, page],
    queryFn: ({ signal }) =>
      api<
        CatalogPage<{
          id: number
          amount: string
          balance_after: string
          method_name: string
          method_kind: string
          recovered: string
          recoverable: string
          reference: string | null
          reason: string
          actor_id: number
          created_at: string
        }>
      >(`supplier-payables/${payableId}/payments?page=${page}`, { signal }),
  })
  return (
    <section>
      <h4>Pagos registrados al proveedor</h4>
      <ErrorNotice error={q.error} />
      {!q.error &&
        q.data?.data.map((p) => (
          <section key={p.id}>
            <p>
              #{p.id} · {formatMoney(p.amount, currency)} · {p.method_name} ·{' '}
              {p.reference ?? 'Sin referencia'} · Saldo después:{' '}
              {formatMoney(p.balance_after, currency)}
              <br />
              {p.reason} · Empleado #{p.actor_id} ·{' '}
              {new Date(p.created_at).toLocaleString('es-CO', {
                timeZone: session?.company.timezone,
              })}
            </p>
            <p>
              Recuperado: {formatMoney(p.recovered, currency)} · Disponible para recuperar:{' '}
              {formatMoney(p.recoverable, currency)}
            </p>
            {can('payables.recover') &&
              p.recoverable !== '0.0000' &&
              (p.method_kind !== 'cash' || (can('cash.view') && can('cash.movements'))) && (
                <button
                  type="button"
                  aria-label={`Recuperar dinero del pago #${p.id}`}
                  disabled={disabled || q.isFetching}
                  onClick={() => onRecover(p.id)}
                >
                  Recuperar dinero
                </button>
              )}
            <button
              type="button"
              aria-label={`Ver recuperaciones del pago #${p.id}`}
              onClick={() => setExpanded(expanded === p.id ? null : p.id)}
            >
              Ver recuperaciones
            </button>
            {expanded === p.id && <SupplierRecoveryHistory paymentId={p.id} currency={currency} />}
          </section>
        ))}
      {!q.error && q.data && q.data.meta.total === 0 && <p>Sin pagos registrados.</p>}
      {q.data && q.data.meta.total > 0 && (
        <Pagination meta={q.data.meta} onPage={setPage} pending={q.isFetching} />
      )}
    </section>
  )
}
