import { useState } from 'react'
import { Link } from 'react-router-dom'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { api } from '../../lib/api'
import { PageTitle, Modal, Field, ErrorNotice } from '../../components/ui'
import { useCan } from '../auth/SessionProvider'
import { OperationalBranchPicker } from '../operations/OperationalBranchPicker'
import type { OperationalBranch } from '../operations/types'
import { useOperation } from '../operations/useOperation'
import { OperationNotice } from '../operations/OperationNotice'
import { Pagination } from '../catalog/catalog-ui'
import type { CatalogPage } from '../catalog/types'
import { CostSummary, type CostResult } from './RecipeCostEstimate'
import './recipes.css'
type Policy = {
  revision: number
  is_enabled: boolean
  allow_unassigned: boolean
  allow_fefo: boolean
  consume_without_kitchen: boolean
  dispatch_stock_check: 'off' | 'warn' | 'block'
  low_capacity_threshold: number | null
}
type Consumption = {
  id: number
  order_id: number
  kitchen_ticket_id: number | null
  event: string
  ordered_quantity: number
  created_at: string
  recipe_snapshot: {
    version: { name: string; version: number }
    product: { product_name: string; variant_name: string | null }
  }
  entries: {
    id: number
    inventory_movement_id: number
    stock_pool: string
    lot_receipt_id: number | null
    item_name: string
    quantity: string
    unit: string
    revision: number
    remaining_quantity: string
    waste_quantity: string
    recovered_quantity: string
    resolutions: {
      id: number
      kind: string
      quantity: string
      reason: string
      inventory_movement_id: number | null
    }[]
  }[]
  corrections: { order_item_id: number; reason: string }[]
  cost_snapshot?: CostResult
}
export function PreparationConsumptionPage() {
  const can = useCan()
  const context = useQuery({
    queryKey: ['consumption-context'],
    queryFn: () => api<{ branches: OperationalBranch[] }>('inventory-consumption/context'),
  })
  const [branch, setBranch] = useState<number | null>(null)
  const selected = branch ?? context.data?.branches[0]?.id ?? null
  const [page, setPage] = useState(1)
  const [editing, setEditing] = useState<{ branch: number; policy: Policy } | null>(null)
  const [resolving, setResolving] = useState<Consumption['entries'][number] | null>(null)
  const policy = useQuery({
    queryKey: ['consumption-policy', selected],
    enabled: !!selected,
    queryFn: () => api<{ data: Policy }>(`inventory-consumption/policy?branch_id=${selected}`),
  })
  const q = useQuery({
    queryKey: ['consumptions', selected, page],
    enabled: !!selected,
    queryFn: () =>
      api<CatalogPage<Consumption>>(`inventory-consumption?branch_id=${selected}&page=${page}`),
  })
  return (
    <>
      <PageTitle
        eyebrow="RECETAS Y PRODUCCIÓN"
        title="Consumos de cocina"
        description="Registro al recibir cocina o confirmar entrega sin cocina, según la política. Guardar, imprimir o cobrar no descuenta ingredientes."
        action={
          <Link className="button" to="/admin/recetas">
            Volver a recetas
          </Link>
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
        {selected && policy.data && can('recipes.manage') && can('inventory.manage') && (
          <button
            className="button"
            onClick={() => setEditing({ branch: selected, policy: policy.data!.data })}
          >
            Configurar consumo
          </button>
        )}
        <button onClick={() => void q.refetch()}>Actualizar historial</button>
      </div>
      <ErrorNotice error={context.error ?? policy.error ?? q.error} />
      {policy.data && (
        <div className="recipe-profit-scope">
          <strong>
            Consumo operativo: {policy.data.data.is_enabled ? 'Activado' : 'Desactivado'}
          </strong>
          <p>
            Lotes FEFO: {policy.data.data.allow_fefo ? 'Autorizados' : 'Desactivados'}. Stock sin
            lote:
            {policy.data.data.allow_unassigned ? ' Autorizado' : ' No autorizado'}. Una receta
            faltante o stock insuficiente bloquea el evento de consumo autorizado.
          </p>
          <p>
            Sin cocina: {policy.data.data.consume_without_kitchen ? 'Activado' : 'Desactivado'}.
          </p>
          <small>
            Cancelar o corregir no repone ingredientes. No se registran consumos retroactivos de
            comandas que ya estaban en preparación.
          </small>
        </div>
      )}
      {q.data?.data.map((c) => (
        <section className="recipe-rule-card" key={c.id}>
          <strong>
            Consumo #{c.id} · Pedido #{c.order_id} ·{' '}
            {c.kitchen_ticket_id
              ? `Comanda #${c.kitchen_ticket_id}`
              : c.event === 'delivery_handoff'
                ? 'Salida a reparto sin cocina'
                : 'Entrega sin cocina'}
          </strong>
          <span>
            {c.ordered_quantity} × {c.recipe_snapshot.product.product_name}{' '}
            {c.recipe_snapshot.product.variant_name ?? ''} · Receta v
            {c.recipe_snapshot.version.version}
          </span>
          <small>{c.created_at}</small>
          <div className="table-scroll">
            <table>
              <thead>
                <tr>
                  <th>Insumo</th>
                  <th>Descontado</th>
                  <th>Movimiento</th>
                  <th>Merma / recuperación</th>
                </tr>
              </thead>
              <tbody>
                {c.entries.map((e) => (
                  <tr key={e.id}>
                    <td>{e.item_name}</td>
                    <td>
                      {e.quantity} {e.unit}
                    </td>
                    <td>
                      #{e.inventory_movement_id} ·{' '}
                      {e.lot_receipt_id ? `Lote #${e.lot_receipt_id} · FEFO` : 'Sin lote'}
                    </td>
                    <td>
                      <small>
                        Merma: {e.waste_quantity} · Recuperado: {e.recovered_quantity} {e.unit}
                      </small>
                      <small>
                        Sin clasificar: {e.remaining_quantity} {e.unit} (no es existencia
                        disponible)
                      </small>
                      {can('recipes.manage') &&
                        can('inventory.manage') &&
                        e.remaining_quantity !== '0.0000' && (
                          <button className="button" onClick={() => setResolving(e)}>
                            Registrar destino físico
                          </button>
                        )}
                      {!!e.resolutions.length && (
                        <details>
                          <summary>Historial físico</summary>
                          {e.resolutions.map((r) => (
                            <p key={r.id}>
                              {r.kind === 'waste' ? 'Merma' : 'Recuperación'}: {r.quantity} {e.unit}{' '}
                              · {r.reason}
                              {r.inventory_movement_id
                                ? ` · Movimiento #${r.inventory_movement_id}`
                                : ' · Sin otro descuento'}
                            </p>
                          ))}
                        </details>
                      )}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          {!c.entries.length && (
            <p>La receta y sus opciones no requieren ingredientes a descontar.</p>
          )}
          {c.corrections.map((a) => (
            <p key={a.order_item_id}>
              Corrección: {a.reason}. Conserva el consumo original, sin reposición ni segundo
              descuento.
            </p>
          ))}
          {c.cost_snapshot && (
            <details>
              <summary>Costo registrado al consumir</summary>
              <CostSummary result={c.cost_snapshot} />
            </details>
          )}
        </section>
      ))}
      {q.data && !q.data.data.length && <p>Sin consumos registrados en esta sucursal.</p>}
      {q.data && <Pagination meta={q.data.meta} onPage={setPage} pending={q.isFetching} />}
      {editing && <PolicyEditor {...editing} onClose={() => setEditing(null)} />}
      {resolving && <ResolutionEditor entry={resolving} onClose={() => setResolving(null)} />}
    </>
  )
}
function ResolutionEditor({
  entry,
  onClose,
}: {
  entry: Consumption['entries'][number]
  onClose: () => void
}) {
  const [kind, setKind] = useState<'waste' | 'recover'>('waste')
  const [quantity, setQuantity] = useState('')
  const [reason, setReason] = useState('')
  const [confirmed, setConfirmed] = useState(false)
  const client = useQueryClient()
  const operation = useOperation(
    `inventory-consumption/entries/${entry.id}/resolutions`,
    async () => {
      onClose()
      await client.invalidateQueries({ queryKey: ['consumptions'] })
      await client.invalidateQueries({ queryKey: ['inventory'] })
      await client.invalidateQueries({ queryKey: ['inventory-history'] })
      await client.invalidateQueries({ queryKey: ['inventory-lot-balance'] })
      await client.invalidateQueries({ queryKey: ['inventory-lot-receipts'] })
    },
  )
  return (
    <Modal title="Destino físico del consumo" locked={operation.locked} onClose={onClose}>
      <ErrorNotice error={operation.error} />
      <OperationNotice uncertain={operation.uncertain} />
      <form
        onSubmit={(e) => {
          e.preventDefault()
          operation.send({
            revision: entry.revision,
            expected_remaining: entry.remaining_quantity,
            kind,
            quantity,
            reason,
            confirmed_quantity: confirmed,
          })
        }}
      >
        <fieldset className="form-stack" disabled={operation.locked}>
          <strong>
            {entry.item_name} · Hasta {entry.remaining_quantity} {entry.unit}
          </strong>
          <Field label="Destino">
            <select
              value={kind}
              onChange={(e) => {
                setKind(e.target.value as 'waste' | 'recover')
                setConfirmed(false)
              }}
            >
              <option value="waste">Merma · No volver a descontar</option>
              <option value="recover">Recuperar · Devolver físicamente al inventario</option>
            </select>
          </Field>
          <p>
            {kind === 'waste'
              ? 'Identifica una pérdida dentro de ingredientes ya descontados. No genera otra salida de inventario.'
              : entry.lot_receipt_id
                ? `Devuelve al lote original #${entry.lot_receipt_id}, conservando su fecha. Se rechaza si venció o supera la recepción original.`
                : 'Devuelve al stock sin lote de la misma sucursal. Confirma que el ingrediente está físicamente disponible para uso.'}
          </p>
          <Field label={`Cantidad (${entry.unit})`}>
            <input
              required
              type="number"
              min={entry.unit === 'unit' ? '1' : '0.0001'}
              max={entry.remaining_quantity}
              step={entry.unit === 'unit' ? '1' : '0.0001'}
              value={quantity}
              onChange={(e) => setQuantity(e.target.value)}
            />
          </Field>
          <Field label="Motivo">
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
            Confirmo la cantidad física y su destino. Este registro quedará en el historial.
          </label>
        </fieldset>
        <div className="form-actions">
          <button
            className="button primary"
            disabled={operation.isPending || (!operation.uncertain && !confirmed)}
          >
            {operation.uncertain ? 'Reintentar exactamente' : 'Confirmar registro físico'}
          </button>
        </div>
      </form>
    </Modal>
  )
}
function PolicyEditor({
  branch,
  policy,
  onClose,
}: {
  branch: number
  policy: Policy
  onClose: () => void
}) {
  const [enabled, setEnabled] = useState(policy.is_enabled)
  const [allow, setAllow] = useState(policy.allow_unassigned)
  const [fefo, setFefo] = useState(policy.allow_fefo ?? false)
  const [withoutKitchen, setWithoutKitchen] = useState(policy.consume_without_kitchen ?? false)
  const [dispatchCheck, setDispatchCheck] = useState(policy.dispatch_stock_check ?? 'off')
  const [threshold, setThreshold] = useState(policy.low_capacity_threshold?.toString() ?? '')
  const [reason, setReason] = useState('')
  const client = useQueryClient()
  const operation = useOperation(
    'inventory-consumption/policy',
    async () => {
      onClose()
      await client.invalidateQueries({ queryKey: ['consumption-policy'] })
    },
    'PUT',
  )
  return (
    <Modal title="Configurar consumo de ingredientes" locked={operation.locked} onClose={onClose}>
      <ErrorNotice error={operation.error} />
      <OperationNotice uncertain={operation.uncertain} />
      <form
        onSubmit={(e) => {
          e.preventDefault()
          operation.send({
            branch_id: branch,
            revision: policy.revision,
            is_enabled: enabled,
            allow_unassigned: allow,
            allow_fefo: fefo,
            consume_without_kitchen: withoutKitchen,
            dispatch_stock_check: enabled ? dispatchCheck : 'off',
            low_capacity_threshold: threshold === '' ? null : Number(threshold),
            reason,
          })
        }}
      >
        <fieldset className="form-stack" disabled={operation.locked}>
          <label className="recipe-active">
            <input
              type="checkbox"
              checked={enabled}
              onChange={(e) => setEnabled(e.target.checked)}
            />
            Activar consumo de ingredientes
          </label>
          <label>
            <input type="checkbox" checked={fefo} onChange={(e) => setFefo(e.target.checked)} />
            Usar lotes verificados por vencimiento (FEFO). Excluye vencidos y sin fecha.
          </label>
          <label>
            <input type="checkbox" checked={allow} onChange={(e) => setAllow(e.target.checked)} />
            Autorizar stock sin lote; su vencimiento no está registrado.
          </label>
          <p>
            FEFO utiliza primero los lotes autorizados. El remanente solo usa stock sin lote si lo
            autorizas. Configura recetas y existencias reales antes de activarlo.
          </p>
          <label>
            <input
              type="checkbox"
              checked={withoutKitchen}
              onChange={(e) => setWithoutKitchen(e.target.checked)}
            />
            Descontar también pedidos sin cocina: al entregar mesa/recogida o al salir a reparto.
          </label>
          <Field label="Comprobar ingredientes al enviar a cocina">
            <select
              value={dispatchCheck}
              disabled={!enabled}
              onChange={(e) => setDispatchCheck(e.target.value as Policy['dispatch_stock_check'])}
            >
              <option value="off">Sin comprobación adicional al enviar</option>
              <option value="warn">Advertir y exigir confirmación</option>
              <option value="block">Impedir nuevos envíos con faltantes</option>
            </select>
          </Field>
          <p>
            El consumo real siempre valida existencias. Advertir permite enviar la comanda, pero no
            preparar con saldo negativo.
          </p>
          <Field label="Umbral de unidades base para existencias bajas">
            <input
              type="number"
              min={1}
              max={1000000}
              step={1}
              placeholder="Sin umbral configurado"
              value={threshold}
              onChange={(e) => setThreshold(e.target.value)}
            />
          </Field>
          <Field label="Motivo de la configuración">
            <input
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
            className="button primary"
            disabled={operation.isPending || (!operation.uncertain && enabled && !allow && !fefo)}
          >
            {operation.uncertain ? 'Reintentar exactamente' : 'Guardar configuración'}
          </button>
        </div>
      </form>
    </Modal>
  )
}
