import { useState } from 'react'
import { Link } from 'react-router-dom'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { api } from '../../lib/api'
import { PageTitle, Field, ErrorNotice, Modal } from '../../components/ui'
import { Pagination, useDebounce } from '../catalog/catalog-ui'
import type { CatalogPage } from '../catalog/types'
import { OperationalBranchPicker } from '../operations/OperationalBranchPicker'
import { useOperation } from '../operations/useOperation'
import { OperationNotice } from '../operations/OperationNotice'
import { useCan } from '../auth/SessionProvider'
import { formatMoney } from '../../lib/money'
import { useCostContext, type CostContext } from './RecipeCostEstimate'
import './recipes.css'
type Cost = {
  id: number
  revision: number
  unit_cost: string | null
  currency: string
  unit: string
  effective_on: string
  timezone: string
  source: string
  reason: string
  actor?: { name: string }
}
type Item = {
  id: number
  name: string
  code: string
  unit: string
  revision: number
  effective_cost: Cost | null
}
export function IngredientCostsPage() {
  const can = useCan()
  const context = useCostContext()
  const [branch, setBranch] = useState<number | null>(null)
  const selected = branch ?? context.data?.branches[0]?.id ?? null
  const [search, setSearch] = useState('')
  const term = useDebounce(search)
  const [page, setPage] = useState(1)
  const [editing, setEditing] = useState<{
    item: Item
    branch: number
    context: CostContext
  } | null>(null)
  const [history, setHistory] = useState<{ item: Item; branch: number } | null>(null)
  const q = useQuery({
    queryKey: ['ingredient-costs', selected, page, term],
    enabled: !!selected,
    queryFn: () =>
      api<CatalogPage<Item>>(
        `recipe-costs/items?branch_id=${selected}&page=${page}&search=${encodeURIComponent(term)}`,
      ),
  })
  return (
    <>
      <PageTitle
        eyebrow="RECETAS Y COSTOS"
        title="Costos de insumos"
        description="Costo manual por unidad base y sucursal. Sin costo registrado significa desconocido, no cero."
        action={
          <Link className="button" to="/admin/recetas">
            Volver a recetas
          </Link>
        }
      />
      <div className="catalog-toolbar">
        <Link className="button" to="/admin/recetas/historial-costos">
          Historial consolidado de costos
        </Link>
        <Link className="button" to="/admin/recetas/costos-produccion">
          Reporte de costos de producción
        </Link>
        {can('sales.view') && can('orders.view') && (
          <Link className="button" to="/admin/recetas/rentabilidad">
            Márgenes y Food Cost
          </Link>
        )}
        <OperationalBranchPicker
          branches={context.data?.branches ?? []}
          value={selected}
          onChange={(id) => {
            setBranch(id)
            setPage(1)
          }}
        />
        <input
          aria-label="Buscar costos de insumos"
          placeholder="Insumo o código"
          value={search}
          onChange={(e) => {
            setSearch(e.target.value)
            setPage(1)
          }}
        />
        <button onClick={() => void q.refetch()}>Actualizar costos</button>
      </div>
      <ErrorNotice error={context.error ?? q.error} />
      <p className="recipe-cost-note">
        Vigencia consultada al cierre del día local. Cada registro conserva su fuente, autor y
        revisión. No modifica existencias ni calcula valoración contable.
      </p>
      <div className="table-scroll">
        <table>
          <thead>
            <tr>
              <th>Insumo</th>
              <th>Unidad base</th>
              <th>Costo vigente</th>
              <th>Vigencia / fuente</th>
              <th>Acciones</th>
            </tr>
          </thead>
          <tbody>
            {q.data?.data.map((i) => (
              <tr key={i.id}>
                <td>
                  <strong>{i.name}</strong>
                  <br />
                  {i.code}
                </td>
                <td>{i.unit}</td>
                <td>
                  {i.effective_cost?.unit_cost === null || !i.effective_cost
                    ? 'Desconocido'
                    : i.effective_cost.currency !== context.data?.currency
                      ? 'Moneda incompatible'
                      : formatMoney(i.effective_cost.unit_cost, i.effective_cost.currency)}
                </td>
                <td>
                  {i.effective_cost
                    ? `${i.effective_cost.effective_on} · ${i.effective_cost.source}`
                    : 'Sin registro vigente'}
                </td>
                <td>
                  {can('recipes.manage') && selected && context.data && (
                    <button
                      onClick={() =>
                        setEditing({ item: i, branch: selected, context: context.data! })
                      }
                    >
                      Registrar costo
                    </button>
                  )}
                  {selected && (
                    <button onClick={() => setHistory({ item: i, branch: selected })}>
                      Historial
                    </button>
                  )}
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
      {q.data && <Pagination meta={q.data.meta} onPage={setPage} pending={q.isFetching} />}
      {editing && <CostEditor {...editing} onClose={() => setEditing(null)} />}
      {history && <CostHistory {...history} onClose={() => setHistory(null)} />}
    </>
  )
}
function CostEditor({
  item,
  branch,
  context,
  onClose,
}: {
  item: Item
  branch: number
  context: CostContext
  onClose: () => void
}) {
  const [amount, setAmount] = useState(
    item.effective_cost?.currency === context.currency ? (item.effective_cost.unit_cost ?? '') : '',
  )
  const [unknown, setUnknown] = useState(item.effective_cost?.unit_cost === null)
  const [effective, setEffective] = useState(context.business_date)
  const [source, setSource] = useState('')
  const [reason, setReason] = useState('')
  const client = useQueryClient()
  const operation = useOperation(`recipe-costs/items/${item.id}`, async () => {
    onClose()
    await Promise.all(
      ['ingredient-costs', 'ingredient-cost-history', 'recipe-estimate', 'recipe-order-cost'].map(
        (key) => client.invalidateQueries({ queryKey: [key] }),
      ),
    )
  })
  return (
    <Modal title={`Registrar costo · ${item.name}`} locked={operation.locked} onClose={onClose}>
      <ErrorNotice error={operation.error} />
      <OperationNotice uncertain={operation.uncertain} />
      <form
        onSubmit={(e) => {
          e.preventDefault()
          operation.send({
            branch_id: branch,
            revision: item.revision,
            currency: context.currency,
            expected_timezone: context.timezone,
            unit_cost: unknown ? null : amount.replace(',', '.'),
            effective_on: effective,
            source,
            reason,
          })
        }}
      >
        <fieldset className="form-stack" disabled={operation.locked}>
          <div className="recipe-selected-product">
            <strong>
              {context.currency} por {item.unit}
            </strong>
            <small>Sucursal: {context.branches.find((b) => b.id === branch)?.name}</small>
          </div>
          <label className="recipe-active">
            <input
              type="checkbox"
              checked={unknown}
              onChange={(e) => setUnknown(e.target.checked)}
            />
            Costo desconocido
          </label>
          <Field label="Costo por unidad base">
            <input
              required={!unknown}
              disabled={unknown}
              inputMode="decimal"
              value={amount}
              onChange={(e) => setAmount(e.target.value)}
              placeholder="Escribe 0 solo si el costo real es cero"
            />
          </Field>
          <Field label="Vigencia desde">
            <input
              required
              type="date"
              value={effective}
              onChange={(e) => setEffective(e.target.value)}
            />
          </Field>
          <Field label="Fuente del costo">
            <input
              required
              minLength={3}
              maxLength={160}
              value={source}
              onChange={(e) => setSource(e.target.value)}
              placeholder="Ej. Compra o cálculo documentado"
            />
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
        <div className="form-actions">
          <button className="button primary" disabled={operation.isPending}>
            {operation.uncertain ? 'Reintentar exactamente' : 'Guardar costo'}
          </button>
        </div>
      </form>
    </Modal>
  )
}
function CostHistory({
  item,
  branch,
  onClose,
}: {
  item: Item
  branch: number
  onClose: () => void
}) {
  const [page, setPage] = useState(1)
  const q = useQuery({
    queryKey: ['ingredient-cost-history', item.id, branch, page],
    queryFn: () =>
      api<CatalogPage<Cost>>(
        `recipe-costs/items/${item.id}/history?branch_id=${branch}&page=${page}`,
      ),
  })
  return (
    <Modal title={`Historial de costos · ${item.name}`} onClose={onClose}>
      <ErrorNotice error={q.error} />
      {q.data?.data.map((c) => (
        <section className="recipe-rule-card" key={c.id}>
          <strong>
            Revisión {c.revision} ·{' '}
            {c.unit_cost === null ? 'Desconocido' : formatMoney(c.unit_cost, c.currency)} por{' '}
            {c.unit}
          </strong>
          <span>
            Desde {c.effective_on} · {c.timezone}
          </span>
          <span>Fuente: {c.source}</span>
          <span>
            {c.actor?.name} · {c.reason}
          </span>
        </section>
      ))}
      {q.data && <Pagination meta={q.data.meta} onPage={setPage} pending={q.isFetching} />}
    </Modal>
  )
}
