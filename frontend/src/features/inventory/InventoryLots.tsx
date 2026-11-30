import { useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { api } from '../../lib/api'
import { ErrorNotice, Field, Loading, Modal } from '../../components/ui'
import { useSession, useCan } from '../auth/SessionProvider'
import { useOperation } from '../operations/useOperation'
import { OperationNotice } from '../operations/OperationNotice'
import { Pagination } from '../catalog/catalog-ui'
import type { CatalogPage } from '../catalog/types'
import { InventoryLotAction, InventoryLotEvents, type LotSnapshot } from './InventoryLotAction'
import { InventoryTransfer } from './InventoryTransfer'
import { useOperationContext } from '../operations/OperationalBranchPicker'
type Balance = { quantity: string; revision: number; unassigned_quantity?: string }
type Receipt = {
  inventory_transfer_id?: number | null
  assigned_quantity: string | null
  lot_revision: number
  id: number
  lot_code: string
  expires_on: string | null
  quantity: string
  unit: string
  timezone: string
  expiry_status: 'unknown' | 'expired' | 'today' | 'soon' | 'dated'
}
const labels = {
  unknown: 'Sin vencimiento registrado',
  expired: 'Fecha vencida',
  today: 'Vence hoy',
  soon: 'Vence en los próximos 7 días',
  dated: 'Vence después de 7 días',
}
export function InventoryLots({
  item,
  branchId,
  onClose,
}: {
  item: { id: number; name: string; unit: string }
  branchId: number
  onClose: () => void
}) {
  const { session } = useSession()
  const can = useCan()
  const client = useQueryClient()
  const context = useOperationContext()
  const [timezone] = useState(session!.company.timezone)
  const [page, setPage] = useState(1)
  const [editing, setEditing] = useState<Balance | null>(null)
  const [action, setAction] = useState<{
    receipt: LotSnapshot
    balance: Balance
    mode: 'allocate' | 'withdraw' | 'count'
  } | null>(null)
  const [history, setHistory] = useState<LotSnapshot | null>(null)
  const [transfer, setTransfer] = useState<{ receipt: Receipt; balance: Balance } | null>(null)
  const [code, setCode] = useState('')
  const [date, setDate] = useState('')
  const [quantity, setQuantity] = useState('')
  const [reason, setReason] = useState('')
  const [confirmed, setConfirmed] = useState(false)
  const balance = useQuery({
    queryKey: ['inventory-lot-balance', item.id, branchId],
    queryFn: () =>
      api<{ data: Balance }>(`inventory/items/${item.id}/balance?branch_id=${branchId}`),
    refetchOnWindowFocus: false,
  })
  const receipts = useQuery({
    queryKey: ['inventory-lot-receipts', item.id, branchId, page],
    queryFn: () =>
      api<CatalogPage<Receipt>>(
        `inventory/items/${item.id}/lot-receipts?branch_id=${branchId}&page=${page}`,
      ),
  })
  const operation = useOperation(`inventory/items/${item.id}/lot-receipts`, async () => {
    setEditing(null)
    setPage(1)
    await Promise.all(
      ['inventory', 'inventory-history', 'inventory-lot-balance', 'inventory-lot-receipts'].map(
        (key) => client.invalidateQueries({ queryKey: [key] }),
      ),
    )
  })
  return (
    <Modal
      title={`Recepciones por lote: ${item.name}`}
      locked={operation.locked || !!action || !!history || !!transfer}
      onClose={onClose}
    >
      <p>
        Recibido conserva la entrada original. La existencia asignada requiere verificación física
        explícita; no se deduce del historial. Los traslados por lote conservan código, vencimiento
        y zona de registro.
      </p>
      <ErrorNotice error={operation.error || receipts.error || balance.error} />
      <OperationNotice uncertain={operation.uncertain} />
      {!editing ? (
        <>
          {can('inventory.manage') && (
            <button
              disabled={!balance.data || balance.isFetching}
              onClick={() => {
                if (balance.data) {
                  setEditing(structuredClone(balance.data.data))
                  setCode('')
                  setDate('')
                  setQuantity('')
                  setReason('')
                  setConfirmed(false)
                }
              }}
            >
              Registrar entrada con lote
            </button>
          )}
          {receipts.isPending && <Loading />}
          {balance.data && (
            <p>
              Existencia global sin asignar: {balance.data.data.unassigned_quantity ?? '—'}{' '}
              {item.unit}
            </p>
          )}
          <table className="data-table">
            <thead>
              <tr>
                <th>Lote / recepción</th>
                <th>Cantidad recibida</th>
                <th>Vencimiento declarado</th>
                <th>Existencia asignada / acciones</th>
              </tr>
            </thead>
            <tbody>
              {receipts.data?.data.map((row) => (
                <tr key={row.id}>
                  <td>
                    {row.lot_code} · #{row.id}
                    {row.inventory_transfer_id
                      ? ` · Desde traslado #${row.inventory_transfer_id}`
                      : ''}
                  </td>
                  <td>
                    {row.quantity} {row.unit === 'unit' ? 'unidades' : row.unit}
                  </td>
                  <td>
                    {row.expires_on ?? '—'} · {labels[row.expiry_status]}
                    <br />
                    {row.timezone}
                  </td>
                  <td>
                    {row.assigned_quantity ?? 'Sin verificar'}
                    <br />
                    {can('inventory.manage') && (
                      <>
                        <button
                          disabled={!balance.data || balance.isFetching}
                          onClick={() => {
                            if (balance.data)
                              setAction({
                                receipt: structuredClone(row),
                                balance: structuredClone(balance.data.data),
                                mode: 'allocate',
                              })
                          }}
                        >
                          Asignar {row.lot_code}
                        </button>
                        <button
                          disabled={
                            !balance.data ||
                            balance.isFetching ||
                            row.assigned_quantity === null ||
                            row.assigned_quantity === '0.0000'
                          }
                          onClick={() => {
                            if (balance.data)
                              setAction({
                                receipt: structuredClone(row),
                                balance: structuredClone(balance.data.data),
                                mode: 'withdraw',
                              })
                          }}
                        >
                          Retirar {row.lot_code}
                        </button>
                        <button
                          disabled={
                            !balance.data || balance.isFetching || row.assigned_quantity === null
                          }
                          onClick={() => {
                            if (balance.data)
                              setAction({
                                receipt: structuredClone(row),
                                balance: structuredClone(balance.data.data),
                                mode: 'count',
                              })
                          }}
                        >
                          Contar lote {row.lot_code}
                        </button>
                        <button
                          disabled={
                            !balance.data ||
                            balance.isFetching ||
                            row.assigned_quantity === null ||
                            row.assigned_quantity === '0.0000'
                          }
                          onClick={() => {
                            if (balance.data)
                              setTransfer({
                                receipt: structuredClone(row),
                                balance: structuredClone(balance.data.data),
                              })
                          }}
                        >
                          Trasladar lote {row.lot_code}
                        </button>
                      </>
                    )}
                    <button onClick={() => setHistory(structuredClone(row))}>
                      Historial de {row.lot_code}
                    </button>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
          {receipts.data?.data.length === 0 && (
            <p>
              Sin recepciones con lote. Las existencias anteriores no reciben lotes ni fechas
              automáticamente.
            </p>
          )}
          {receipts.data && (
            <Pagination meta={receipts.data.meta} pending={receipts.isFetching} onPage={setPage} />
          )}
        </>
      ) : (
        <>
          <p>
            Existencias consultadas: {editing.quantity}{' '}
            {item.unit === 'unit' ? 'unidades' : item.unit}. Esta entrada suma la cantidad recibida
            al inventario de la sucursal.
          </p>
          <fieldset className="form-stack" disabled={operation.locked}>
            <Field label="Código del lote">
              <input maxLength={80} value={code} onChange={(e) => setCode(e.target.value)} />
            </Field>
            <Field label="Cantidad recibida del lote">
              <input
                inputMode="decimal"
                value={quantity}
                onChange={(e) => {
                  setQuantity(e.target.value)
                  setConfirmed(false)
                }}
              />
            </Field>
            <Field label="Fecha de vencimiento">
              <input type="date" value={date} onChange={(e) => setDate(e.target.value)} />
            </Field>
            <small>Opcional. Las fechas conservan la zona de registro: {timezone}.</small>
            <Field label="Motivo de la recepción">
              <textarea
                maxLength={250}
                value={reason}
                onChange={(e) => setReason(e.target.value)}
              />
            </Field>
            <label>
              <input
                type="checkbox"
                checked={confirmed}
                onChange={(e) => setConfirmed(e.target.checked)}
              />
              Confirmo que recibí físicamente esta cantidad
            </label>
          </fieldset>
          <div className="form-actions">
            <button disabled={operation.locked} onClick={() => setEditing(null)}>
              Volver a recepciones
            </button>
            <button
              className="button primary"
              disabled={
                operation.isPending ||
                (!operation.uncertain &&
                  (!confirmed || !quantity || !code.trim() || reason.trim().length < 3))
              }
              onClick={() =>
                operation.send({
                  branch_id: branchId,
                  revision: editing.revision,
                  expected_quantity: editing.quantity,
                  quantity: quantity.replace(',', '.'),
                  lot_code: code.trim(),
                  expires_on: date || null,
                  expected_timezone: timezone,
                  confirmed_received: confirmed,
                  reason: reason.trim(),
                })
              }
            >
              {operation.uncertain ? 'Reintentar misma recepción' : 'Confirmar entrada con lote'}
            </button>
          </div>
        </>
      )}
      {action && <InventoryLotAction {...action} onClose={() => setAction(null)} />}
      {history && <InventoryLotEvents receipt={history} onClose={() => setHistory(null)} />}
      {transfer && (
        <InventoryTransfer
          item={{
            ...item,
            quantity: transfer.balance.quantity,
            revision: transfer.balance.revision,
          }}
          fromBranch={branchId}
          lot={transfer.receipt}
          branches={context.data?.branches ?? []}
          onClose={() => setTransfer(null)}
        />
      )}
    </Modal>
  )
}
