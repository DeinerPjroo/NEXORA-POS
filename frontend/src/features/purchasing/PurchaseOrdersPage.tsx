import { PurchaseReceiveForm } from './PurchaseReceiveForm'
import { PurchasePayable } from './PurchasePayable'
import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { api } from '../../lib/api'
import { formatMoney } from '../../lib/money'
import { ErrorNotice, Field, Modal, PageTitle } from '../../components/ui'
import { Pagination, useDebounce } from '../catalog/catalog-ui'
import type { CatalogPage } from '../catalog/types'
import { OperationalBranchPicker } from '../operations/OperationalBranchPicker'
import type { OperationalBranch } from '../operations/types'
import { useCan, useSession } from '../auth/SessionProvider'
import { useOperation } from '../operations/useOperation'
import { OperationNotice } from '../operations/OperationNotice'

const purchaseStates: Record<string, string> = {
  registered: 'Registrada',
  cancelled: 'Anulada',
  partially_received: 'Recibida parcialmente',
  received: 'Recibida',
}

type Line = {
  inventory_item_id: number
  item_name: string
  unit: string
  quantity: string
  unit_cost: string
  base_amount: string
}
type Order = {
  id: number
  currency: string
  base_total: string
  supplier_snapshot: { name: string; code: string; tax_id?: string }
  reference: string | null
  notes: string | null
  created_at: string
  lines?: Line[]
  status: string
  state_revision: number
  receipt_progress?: {
    id: number
    name: string
    unit: string
    ordered_quantity: string
    received_quantity: string
    remaining_quantity: string
  }[]
  events?: {
    id: number
    kind: string
    revision: number
    actor_id: number
    reason: string
    created_at: string
  }[]
}
type Draft = {
  branch_id: number
  supplier_id: number
  supplier_revision: number
  currency: string
  reference: string | null
  notes: string | null
  reason: string
  items: { inventory_item_id: number; quantity: string; unit_cost: string }[]
}
type Plan = {
  base_total: string
  currency: string
  basis: string
  supplier_snapshot: Order['supplier_snapshot']
  lines: Line[]
}
type Item = { id: number; name: string; unit: string }
type Supplier = { id: number; name: string; code: string; revision: number }
export function PurchaseOrdersPage() {
  const can = useCan()
  const context = useQuery({
    queryKey: ['purchase-context'],
    queryFn: () =>
      api<{ branches: OperationalBranch[]; currency: string }>('purchase-orders/context'),
  })
  const [branch, setBranch] = useState<number | null>(null)
  const selected = branch ?? context.data?.branches[0]?.id ?? null
  const [page, setPage] = useState(1)
  const [creating, setCreating] = useState<{ branch: number; currency: string } | null>(null)
  const [detail, setDetail] = useState<number | null>(null)
  const q = useQuery({
    queryKey: ['purchase-orders', selected, page],
    enabled: !!selected,
    queryFn: () => api<CatalogPage<Order>>(`purchase-orders?branch_id=${selected}&page=${page}`),
  })
  return (
    <>
      <PageTitle
        eyebrow="NEXORA ADMIN · COMPRAS"
        title="Órdenes de compra"
        description="Importes base cotizados. Registrar una orden no recibe mercancía, no crea deuda y no registra pagos."
        action={
          can('purchases.manage') &&
          can('suppliers.view') &&
          can('inventory.view') &&
          selected &&
          context.data ? (
            <button
              className="button primary"
              onClick={() => setCreating({ branch: selected, currency: context.data.currency })}
            >
              Nueva orden de compra
            </button>
          ) : undefined
        }
      />
      <div className="catalog-toolbar">
        <OperationalBranchPicker
          branches={context.data?.branches ?? []}
          value={selected}
          onChange={(id) => {
            setBranch(id)
            setPage(1)
          }}
        />
        <button disabled={q.isFetching} onClick={() => void q.refetch()}>
          Actualizar
        </button>
      </div>
      <ErrorNotice error={context.error ?? q.error} />
      <div className="table-scroll">
        <table>
          <thead>
            <tr>
              <th>Orden</th>
              <th>Proveedor registrado</th>
              <th>Referencia</th>
              <th>Importe base</th>
              <th>Estado</th>
              <th>Acciones</th>
            </tr>
          </thead>
          <tbody>
            {q.data?.data.map((o) => (
              <tr key={o.id}>
                <td>#{o.id}</td>
                <td>{o.supplier_snapshot.name}</td>
                <td>{o.reference ?? 'Sin referencia'}</td>
                <td>{formatMoney(o.base_total, o.currency)}</td>
                <td>{purchaseStates[o.status] ?? o.status}</td>
                <td>
                  <button onClick={() => setDetail(o.id)}>Consultar orden</button>
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
      {q.data && !q.data.data.length && <p>Sin órdenes registradas en esta sucursal.</p>}
      {q.data && <Pagination meta={q.data.meta} onPage={setPage} pending={q.isFetching} />}
      {creating && <PurchaseEditor {...creating} onClose={() => setCreating(null)} />}
      {detail && <PurchaseDetail id={detail} onClose={() => setDetail(null)} />}
    </>
  )
}
function Lines({ lines, currency }: { lines: Line[]; currency: string }) {
  return (
    <div className="table-scroll">
      <table>
        <thead>
          <tr>
            <th>Insumo</th>
            <th>Cantidad base</th>
            <th>Costo unitario</th>
            <th>Importe base</th>
          </tr>
        </thead>
        <tbody>
          {lines.map((l) => (
            <tr key={l.inventory_item_id}>
              <td>{l.item_name}</td>
              <td>
                {l.quantity} {l.unit}
              </td>
              <td>
                {l.unit_cost} {currency}
              </td>
              <td>{formatMoney(l.base_amount, currency)}</td>
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  )
}
export function PurchaseDetail({ id, onClose }: { id: number; onClose: () => void }) {
  const can = useCan()
  const { session } = useSession()
  const client = useQueryClient()
  const [receiving, setReceiving] = useState(false)
  const [payableEditing, setPayableEditing] = useState(false)
  const [payableBusy, setPayableBusy] = useState(false)
  const [receiptBusy, setReceiptBusy] = useState(false)
  const [receiptPage, setReceiptPage] = useState(1)
  const receipts = useQuery({
    queryKey: ['purchase-receipts', id, receiptPage],
    queryFn: () =>
      api<
        CatalogPage<{
          id: number
          reference: string | null
          reason: string
          actor_id: number
          lines: {
            id: number
            item_name: string
            quantity: string
            unit: string
            inventory_movement_id: number
            lot_receipt?: {
              id: number
              lot_code: string
              expires_on: string | null
              timezone: string
            } | null
          }[]
        }>
      >(`purchase-orders/${id}/receipts?page=${receiptPage}`),
  })
  const [cancelRevision, setCancelRevision] = useState<number | null>(null)
  const [reason, setReason] = useState('')
  const operation = useOperation(`purchase-orders/${id}/cancel`, async () => {
    setCancelRevision(null)
    setReason('')
    await Promise.all([
      client.invalidateQueries({ queryKey: ['purchase-order', id] }),
      client.invalidateQueries({ queryKey: ['purchase-orders'] }),
    ])
  })
  const q = useQuery({
    queryKey: ['purchase-order', id],
    enabled: !receiving && !payableEditing && cancelRevision === null && !operation.locked,
    refetchOnWindowFocus: false,
    refetchOnReconnect: false,
    queryFn: ({ signal }) => api<{ data: Order }>(`purchase-orders/${id}`, { signal }),
  })
  return (
    <Modal
      title={`Orden de compra #${id}`}
      onClose={onClose}
      locked={operation.locked || receiptBusy || payableBusy}
    >
      <ErrorNotice error={q.error ?? operation.error} />
      <OperationNotice uncertain={operation.uncertain} />
      {(q.error || operation.error) && !operation.uncertain && (
        <button
          type="button"
          disabled={q.isFetching || receiving || payableEditing || receiptBusy || operation.locked}
          onClick={() => {
            setCancelRevision(null)
            setReason('')
            operation.reset()
            void q.refetch()
          }}
        >
          Actualizar detalle
        </button>
      )}
      {q.data && !q.error && (
        <>
          <strong>
            {q.data.data.supplier_snapshot.name} · {q.data.data.supplier_snapshot.code}
          </strong>
          <p>
            {q.data.data.reference} · {q.data.data.notes}
          </p>
          <Lines lines={q.data.data.lines ?? []} currency={q.data.data.currency} />
          <strong>Importe base: {formatMoney(q.data.data.base_total, q.data.data.currency)}</strong>
          <p role="status">Estado: {purchaseStates[q.data.data.status] ?? q.data.data.status}</p>
          <p>
            Los importes originales se conservan. Las recepciones registradas se muestran debajo;
            recibir mercancía no registra factura, deuda ni pago.
          </p>
          {q.data.data.events?.map((event) => (
            <p key={event.id}>
              {event.kind === 'cancelled'
                ? 'Anulación'
                : (purchaseStates[event.kind] ?? event.kind)}{' '}
              · {event.reason} · Empleado #{event.actor_id} ·{' '}
              {new Date(event.created_at).toLocaleString('es-CO', {
                timeZone: session?.company.timezone,
              })}
            </p>
          ))}
          {can('purchases.cancel') &&
            q.data.data.status === 'registered' &&
            !receiving &&
            !payableEditing &&
            cancelRevision === null && (
              <button
                type="button"
                disabled={q.isFetching || operation.locked}
                onClick={() => setCancelRevision(q.data.data.state_revision)}
              >
                Anular orden
              </button>
            )}
          {q.data.data.receipt_progress && (
            <div className="table-scroll">
              <table>
                <thead>
                  <tr>
                    <th>Insumo</th>
                    <th>Pedido</th>
                    <th>Recibido</th>
                    <th>Pendiente</th>
                  </tr>
                </thead>
                <tbody>
                  {q.data.data.receipt_progress.map((l) => (
                    <tr key={l.id}>
                      <td>
                        {l.name} ({l.unit})
                      </td>
                      <td>{l.ordered_quantity}</td>
                      <td>{l.received_quantity}</td>
                      <td>{l.remaining_quantity}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
          {can('purchases.receive') &&
            can('inventory.manage') &&
            can('inventory.view') &&
            ['registered', 'partially_received'].includes(q.data.data.status) &&
            cancelRevision === null &&
            !payableEditing &&
            !receiving && (
              <button
                type="button"
                disabled={q.isFetching || operation.locked}
                onClick={() => setReceiving(true)}
              >
                Recibir mercancía
              </button>
            )}
          {receiving && (
            <PurchaseReceiveForm
              orderId={id}
              onDone={() => setReceiving(false)}
              onBusy={setReceiptBusy}
            />
          )}
          {can('payables.view') && !receiving && cancelRevision === null && (
            <PurchasePayable
              contextBusy={q.isFetching}
              orderId={id}
              revision={q.data.data.state_revision}
              currency={q.data.data.currency}
              allowed={
                ['partially_received', 'received'].includes(q.data.data.status) && !q.isFetching
              }
              onEditing={setPayableEditing}
              onBusy={setPayableBusy}
            />
          )}
          <ErrorNotice error={receipts.error} />
          {receipts.data?.data.map((r) => (
            <section key={r.id}>
              <strong>
                Recepción #{r.id} · {r.reference ?? 'Sin referencia'}
              </strong>
              <p>
                {r.reason} · Empleado #{r.actor_id}
              </p>
              {r.lines.map((l) => (
                <p key={l.id}>
                  {l.item_name}: {l.quantity} {l.unit} · Movimiento #{l.inventory_movement_id} ·{' '}
                  {l.lot_receipt
                    ? `Lote ${l.lot_receipt.lot_code} · Vence ${l.lot_receipt.expires_on?.slice(0, 10) ?? 'Sin fecha'} (${l.lot_receipt.timezone})`
                    : 'Sin lote'}
                </p>
              ))}
            </section>
          ))}
          {receipts.data && receipts.data.meta.total > 0 && (
            <Pagination
              meta={receipts.data.meta}
              pending={receipts.isFetching}
              onPage={setReceiptPage}
            />
          )}
          {cancelRevision !== null && (
            <form
              className="form-stack"
              onSubmit={(e) => {
                e.preventDefault()
                operation.send({ revision: cancelRevision, reason })
              }}
            >
              <p>
                ¿Anular esta orden de compra? Sus importes y productos permanecerán en el historial.
              </p>
              <fieldset disabled={operation.locked}>
                <Field label="Motivo de anulación">
                  <textarea
                    required
                    minLength={3}
                    maxLength={250}
                    value={reason}
                    onChange={(e) => setReason(e.target.value)}
                  />
                </Field>
              </fieldset>
              <div className="form-actions">
                <button
                  type="button"
                  disabled={operation.locked}
                  onClick={() => {
                    setCancelRevision(null)
                    setReason('')
                  }}
                >
                  Volver
                </button>
                <button className="button primary" disabled={operation.isPending}>
                  {operation.uncertain ? 'Reintentar exactamente' : 'Confirmar anulación'}
                </button>
              </div>
            </form>
          )}
        </>
      )}
    </Modal>
  )
}
function PurchaseEditor({
  branch,
  currency,
  onClose,
}: {
  branch: number
  currency: string
  onClose: () => void
}) {
  const [supplierSearch, setSupplierSearch] = useState('')
  const supplierTerm = useDebounce(supplierSearch)
  const suppliers = useQuery({
    queryKey: ['suppliers', 'purchase-picker', supplierTerm],
    queryFn: () =>
      api<CatalogPage<Supplier>>(
        `suppliers?status=active&search=${encodeURIComponent(supplierTerm)}`,
      ),
  })
  const [supplier, setSupplier] = useState<Supplier | null>(null)
  const [search, setSearch] = useState('')
  const term = useDebounce(search)
  const items = useQuery({
    queryKey: ['purchase-items', branch, term],
    queryFn: () =>
      api<CatalogPage<Item>>(`inventory?branch_id=${branch}&search=${encodeURIComponent(term)}`),
  })
  const [lines, setLines] = useState<(Item & { quantity: string; unit_cost: string })[]>([])
  const [reference, setReference] = useState('')
  const [notes, setNotes] = useState('')
  const [reason, setReason] = useState('')
  const [review, setReview] = useState<{ draft: Draft; plan: Plan } | null>(null)
  const quote = useMutation({
    mutationFn: (draft: Draft) =>
      api<{ data: Plan }>('purchase-orders/preview', { method: 'POST', body: draft }),
    onSuccess: (result, draft) => setReview({ draft, plan: result.data }),
  })
  const client = useQueryClient()
  const operation = useOperation('purchase-orders', async () => {
    onClose()
    await client.invalidateQueries({ queryKey: ['purchase-orders'] })
  })
  const locked = operation.locked || quote.isPending
  return (
    <Modal title="Nueva orden de compra" locked={locked} onClose={onClose}>
      <ErrorNotice error={suppliers.error ?? items.error ?? quote.error ?? operation.error} />
      <OperationNotice uncertain={operation.uncertain} />
      <form
        onSubmit={(e) => {
          e.preventDefault()
          if (supplier)
            quote.mutate({
              branch_id: branch,
              supplier_id: supplier.id,
              supplier_revision: supplier.revision,
              currency,
              reference: reference || null,
              notes: notes || null,
              reason,
              items: lines.map((l) => ({
                inventory_item_id: l.id,
                quantity: l.quantity,
                unit_cost: l.unit_cost,
              })),
            })
        }}
      >
        <fieldset className="form-stack" disabled={locked || !!review}>
          <Field label="Buscar proveedor activo">
            <input value={supplierSearch} onChange={(e) => setSupplierSearch(e.target.value)} />
          </Field>
          <button
            type="button"
            disabled={suppliers.isFetching}
            onClick={() => {
              setSupplier(null)
              void suppliers.refetch()
            }}
          >
            Actualizar proveedores
          </button>
          <Field label="Proveedor">
            <select
              required
              value={supplier?.id ?? ''}
              onChange={(e) =>
                setSupplier(
                  suppliers.data?.data.find((s) => s.id === Number(e.target.value)) ?? null,
                )
              }
            >
              <option value="">Selecciona un proveedor</option>
              {supplier && !suppliers.data?.data.some((s) => s.id === supplier.id) && (
                <option value={supplier.id}>{supplier.name}</option>
              )}
              {suppliers.data?.data.map((s) => (
                <option key={s.id} value={s.id}>
                  {s.name} · {s.code}
                </option>
              ))}
            </select>
          </Field>
          <Field label="Buscar insumo">
            <input value={search} onChange={(e) => setSearch(e.target.value)} />
          </Field>
          <Field label="Agregar insumo">
            <select
              value=""
              disabled={lines.length >= 50}
              onChange={(e) => {
                const item = items.data?.data.find((i) => i.id === Number(e.target.value))
                if (item && !lines.some((l) => l.id === item.id))
                  setLines([...lines, { ...item, quantity: '', unit_cost: '' }])
              }}
            >
              <option value="">Selecciona un insumo</option>
              {items.data?.data.map((i) => (
                <option key={i.id} value={i.id} disabled={lines.some((l) => l.id === i.id)}>
                  {i.name} ({i.unit})
                </option>
              ))}
            </select>
          </Field>
          <small>
            Buscadores: primeras 20 coincidencias. Cantidades en unidad base; sin conversiones de
            empaques.
          </small>
          {lines.map((l) => (
            <div className="form-grid" key={l.id}>
              <strong>
                {l.name} · {l.unit}
              </strong>
              <Field label={`Cantidad de ${l.name}`}>
                <input
                  required
                  type="number"
                  min={l.unit === 'unit' ? '1' : '0.0001'}
                  step={l.unit === 'unit' ? '1' : '0.0001'}
                  value={l.quantity}
                  onChange={(e) =>
                    setLines(
                      lines.map((row) =>
                        row.id === l.id ? { ...row, quantity: e.target.value } : row,
                      ),
                    )
                  }
                />
              </Field>
              <Field label={`Costo unitario de ${l.name}`}>
                <input
                  required
                  type="number"
                  min="0"
                  step="0.0001"
                  value={l.unit_cost}
                  onChange={(e) =>
                    setLines(
                      lines.map((row) =>
                        row.id === l.id ? { ...row, unit_cost: e.target.value } : row,
                      ),
                    )
                  }
                />
              </Field>
              <button
                type="button"
                onClick={() => setLines(lines.filter((row) => row.id !== l.id))}
              >
                Retirar {l.name}
              </button>
            </div>
          ))}
          <Field label="Referencia de cotización (opcional)">
            <input
              maxLength={100}
              value={reference}
              onChange={(e) => setReference(e.target.value)}
            />
          </Field>
          <Field label="Notas">
            <textarea maxLength={1000} value={notes} onChange={(e) => setNotes(e.target.value)} />
          </Field>
          <Field label="Motivo del registro">
            <input
              required
              minLength={3}
              maxLength={250}
              value={reason}
              onChange={(e) => setReason(e.target.value)}
            />
          </Field>
        </fieldset>
        {!review && (
          <div className="form-actions">
            <button className="button primary" disabled={locked || !supplier || !lines.length}>
              Revisar orden
            </button>
          </div>
        )}
      </form>
      {review && (
        <>
          <strong>{review.plan.supplier_snapshot.name}</strong>
          <Lines lines={review.plan.lines} currency={review.plan.currency} />
          <p>{review.plan.basis}</p>
          <strong>Importe base: {formatMoney(review.plan.base_total, review.plan.currency)}</strong>
          <div className="form-actions">
            <button
              type="button"
              disabled={locked}
              onClick={() => {
                setReview(null)
                quote.reset()
              }}
            >
              Modificar datos
            </button>
            <button
              type="button"
              className="button primary"
              disabled={operation.isPending}
              onClick={() =>
                operation.send({ ...review.draft, expected_base_total: review.plan.base_total })
              }
            >
              {operation.uncertain ? 'Reintentar exactamente' : 'Registrar orden de compra'}
            </button>
          </div>
        </>
      )}
    </Modal>
  )
}
