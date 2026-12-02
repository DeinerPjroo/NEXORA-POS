import { SupplierRecoveryForm } from './SupplierRecoveries'
import { useEffect, useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { api } from '../../lib/api'
import { formatMoney } from '../../lib/money'
import { ErrorNotice, Field } from '../../components/ui'
import { useCan, useSession } from '../auth/SessionProvider'
import { useOperation } from '../operations/useOperation'
import { OperationNotice } from '../operations/OperationNotice'
import { SupplierPaymentForm, SupplierPaymentHistory } from './SupplierPayments'
import { SupplierCreditForm, SupplierCreditHistory } from './SupplierCredits'

type Payable = {
  id: number
  document_number: string
  document_date: string
  due_on: string
  timezone: string
  amount: string
  currency: string
  reason: string
  actor_id: number
  balance: {
    paid: string
    credited: string
    recovered: string
    net_paid: string
    due: string
    revision: number
    status: string
  }
}

export function PurchasePayable({
  orderId,
  revision,
  currency,
  allowed,
  contextBusy,
  onEditing,
  onBusy,
}: {
  orderId: number
  revision: number
  currency: string
  allowed: boolean
  contextBusy: boolean
  onEditing: (editing: boolean) => void
  onBusy: (busy: boolean) => void
}) {
  const can = useCan()
  const { session } = useSession()
  const client = useQueryClient()
  const [snapshot, setSnapshot] = useState<{
    revision: number
    currency: string
    expected_timezone: string
  } | null>(null)
  const [number, setNumber] = useState('')
  const [date, setDate] = useState('')
  const [due, setDue] = useState('')
  const [amount, setAmount] = useState('')
  const [reason, setReason] = useState('')
  const [confirmed, setConfirmed] = useState(false)
  const [recovering, setRecovering] = useState<number | null>(null)
  const [paying, setPaying] = useState(false)
  const [adjusting, setAdjusting] = useState(false)
  const q = useQuery({
    queryKey: ['purchase-payable', orderId],
    queryFn: ({ signal }) =>
      api<{ data: Payable | null }>(`purchase-orders/${orderId}/payable`, { signal }),
    enabled: !snapshot && recovering === null && !paying && !adjusting,
    refetchOnWindowFocus: false,
    refetchOnReconnect: false,
  })
  const operation = useOperation(`purchase-orders/${orderId}/payable`, async () => {
    setSnapshot(null)
    onEditing(false)
    await client.invalidateQueries({ queryKey: ['purchase-payable', orderId] })
  })
  useEffect(() => {
    onBusy(operation.locked)
  }, [operation.locked, onBusy])
  return (
    <section className="form-stack">
      <h3>Cuenta por pagar al proveedor</h3>
      <ErrorNotice error={q.error ?? operation.error} />
      <OperationNotice uncertain={operation.uncertain} />
      {!snapshot && q.error && (
        <button type="button" disabled={q.isFetching} onClick={() => void q.refetch()}>
          Actualizar cuenta por pagar
        </button>
      )}
      {!snapshot && !q.error && q.data?.data && (
        <div className="form-stack">
          <strong>
            Documento {q.data.data.document_number} ·{' '}
            {formatMoney(q.data.data.amount, q.data.data.currency)}
          </strong>
          <span>
            Fecha: {q.data.data.document_date} · Vence: {q.data.data.due_on} ({q.data.data.timezone}
            )
          </span>
          <span>
            {q.data.data.reason} · Empleado #{q.data.data.actor_id}
          </span>
          <small>Deuda documentada. El registro no realiza pagos ni modifica existencias.</small>
          <strong>
            Pagado: {formatMoney(q.data.data.balance.paid, q.data.data.currency)} · Pendiente:{' '}
            {formatMoney(q.data.data.balance.due, q.data.data.currency)}
          </strong>
          <span>
            Recuperado: {formatMoney(q.data.data.balance.recovered, q.data.data.currency)} · Neto
            pagado: {formatMoney(q.data.data.balance.net_paid, q.data.data.currency)}
          </span>
          <small>Las recuperaciones no reabren deuda ni eliminan pagos originales.</small>
          {recovering !== null && (
            <SupplierRecoveryForm
              paymentId={recovering}
              payableId={q.data.data.id}
              orderId={orderId}
              onBusy={onBusy}
              onClose={() => {
                setRecovering(null)
                onEditing(false)
                onBusy(false)
              }}
            />
          )}
          <span>
            Reducciones documentadas:{' '}
            {formatMoney(q.data.data.balance.credited, q.data.data.currency)}
          </span>
          <span>
            {q.data.data.balance.status === 'settled'
              ? 'Saldado con ajuste documentado'
              : q.data.data.balance.status === 'paid'
                ? 'Documento pagado'
                : q.data.data.balance.status === 'partial'
                  ? 'Con abonos'
                  : 'Pendiente de pago'}
          </span>
          {recovering === null &&
            !paying &&
            !adjusting &&
            can('payables.pay') &&
            !['paid', 'settled'].includes(q.data.data.balance.status) && (
              <button
                type="button"
                disabled={q.isFetching || contextBusy}
                onClick={() => {
                  setPaying(true)
                  onEditing(true)
                }}
              >
                Abonar o pagar al proveedor
              </button>
            )}
          {paying && (
            <SupplierPaymentForm
              payableId={q.data.data.id}
              orderId={orderId}
              onBusy={onBusy}
              onClose={() => {
                setPaying(false)
                onEditing(false)
                onBusy(false)
              }}
            />
          )}
          {recovering === null && !paying && !adjusting && (
            <SupplierPaymentHistory
              payableId={q.data.data.id}
              currency={q.data.data.currency}
              disabled={contextBusy || q.isFetching}
              onRecover={(id) => {
                setRecovering(id)
                onEditing(true)
              }}
            />
          )}
          {recovering === null &&
            !paying &&
            !adjusting &&
            can('payables.adjust') &&
            !['paid', 'settled'].includes(q.data.data.balance.status) && (
              <button
                type="button"
                disabled={q.isFetching || contextBusy}
                onClick={() => {
                  setAdjusting(true)
                  onEditing(true)
                }}
              >
                Reducir deuda con nota
              </button>
            )}
          {adjusting && (
            <SupplierCreditForm
              payableId={q.data.data.id}
              orderId={orderId}
              onBusy={onBusy}
              onClose={() => {
                setAdjusting(false)
                onEditing(false)
                onBusy(false)
              }}
            />
          )}
          {recovering === null && !paying && !adjusting && (
            <SupplierCreditHistory payableId={q.data.data.id} currency={q.data.data.currency} />
          )}
        </div>
      )}
      {!snapshot && !q.error && q.data && !q.data.data && (
        <>
          <p>No hay deuda documentada para esta compra.</p>
          {allowed && can('payables.manage') && session && (
            <button
              type="button"
              disabled={q.isFetching}
              onClick={() => {
                setSnapshot({ revision, currency, expected_timezone: session.company.timezone })
                onEditing(true)
              }}
            >
              Registrar cuenta por pagar
            </button>
          )}
        </>
      )}
      {snapshot && (
        <form
          className="form-stack"
          onSubmit={(e) => {
            e.preventDefault()
            operation.send({
              ...snapshot,
              document_number: number,
              document_date: date,
              due_on: due,
              amount,
              reason,
              confirmed_document: confirmed,
            })
          }}
        >
          <p>
            Transcribe el importe total del documento recibido. No se toma de la cotización ni
            recalcula impuestos o costos. En este incremento se admite un documento por compra.
          </p>
          <fieldset disabled={operation.locked} className="form-stack">
            <Field label="Número de documento del proveedor">
              <input
                required
                maxLength={100}
                value={number}
                onChange={(e) => {
                  setNumber(e.target.value)
                  setConfirmed(false)
                }}
              />
            </Field>
            <div className="form-grid">
              <Field label="Fecha del documento">
                <input
                  required
                  type="date"
                  value={date}
                  onChange={(e) => {
                    setDate(e.target.value)
                    setConfirmed(false)
                  }}
                />
              </Field>
              <Field label="Vencimiento del documento">
                <input
                  required
                  type="date"
                  min={date}
                  value={due}
                  onChange={(e) => {
                    setDue(e.target.value)
                    setConfirmed(false)
                  }}
                />
              </Field>
            </div>
            <Field label={`Importe documentado (${snapshot.currency})`}>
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
            <Field label="Motivo del registro de deuda">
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
              Confirmo el documento, su importe y vencimiento.
            </label>
            <small>
              Zona de registro: {snapshot.expected_timezone}. Registrar deuda no paga al proveedor
              ni retira dinero de caja.
            </small>
            <button className="button primary" type="submit" disabled={!confirmed}>
              Confirmar cuenta por pagar
            </button>
          </fieldset>
          {operation.uncertain && (
            <button type="button" disabled={operation.isPending} onClick={() => operation.send({})}>
              Reintentar exactamente
            </button>
          )}
          <button
            type="button"
            disabled={operation.locked}
            onClick={() => {
              operation.reset()
              setSnapshot(null)
              onEditing(false)
            }}
          >
            Volver al detalle
          </button>
        </form>
      )}
    </section>
  )
}
