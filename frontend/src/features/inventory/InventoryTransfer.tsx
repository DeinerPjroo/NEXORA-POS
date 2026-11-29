import { useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { api } from '../../lib/api'
import { ErrorNotice, Field, Modal } from '../../components/ui'
import { useOperation } from '../operations/useOperation'
import { OperationNotice } from '../operations/OperationNotice'
export function InventoryTransfer({
  item,
  fromBranch,
  branches,
  onClose,
  lot,
}: {
  item: { id: number; name: string; quantity: string; revision: number }
  fromBranch: number
  branches: { id: number; name: string; is_active: boolean }[]
  onClose: () => void
  lot?: {
    id: number
    lot_code: string
    assigned_quantity: string | null
    lot_revision: number
    expires_on?: string | null
    timezone?: string
  }
}) {
  const client = useQueryClient()
  const [destination, setDestination] = useState('')
  const [quantity, setQuantity] = useState('')
  const [reason, setReason] = useState('')
  const [confirmed, setConfirmed] = useState(false)
  const balance = useQuery({
    queryKey: ['inventory-destination', item.id, destination],
    enabled: !!destination,
    queryFn: () =>
      api<{ data: { quantity: string; revision: number } }>(
        `inventory/items/${item.id}/balance?branch_id=${destination}`,
      ),
    refetchOnWindowFocus: false,
    staleTime: Infinity,
    refetchOnMount: 'always',
  })
  const operation = useOperation(
    lot ? `inventory/lot-receipts/${lot.id}/transfers` : `inventory/items/${item.id}/transfers`,
    async () => {
      onClose()
      await client.invalidateQueries({ queryKey: ['inventory'] })
      await client.invalidateQueries({ queryKey: ['inventory-history'] })
      await client.invalidateQueries({ queryKey: ['inventory-destination'] })
      await Promise.all(
        ['inventory-lot-receipts', 'inventory-lot-balance', 'inventory-lot-events'].map((key) =>
          client.invalidateQueries({ queryKey: [key] }),
        ),
      )
    },
  )
  return (
    <Modal
      title={lot ? `Traslado de lote: ${lot.lot_code}` : `Traslado: ${item.name}`}
      locked={operation.locked}
      onClose={onClose}
    >
      <p>
        Registra un traslado físico ya completado. Descuenta en origen y suma en destino en una sola
        operación; no gestiona mercancía en tránsito.
      </p>
      <p>
        Origen: {branches.find((b) => b.id === fromBranch)?.name} · Existencias consultadas:{' '}
        {item.quantity}
      </p>
      <ErrorNotice error={operation.error || balance.error} />
      {lot && (
        <p>
          Lote: {lot.lot_code} · Asignado: {lot.assigned_quantity} · Vencimiento:{' '}
          {lot.expires_on ?? 'sin fecha registrada'} · {lot.timezone}. Estos datos se conservan en
          destino.
        </p>
      )}
      <OperationNotice uncertain={operation.uncertain} />
      <fieldset disabled={operation.locked} className="form-stack">
        <Field label="Sucursal de destino">
          <select
            value={destination}
            onChange={(e) => {
              setDestination(e.target.value)
              setConfirmed(false)
            }}
          >
            <option value="">Selecciona otra sucursal</option>
            {branches
              .filter((b) => b.is_active && b.id !== fromBranch)
              .map((b) => (
                <option key={b.id} value={b.id}>
                  {b.name}
                </option>
              ))}
          </select>
        </Field>
        {balance.data && <p>Existencias consultadas en destino: {balance.data.data.quantity}</p>}
        <Field label="Cantidad a trasladar">
          <input
            inputMode="decimal"
            value={quantity}
            onChange={(e) => {
              setQuantity(e.target.value)
              setConfirmed(false)
            }}
          />
        </Field>
        <Field label="Motivo del traslado">
          <textarea maxLength={250} value={reason} onChange={(e) => setReason(e.target.value)} />
        </Field>
        <label>
          <input
            type="checkbox"
            checked={confirmed}
            onChange={(e) => setConfirmed(e.target.checked)}
          />
          Confirmo que el traslado físico ya se realizó
        </label>
      </fieldset>
      <div className="form-actions">
        <button disabled={operation.locked} onClick={onClose}>
          Volver
        </button>
        <button
          className="button primary"
          disabled={
            operation.isPending ||
            (!operation.uncertain &&
              (!confirmed ||
                !destination ||
                !balance.data ||
                balance.isFetching ||
                !quantity ||
                reason.trim().length < 3))
          }
          onClick={() =>
            operation.send({
              ...(lot
                ? {
                    revision: item.revision,
                    expected_quantity: item.quantity,
                    lot_revision: lot.lot_revision,
                    expected_lot_quantity: lot.assigned_quantity ?? '0.0000',
                  }
                : {
                    from_branch_id: fromBranch,
                    from_revision: item.revision,
                    from_quantity: item.quantity,
                  }),
              to_branch_id: Number(destination),
              to_revision: balance.data?.data.revision,
              to_quantity: balance.data?.data.quantity,
              quantity: quantity.replace(',', '.'),
              reason: reason.trim(),
              confirmed_handover: confirmed,
            })
          }
        >
          {operation.uncertain ? 'Reintentar mismo traslado' : 'Confirmar traslado'}
        </button>
      </div>
    </Modal>
  )
}
