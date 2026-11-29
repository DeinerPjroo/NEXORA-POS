import { useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { api } from '../../lib/api'
import { ErrorNotice, Field, Loading, Modal } from '../../components/ui'
import { useOperation } from '../operations/useOperation'
import { OperationNotice } from '../operations/OperationNotice'
type Deadline = { revision: number; minutes: number | null }
export function DeliveryDeadline({ branchId, onClose }: { branchId: number; onClose: () => void }) {
  const query = useQuery({
    queryKey: ['delivery-deadline', branchId],
    queryFn: () => api<{ data: Deadline }>(`deliveries/deadline-settings?branch_id=${branchId}`),
  })
  if (!query.data)
    return (
      <Modal title="Plazo de nuevos domicilios" onClose={onClose}>
        {query.isPending && <Loading />}
        <ErrorNotice error={query.error} />
        <button onClick={onClose}>Volver</button>
      </Modal>
    )
  return <Editor branchId={branchId} initial={query.data.data} onClose={onClose} />
}
function Editor({
  branchId,
  initial,
  onClose,
}: {
  branchId: number
  initial: Deadline
  onClose: () => void
}) {
  const client = useQueryClient()
  const [minutes, setMinutes] = useState(initial.minutes === null ? '' : String(initial.minutes))
  const [reason, setReason] = useState('')
  const [revision] = useState(initial.revision)
  const operation = useOperation(
    'deliveries/deadline-settings',
    async () => {
      onClose()
      await client.invalidateQueries({ queryKey: ['delivery-deadline', branchId] })
    },
    'PUT',
  )
  return (
    <Modal title="Plazo de nuevos domicilios" locked={operation.locked} onClose={onClose}>
      <p>
        Tiempo desde el registro hasta la entrega al cliente. Aplica solo a nuevos pedidos; cada
        pedido conserva su plazo original.
      </p>
      <ErrorNotice error={operation.error} />
      <OperationNotice uncertain={operation.uncertain} />
      <fieldset className="form-stack" disabled={operation.locked}>
        <Field label="Plazo en minutos">
          <input
            type="number"
            min={1}
            max={1440}
            value={minutes}
            onChange={(e) => setMinutes(e.target.value)}
          />
        </Field>
        <small>1 a 1440 minutos. Deja vacío para desactivar en nuevos pedidos.</small>
        <Field label="Motivo del cambio de plazo">
          <textarea maxLength={250} value={reason} onChange={(e) => setReason(e.target.value)} />
        </Field>
      </fieldset>
      <div className="form-actions">
        <button disabled={operation.locked} onClick={onClose}>
          Volver
        </button>
        <button
          disabled={
            operation.isPending ||
            (!operation.uncertain &&
              (reason.trim().length < 3 ||
                (!!minutes &&
                  (!Number.isInteger(Number(minutes)) ||
                    Number(minutes) < 1 ||
                    Number(minutes) > 1440))))
          }
          onClick={() =>
            operation.send({
              branch_id: branchId,
              revision,
              minutes: minutes ? Number(minutes) : null,
              reason: reason.trim(),
            })
          }
        >
          {operation.uncertain ? 'Reintentar mismo plazo' : 'Guardar plazo'}
        </button>
      </div>
    </Modal>
  )
}
