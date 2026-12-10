import { useState } from 'react'
import { Link } from 'react-router-dom'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { api } from '../../lib/api'
import { ErrorNotice, Field, Loading, Modal, PageTitle } from '../../components/ui'
import { OperationalBranchPicker, useOperationContext } from '../operations/OperationalBranchPicker'
import { useOperation } from '../operations/useOperation'
import { OperationNotice } from '../operations/OperationNotice'
import { Pagination, useDebounce } from '../catalog/catalog-ui'
import type { CatalogPage } from '../catalog/types'
import { useCan, useSession } from '../auth/SessionProvider'
import { InventoryTransfer } from './InventoryTransfer'
import { InventoryCount } from './InventoryCount'
import { InventoryLots } from './InventoryLots'

type Item = {
  id: number
  name: string
  code: string
  unit: string
  quantity: string
  revision: number
}
type Movement = {
  lot_event?: { inventory_lot_receipt_id: number; purpose: string | null; kind: string } | null
  lot_receipt?: { lot_code: string; expires_on: string | null } | null
  inventory_count_id?: number | null
  inventory_transfer_id?: number | null
  id: number
  direction: string
  quantity: string
  before_quantity: string
  after_quantity: string
  reason: string
  actor_id: number
  created_at: string
}
const units: Record<string, string> = { unit: 'Unidades', kg: 'Kilogramos', l: 'Litros' }
export function InventoryPage() {
  const can = useCan()
  const context = useOperationContext()
  const [branch, setBranch] = useState<number | null>(null)
  const selected = branch ?? context.data?.branches.find((b) => b.is_active)?.id ?? null
  const [page, setPage] = useState(1)
  const [search, setSearch] = useState('')
  const term = useDebounce(search)
  const [editing, setEditing] = useState<Item | 'new' | null>(null)
  const [history, setHistory] = useState<Item | null>(null)
  const [lots, setLots] = useState<{ item: Item; branchId: number } | null>(null)
  const [counting, setCounting] = useState<{ item: Item; branchId: number } | null>(null)
  const [transfer, setTransfer] = useState<{ item: Item; fromBranch: number } | null>(null)
  const query = useQuery({
    queryKey: ['inventory', selected, page, term],
    enabled: !!selected,
    queryFn: () =>
      api<CatalogPage<Item>>(
        `inventory?branch_id=${selected}&page=${page}&search=${encodeURIComponent(term)}`,
      ),
  })
  return (
    <>
      <PageTitle
        eyebrow="CONTROL DE INSUMOS"
        title="Inventario y kardex"
        description="Insumos y movimientos registrados por sucursal. El consumo automático depende de las políticas explícitas de preparación."
        action={
          can('inventory.manage') && (
            <button className="button primary" onClick={() => setEditing('new')}>
              Nuevo insumo
            </button>
          )
        }
      />
      <div className="catalog-toolbar">
        <Link className="button" to="/admin/inventario/reportes">
          Reportes de inventario
        </Link>
        <button
          disabled={query.isFetching || !!editing || !!transfer}
          onClick={() => {
            void query.refetch()
          }}
        >
          Actualizar existencias
        </button>
        <OperationalBranchPicker
          branches={context.data?.branches ?? []}
          value={selected}
          onChange={(id) => {
            setBranch(id)
            setPage(1)
            setHistory(null)
          }}
        />
        <input
          aria-label="Buscar insumos"
          placeholder="Nombre o código"
          value={search}
          onChange={(e) => {
            setSearch(e.target.value)
            setPage(1)
          }}
        />
      </div>
      <ErrorNotice error={query.error || context.error} />
      {query.isPending && <Loading />}
      <section className="panel">
        <table className="data-table">
          <thead>
            <tr>
              <th>Insumo</th>
              <th>Código</th>
              <th>Unidad</th>
              <th>Existencias</th>
              <th>Acciones</th>
            </tr>
          </thead>
          <tbody>
            {query.data?.data.map((item) => (
              <tr key={item.id}>
                <td>{item.name}</td>
                <td>{item.code}</td>
                <td>{units[item.unit]}</td>
                <td>{item.quantity}</td>
                <td>
                  <button onClick={() => setHistory(structuredClone(item))}>
                    Kardex de {item.name}
                  </button>
                  <button
                    disabled={!selected}
                    onClick={() => {
                      if (selected) setLots({ item: structuredClone(item), branchId: selected })
                    }}
                  >
                    Lotes de {item.name}
                  </button>
                  {can('inventory.manage') && (
                    <button
                      disabled={!selected || query.isFetching}
                      onClick={() => {
                        if (selected)
                          setCounting({ item: structuredClone(item), branchId: selected })
                      }}
                    >
                      Contar {item.name}
                    </button>
                  )}
                  {can('inventory.manage') && (
                    <button
                      disabled={!selected}
                      onClick={() => {
                        if (selected)
                          setTransfer({ item: structuredClone(item), fromBranch: selected })
                      }}
                    >
                      Trasladar {item.name}
                    </button>
                  )}
                  {can('inventory.manage') && (
                    <button onClick={() => setEditing(structuredClone(item))}>
                      Movimiento de {item.name}
                    </button>
                  )}
                </td>
              </tr>
            ))}
          </tbody>
        </table>
        {query.data?.data.length === 0 && <p>No hay insumos registrados.</p>}
        {query.data && (
          <Pagination meta={query.data.meta} pending={query.isFetching} onPage={setPage} />
        )}
      </section>
      {editing && selected && (
        <InventoryEditor item={editing} branchId={selected} onClose={() => setEditing(null)} />
      )}
      {lots && <InventoryLots {...lots} onClose={() => setLots(null)} />}
      {counting && <InventoryCount {...counting} onClose={() => setCounting(null)} />}
      {transfer && (
        <InventoryTransfer
          {...transfer}
          branches={context.data?.branches ?? []}
          onClose={() => setTransfer(null)}
        />
      )}
      {history && selected && (
        <History
          key={`${history.id}-${selected}`}
          item={history}
          branchId={selected}
          onClose={() => setHistory(null)}
        />
      )}
    </>
  )
}
function InventoryEditor({
  item,
  branchId,
  onClose,
}: {
  item: Item | 'new'
  branchId: number
  onClose: () => void
}) {
  const client = useQueryClient()
  const [name, setName] = useState('')
  const [code, setCode] = useState('')
  const [unit, setUnit] = useState('unit')
  const [quantity, setQuantity] = useState('')
  const [direction, setDirection] = useState('in')
  const [reason, setReason] = useState('')
  const operation = useOperation(
    item === 'new' ? 'inventory/items' : `inventory/items/${item.id}/movements`,
    async () => {
      onClose()
      await client.invalidateQueries({ queryKey: ['inventory'] })
      await client.invalidateQueries({ queryKey: ['inventory-history'] })
    },
  )
  return (
    <Modal
      title={item === 'new' ? 'Nuevo insumo' : `Movimiento: ${item.name}`}
      locked={operation.locked}
      onClose={onClose}
    >
      <ErrorNotice error={operation.error} />
      <OperationNotice uncertain={operation.uncertain} />
      <form
        onSubmit={(e) => {
          e.preventDefault()
          operation.send(
            item === 'new'
              ? { name: name.trim(), code: code.trim(), unit }
              : {
                  branch_id: branchId,
                  revision: item.revision,
                  expected_quantity: item.quantity,
                  quantity: quantity.replace(',', '.'),
                  direction,
                  reason: reason.trim(),
                },
          )
        }}
      >
        <fieldset className="form-stack" disabled={operation.locked}>
          {item === 'new' ? (
            <>
              <Field label="Nombre del insumo">
                <input
                  required
                  maxLength={120}
                  value={name}
                  onChange={(e) => setName(e.target.value)}
                />
              </Field>
              <Field label="Código del insumo">
                <input
                  required
                  maxLength={40}
                  pattern="[A-Z0-9_-]+"
                  value={code}
                  onChange={(e) => setCode(e.target.value.toUpperCase())}
                />
              </Field>
              <Field label="Unidad del insumo">
                <select value={unit} onChange={(e) => setUnit(e.target.value)}>
                  {Object.entries(units).map(([key, label]) => (
                    <option key={key} value={key}>
                      {label}
                    </option>
                  ))}
                </select>
              </Field>
              <small>La unidad queda fija. No realiza conversiones automáticas.</small>
            </>
          ) : (
            <>
              <p>
                Existencia consultada: {item.quantity} · {units[item.unit]}
              </p>
              <Field label="Tipo de movimiento">
                <select value={direction} onChange={(e) => setDirection(e.target.value)}>
                  <option value="in">Entrada</option>
                  <option value="out">Salida</option>
                </select>
              </Field>
              <Field label="Cantidad del movimiento">
                <input
                  required
                  inputMode="decimal"
                  value={quantity}
                  onChange={(e) => setQuantity(e.target.value)}
                />
              </Field>
              <Field label="Motivo del movimiento">
                <textarea
                  required
                  minLength={3}
                  maxLength={250}
                  value={reason}
                  onChange={(e) => setReason(e.target.value)}
                />
              </Field>
            </>
          )}
        </fieldset>
        <div className="form-actions">
          <button type="button" disabled={operation.locked} onClick={onClose}>
            Volver
          </button>
          <button
            className="button primary"
            disabled={operation.isPending}
            type="submit"
            formNoValidate={operation.uncertain}
          >
            {operation.uncertain ? 'Reintentar mismo registro' : 'Confirmar registro'}
          </button>
        </div>
      </form>
    </Modal>
  )
}
function History({
  item,
  branchId,
  onClose,
}: {
  item: Item
  branchId: number
  onClose: () => void
}) {
  const { session } = useSession()
  const [countPage, setCountPage] = useState(1)
  const counts = useQuery({
    queryKey: ['inventory-counts', item.id, branchId, countPage],
    queryFn: () =>
      api<
        CatalogPage<{
          id: number
          before_quantity: string
          counted_quantity: string
          inventory_lot_receipt_id?: number | null
          lot_before_quantity?: string | null
          lot_counted_quantity?: string | null
          difference: string
          reason: string
          actor_id: number
          created_at: string
        }>
      >(`inventory/items/${item.id}/counts?branch_id=${branchId}&page=${countPage}`),
  })
  const [page, setPage] = useState(1)
  const query = useQuery({
    queryKey: ['inventory-history', item.id, branchId, page],
    queryFn: () =>
      api<CatalogPage<Movement>>(
        `inventory/items/${item.id}/movements?branch_id=${branchId}&page=${page}`,
      ),
  })
  return (
    <Modal title={`Kardex: ${item.name}`} onClose={onClose}>
      <p>{units[item.unit]} · Movimientos registrados, sin borrar historia.</p>
      <ErrorNotice error={query.error || counts.error} />
      {query.isPending && <Loading />}
      <table className="data-table">
        <thead>
          <tr>
            <th>Movimiento</th>
            <th>Antes</th>
            <th>Después</th>
            <th>Motivo / responsable</th>
          </tr>
        </thead>
        <tbody>
          {query.data?.data.map((row) => (
            <tr key={row.id}>
              <td>
                {row.direction === 'in' ? 'Entrada' : 'Salida'} {row.quantity}
              </td>
              <td>{row.before_quantity}</td>
              <td>{row.after_quantity}</td>
              <td>
                {row.reason} · Empleado #{row.actor_id}
                {row.lot_receipt ? ` · Lote ${row.lot_receipt.lot_code}` : ''}
                {row.lot_event
                  ? ` · ${row.lot_event.kind === 'count' ? 'Conteo de lote' : row.lot_event.kind === 'transfer_in' ? 'Entrada por traslado de lote' : 'Salida de lote'} #${row.lot_event.inventory_lot_receipt_id}${row.lot_event.purpose === 'discard' ? ' (baja)' : ''}`
                  : ''}
                {row.inventory_count_id ? ` · Conteo #${row.inventory_count_id}` : ''}
                {row.inventory_transfer_id ? ` · Traslado #${row.inventory_transfer_id}` : ''}
                <br />
                {new Date(row.created_at).toLocaleString('es-CO', {
                  timeZone: session!.company.timezone,
                })}
              </td>
            </tr>
          ))}
        </tbody>
      </table>
      {query.data?.data.length === 0 && <p>Sin movimientos registrados.</p>}
      {query.data && (
        <Pagination meta={query.data.meta} pending={query.isFetching} onPage={setPage} />
      )}
      <h3>Conteos físicos</h3>
      {counts.isPending && <Loading />}
      {counts.data?.data.map((count) => (
        <p key={count.id}>
          Conteo #{count.id} ·{' '}
          {count.inventory_lot_receipt_id
            ? `Lote #${count.inventory_lot_receipt_id}: ${count.lot_before_quantity} → ${count.lot_counted_quantity} · Global calculado`
            : 'Antes'}
          : {count.before_quantity} → {count.counted_quantity} · Diferencia: {count.difference} ·{' '}
          {count.reason} · Empleado #{count.actor_id}
          {' · '}
          {new Date(count.created_at).toLocaleString('es-CO', {
            timeZone: session!.company.timezone,
          })}
        </p>
      ))}
      {counts.data?.data.length === 0 && <p>Sin conteos registrados.</p>}
      {counts.data && (
        <Pagination meta={counts.data.meta} pending={counts.isFetching} onPage={setCountPage} />
      )}
    </Modal>
  )
}
