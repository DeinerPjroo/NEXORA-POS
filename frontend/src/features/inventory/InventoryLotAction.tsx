import { useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { api } from '../../lib/api'
import { ErrorNotice, Field, Loading, Modal } from '../../components/ui'
import { useOperation } from '../operations/useOperation'
import { OperationNotice } from '../operations/OperationNotice'
import { Pagination } from '../catalog/catalog-ui'
import type { CatalogPage } from '../catalog/types'
import { useSession } from '../auth/SessionProvider'
export type LotSnapshot = {
  id: number
  lot_code: string
  assigned_quantity: string | null
  lot_revision: number
}
export function InventoryLotAction({
  receipt,
  balance,
  mode,
  onClose,
}: {
  receipt: LotSnapshot
  balance: { quantity: string; revision: number }
  mode: 'allocate' | 'withdraw' | 'count'
  onClose: () => void
}) {
  const client = useQueryClient()
  const [quantity, setQuantity] = useState('')
  const [reason, setReason] = useState('')
  const [confirmed, setConfirmed] = useState(false)
  const [purpose, setPurpose] = useState('usage')
  const operation = useOperation(
    `inventory/lot-receipts/${receipt.id}/${mode === 'count' ? 'counts' : mode === 'allocate' ? 'allocations' : 'withdrawals'}`,
    async () => {
      onClose()
      await Promise.all(
        [
          'inventory',
          'inventory-history',
          'inventory-counts',
          'inventory-lot-balance',
          'inventory-lot-receipts',
          'inventory-lot-events',
        ].map((key) => client.invalidateQueries({ queryKey: [key] })),
      )
    },
  )
  return (
    <Modal
      title={`${mode === 'count' ? 'Conteo de lote' : mode === 'allocate' ? 'Asignar existencias' : 'Salida de lote'}: ${receipt.lot_code}`}
      locked={operation.locked}
      onClose={onClose}
    >
      <p>
        Saldo global consultado: {balance.quantity}. Asignado al lote:{' '}
        {receipt.assigned_quantity ?? 'sin verificar'}.
      </p>
      <p>
        {mode === 'count'
          ? 'Registra la cantidad física total del lote. El servidor ajusta el lote y el saldo global por la diferencia, sin modificar otros lotes ni su vencimiento.'
          : mode === 'allocate'
            ? 'Indica la cantidad física total que pertenece a esta recepción. Reclasifica stock existente; no suma existencias ni modifica la recepción original.'
            : 'Retira una cantidad del lote y del saldo global en una sola operación. Una fecha vencida solo permite registrar una baja explícita.'}
      </p>
      <ErrorNotice error={operation.error} />
      <OperationNotice uncertain={operation.uncertain} />
      <fieldset className="form-stack" disabled={operation.locked}>
        <Field
          label={
            mode === 'count'
              ? 'Cantidad física contada del lote'
              : mode === 'allocate'
                ? 'Cantidad física asignada al lote'
                : 'Cantidad que retiras del lote'
          }
        >
          <input
            inputMode="decimal"
            value={quantity}
            onChange={(e) => {
              setQuantity(e.target.value)
              setConfirmed(false)
            }}
          />
        </Field>
        {mode === 'withdraw' && (
          <Field label="Destino de la salida">
            <select
              value={purpose}
              onChange={(e) => {
                setPurpose(e.target.value)
                setConfirmed(false)
              }}
            >
              <option value="usage">Salida manual para uso</option>
              <option value="discard">Baja por vencimiento o merma</option>
            </select>
          </Field>
        )}
        <Field label="Motivo de la operación por lote">
          <textarea maxLength={250} value={reason} onChange={(e) => setReason(e.target.value)} />
        </Field>
        <label>
          <input
            type="checkbox"
            checked={confirmed}
            onChange={(e) => setConfirmed(e.target.checked)}
          />
          Confirmo la cantidad física de esta operación
        </label>
      </fieldset>
      <div className="form-actions">
        <button disabled={operation.locked} onClick={onClose}>
          Volver al lote
        </button>
        <button
          className="button primary"
          disabled={
            operation.isPending ||
            (!operation.uncertain && (!confirmed || quantity === '' || reason.trim().length < 3))
          }
          onClick={() =>
            operation.send({
              revision: balance.revision,
              expected_quantity: balance.quantity,
              lot_revision: receipt.lot_revision,
              expected_lot_quantity: receipt.assigned_quantity ?? '0.0000',
              quantity: quantity.replace(',', '.'),
              reason: reason.trim(),
              confirmed_quantity: confirmed,
              ...(mode === 'withdraw' ? { purpose } : {}),
            })
          }
        >
          {operation.uncertain
            ? 'Reintentar misma operación'
            : mode === 'count'
              ? 'Confirmar conteo de lote'
              : mode === 'allocate'
                ? 'Confirmar asignación'
                : 'Confirmar salida de lote'}
        </button>
      </div>
    </Modal>
  )
}
export function InventoryLotEvents({
  receipt,
  onClose,
}: {
  receipt: LotSnapshot
  onClose: () => void
}) {
  const { session } = useSession()
  const [page, setPage] = useState(1)
  const query = useQuery({
    queryKey: ['inventory-lot-events', receipt.id, page],
    queryFn: () =>
      api<
        CatalogPage<{
          id: number
          kind: string
          purpose: string | null
          before_quantity: string
          after_quantity: string
          reason: string
          actor_id: number
          created_at: string
        }>
      >(`inventory/lot-receipts/${receipt.id}/events?page=${page}`),
  })
  return (
    <Modal title={`Historial de lote: ${receipt.lot_code}`} onClose={onClose}>
      <ErrorNotice error={query.error} />
      {query.isPending && <Loading />}
      {query.data?.data.map((event) => (
        <p key={event.id}>
          {event.kind === 'recover'
            ? 'Recuperación física al lote'
            : event.kind === 'count'
              ? 'Conteo físico de lote'
              : event.kind === 'transfer_in'
                ? 'Traslado recibido'
                : event.kind === 'transfer_out'
                  ? 'Traslado enviado'
                  : event.kind === 'allocate'
                    ? 'Asignación verificada'
                    : event.purpose === 'discard'
                      ? 'Baja'
                      : 'Salida para uso'}{' '}
          · {event.before_quantity} → {event.after_quantity} · {event.reason} · Empleado #
          {event.actor_id} ·{' '}
          {new Date(event.created_at).toLocaleString('es-CO', {
            timeZone: session!.company.timezone,
          })}
        </p>
      ))}
      {query.data?.data.length === 0 && <p>Sin operaciones por lote registradas.</p>}
      {query.data && (
        <Pagination meta={query.data.meta} pending={query.isFetching} onPage={setPage} />
      )}
    </Modal>
  )
}
