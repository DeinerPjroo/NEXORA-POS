import { useState } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import { ErrorNotice, Field, Modal } from '../../components/ui'
import { useOperation } from '../operations/useOperation'
import { OperationNotice } from '../operations/OperationNotice'
export function InventoryCount({
  item,
  branchId,
  onClose,
}: {
  item: { id: number; name: string; quantity: string; revision: number; unit: string }
  branchId: number
  onClose: () => void
}) {
  const client = useQueryClient()
  const [counted, setCounted] = useState('')
  const [reason, setReason] = useState('')
  const [confirmed, setConfirmed] = useState(false)
  const operation = useOperation(`inventory/items/${item.id}/counts`, async () => {
    onClose()
    await client.invalidateQueries({ queryKey: ['inventory'] })
    await client.invalidateQueries({ queryKey: ['inventory-history'] })
    await client.invalidateQueries({ queryKey: ['inventory-counts'] })
  })
  return (
    <Modal title={`Conteo físico: ${item.name}`} locked={operation.locked} onClose={onClose}>
      <p>
        Existencia consultada:{' '}
        <strong>
          {item.quantity} {item.unit === 'unit' ? 'unidades' : item.unit}
        </strong>
        . Registra la cantidad física total, no una entrada o salida. El servidor calcula y registra
        la diferencia.
      </p>
      <p>Si coincide, se conserva el conteo sin inventar un movimiento de cantidad cero.</p>
      <ErrorNotice error={operation.error} />
      <OperationNotice uncertain={operation.uncertain} />
      <fieldset className="form-stack" disabled={operation.locked}>
        <Field label="Cantidad física contada">
          <input
            inputMode="decimal"
            value={counted}
            onChange={(e) => {
              setCounted(e.target.value)
              setConfirmed(false)
            }}
          />
        </Field>
        <Field label="Motivo del conteo">
          <textarea maxLength={250} value={reason} onChange={(e) => setReason(e.target.value)} />
        </Field>
        <label>
          <input
            type="checkbox"
            checked={confirmed}
            onChange={(e) => setConfirmed(e.target.checked)}
          />
          Confirmo que realicé el conteo físico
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
            (!operation.uncertain && (!confirmed || counted === '' || reason.trim().length < 3))
          }
          onClick={() =>
            operation.send({
              branch_id: branchId,
              revision: item.revision,
              expected_quantity: item.quantity,
              counted_quantity: counted.replace(',', '.'),
              reason: reason.trim(),
              confirmed_count: confirmed,
            })
          }
        >
          {operation.uncertain ? 'Reintentar mismo conteo' : 'Confirmar conteo'}
        </button>
      </div>
    </Modal>
  )
}
