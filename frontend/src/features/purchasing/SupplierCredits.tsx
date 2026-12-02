import { useEffect, useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { api } from '../../lib/api'
import { formatMoney } from '../../lib/money'
import { ErrorNotice, Field } from '../../components/ui'
import { useOperation } from '../operations/useOperation'
import { OperationNotice } from '../operations/OperationNotice'
import { Pagination } from '../catalog/catalog-ui'
import type { CatalogPage } from '../catalog/types'

type Context = {
  payable: { currency: string }
  timezone: string
  balance: { revision: number; due: string }
}
export function SupplierCreditForm({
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
  const [number, setNumber] = useState('')
  const [date, setDate] = useState('')
  const [amount, setAmount] = useState('')
  const [reason, setReason] = useState('')
  const [confirmed, setConfirmed] = useState(false)
  const operation = useOperation(`supplier-payables/${payableId}/credits`, async () => {
    await Promise.all([
      client.invalidateQueries({ queryKey: ['purchase-payable', orderId] }),
      client.invalidateQueries({ queryKey: ['supplier-credits', payableId] }),
      client.invalidateQueries({ queryKey: ['supplier-payables'] }),
    ])
    onClose()
  })
  const q = useQuery({
    queryKey: ['supplier-credit-context', payableId],
    queryFn: ({ signal }) =>
      api<{ data: Context }>(`supplier-payables/${payableId}/credit-context`, { signal }),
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
  return (
    <section className="form-stack">
      <h4>Reducir deuda con nota del proveedor</h4>
      <p>
        Solo reduce el saldo pendiente. No devuelve dinero, no anula pagos y no modifica
        existencias. Una nota se aplica a un solo documento.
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
            void q.refetch()
          }}
        >
          Actualizar saldo del ajuste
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
              currency: context.payable.currency,
              expected_timezone: context.timezone,
              document_number: number,
              document_date: date,
              amount,
              reason,
              confirmed_credit: confirmed,
            })
          }}
        >
          <strong>
            Saldo pendiente: {formatMoney(context.balance.due, context.payable.currency)}
          </strong>
          <fieldset className="form-stack" disabled={operation.locked || q.isFetching}>
            <Field label="Número de nota del proveedor">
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
            <Field label="Fecha de la nota del proveedor">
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
            <Field label="Importe de reducción de deuda">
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
            <Field label="Motivo del ajuste de deuda">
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
              Confirmo la nota y la reducción de deuda, sin devolución de dinero.
            </label>
            <small>
              Zona de registro: {context.timezone}. La nota y los documentos originales permanecerán
              en el historial.
            </small>
            <button className="button primary" type="submit" disabled={!confirmed}>
              Registrar reducción documentada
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

export function SupplierCreditHistory({
  payableId,
  currency,
}: {
  payableId: number
  currency: string
}) {
  const [page, setPage] = useState(1)
  const q = useQuery({
    queryKey: ['supplier-credits', payableId, page],
    queryFn: ({ signal }) =>
      api<
        CatalogPage<{
          id: number
          document_number: string
          document_date: string
          timezone: string
          amount: string
          balance_after: string
          reason: string
          actor_id: number
        }>
      >(`supplier-payables/${payableId}/credits?page=${page}`, { signal }),
  })
  return (
    <section>
      <h4>Ajustes documentados de deuda</h4>
      <ErrorNotice error={q.error} />
      {!q.error &&
        q.data?.data.map((c) => (
          <p key={c.id}>
            <strong>
              Nota {c.document_number} · {formatMoney(c.amount, currency)}
            </strong>
            <br />
            {c.document_date} ({c.timezone}) · Saldo después:{' '}
            {formatMoney(c.balance_after, currency)}
            <br />
            {c.reason} · Empleado #{c.actor_id} · Sin devolución de dinero
          </p>
        ))}
      {!q.error && q.data && q.data.meta.total === 0 && <p>Sin ajustes documentados.</p>}
      {q.data && q.data.meta.total > 0 && (
        <Pagination meta={q.data.meta} onPage={setPage} pending={q.isFetching} />
      )}
    </section>
  )
}
