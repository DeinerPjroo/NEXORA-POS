import { useEffect, useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { api } from '../../lib/api'
import { ErrorNotice, Field } from '../../components/ui'
import { useOperation } from '../operations/useOperation'
import { OperationNotice } from '../operations/OperationNotice'

type Line = {
  id: number
  name: string
  unit: string
  remaining_quantity: string
  received_quantity: string
  ordered_quantity: string
  stock_revision: number
  stock_quantity: string
}
export function PurchaseReceiveForm({
  orderId,
  onDone,
  onBusy,
}: {
  orderId: number
  onDone: () => void
  onBusy: (busy: boolean) => void
}) {
  const q = useQuery({
    queryKey: ['purchase-receipt-context', orderId],
    gcTime: 0,
    retry: false,
    refetchOnWindowFocus: false,
    refetchOnReconnect: false,
    queryFn: ({ signal }) =>
      api<{ data: { revision: number; lines: Line[] } }>(
        `purchase-orders/${orderId}/receipt-context`,
        { signal },
      ),
  })
  const [quantities, setQuantities] = useState<Record<number, string>>({})
  const [reference, setReference] = useState('')
  const [reason, setReason] = useState('')
  const [confirmed, setConfirmed] = useState(false)
  const [unassigned, setUnassigned] = useState(false)
  const client = useQueryClient()
  const operation = useOperation(`purchase-orders/${orderId}/receipts`, async () => {
    onDone()
    await Promise.all(
      [
        'purchase-order',
        'purchase-orders',
        'purchase-receipts',
        'inventory',
        'inventory-history',
      ].map((key) => client.invalidateQueries({ queryKey: [key] })),
    )
  })
  useEffect(() => {
    onBusy(operation.locked)
    return () => onBusy(false)
  }, [operation.locked, onBusy])
  const selected =
    q.data?.data.lines.filter((l) => quantities[l.id] !== undefined && quantities[l.id] !== '') ??
    []
  return (
    <section className="form-stack">
      <h3>Recibir mercancía sin lote</h3>
      <ErrorNotice error={q.error ?? operation.error} />
      <OperationNotice uncertain={operation.uncertain} />
      {q.isFetching && <p role="status">Consultando pendientes y existencias…</p>}
      {(q.error || operation.error) && !operation.uncertain && (
        <button
          type="button"
          disabled={q.isFetching}
          onClick={() => {
            operation.reset()
            setQuantities({})
            setConfirmed(false)
            setUnassigned(false)
            void q.refetch()
          }}
        >
          Actualizar pendientes
        </button>
      )}
      {q.data && !q.error && (
        <form
          onSubmit={(e) => {
            e.preventDefault()
            if (q.data)
              operation.send({
                revision: q.data.data.revision,
                reference: reference || null,
                reason,
                confirmed_received: confirmed,
                accept_unassigned_stock: unassigned,
                items: selected.map((l) => ({
                  purchase_order_line_id: l.id,
                  quantity: quantities[l.id],
                  expected_remaining: l.remaining_quantity,
                  stock_revision: l.stock_revision,
                  expected_stock_quantity: l.stock_quantity,
                })),
              })
          }}
        >
          <fieldset className="form-stack" disabled={operation.locked || q.isFetching}>
            <p>
              Deja vacíos los productos que no llegaron. Solo se ingresarán las cantidades
              confirmadas; no se registran facturas, deudas, pagos ni costos nuevos de receta.
            </p>
            {q.data.data.lines.map((l) => (
              <Field
                key={l.id}
                label={`Recibir ${l.name} (${l.unit}) · Pendiente ${l.remaining_quantity}`}
              >
                <input
                  aria-label={`Recibir ${l.name}`}
                  type="number"
                  min={l.unit === 'unit' ? '1' : '0.0001'}
                  step={l.unit === 'unit' ? '1' : '0.0001'}
                  max={l.remaining_quantity}
                  disabled={l.remaining_quantity === '0.0000'}
                  value={quantities[l.id] ?? ''}
                  onChange={(e) => {
                    setQuantities({ ...quantities, [l.id]: e.target.value })
                    setConfirmed(false)
                  }}
                />
              </Field>
            ))}
            <Field label="Referencia de entrega (opcional)">
              <input
                maxLength={100}
                value={reference}
                onChange={(e) => setReference(e.target.value)}
              />
            </Field>
            <Field label="Motivo de recepción">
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
                type="checkbox"
                required
                checked={confirmed}
                onChange={(e) => setConfirmed(e.target.checked)}
              />
              Confirmo que recibí físicamente estas cantidades.
            </label>
            <label>
              <input
                type="checkbox"
                required
                checked={unassigned}
                onChange={(e) => setUnassigned(e.target.checked)}
              />
              Acepto ingresarlas como stock sin lote ni vencimiento registrado.
            </label>
          </fieldset>
          <div className="form-actions">
            <button type="button" disabled={operation.locked} onClick={onDone}>
              Volver al detalle
            </button>
            <button
              className="button primary"
              disabled={
                operation.isPending ||
                (!operation.uncertain &&
                  (!confirmed || !unassigned || !selected.length || q.isFetching))
              }
            >
              {operation.uncertain ? 'Reintentar exactamente' : 'Confirmar recepción física'}
            </button>
          </div>
        </form>
      )}
    </section>
  )
}
