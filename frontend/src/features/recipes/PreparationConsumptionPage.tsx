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
}
type Consumption = {
  id: number
  order_id: number
  kitchen_ticket_id: number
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
        description="Registro de ingredientes al recibir una comanda. No se descuenta al guardar pedidos, imprimir o cobrar."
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
            Consumo al recibir: {policy.data.data.is_enabled ? 'Activado' : 'Desactivado'}
          </strong>
          <p>
            Modalidad actual: solo stock sin asignar a lotes. Los lotes asignados no se usan
            automáticamente. Una receta faltante o stock insuficiente impide iniciar la preparación
            cuando el consumo está activado.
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
            Consumo #{c.id} · Pedido #{c.order_id} · Comanda #{c.kitchen_ticket_id}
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
                      #{e.inventory_movement_id} ?{' '}
                      {e.lot_receipt_id ? `Lote #${e.lot_receipt_id} ? FEFO` : 'Sin lote'}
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
              <summary>Costo registrado al preparar</summary>
              <CostSummary result={c.cost_snapshot} />
            </details>
          )}
        </section>
      ))}
      {q.data && !q.data.data.length && <p>Sin consumos registrados en esta sucursal.</p>}
      {q.data && <Pagination meta={q.data.meta} onPage={setPage} pending={q.isFetching} />}
      {editing && <PolicyEditor {...editing} onClose={() => setEditing(null)} />}
    </>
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
    <Modal title="Consumo al iniciar preparación" locked={operation.locked} onClose={onClose}>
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
            Activar consumo al recibir comanda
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
            Solo afecta nuevos inicios de preparación. No consume lotes asignados ni descuenta por
            ventas. Configura recetas y existencias reales antes de activarlo.
          </p>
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
