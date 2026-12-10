import { useState } from 'react'
import { Link } from 'react-router-dom'
import { useQuery } from '@tanstack/react-query'
import { api } from '../../lib/api'
import { PageTitle, Field, ErrorNotice } from '../../components/ui'
import { OperationalBranchPicker } from '../operations/OperationalBranchPicker'
import { PaymentReportExport } from '../sales/PaymentReportExport'
import { RecipeCostEstimate, useCostContext, type CostResult } from './RecipeCostEstimate'
import { formatMoney } from '../../lib/money'
import { useCan } from '../auth/SessionProvider'
import './production-cost-report.css'

type Result = {
  data: (Omit<CostResult, 'yield_quantity' | 'yield_unit'> & {
    yield_quantity: string | null
    yield_unit: string | null
    recipe_id: number | null
    recipe_version: number | null
    recipe_version_id?: number
    product_id?: number | null
    row_key?: string
    issue?: string
    name: string
    product_name: string | null
    variant_name: string | null
  })[]
  count: number
  complete_count: number
  context: { currency: string; basis: string; branch_name: string; as_of: string }
}

export function ProductionCostReportPage() {
  const can = useCan()
  const [costing, setCosting] = useState<{
    recipeId: number
    versionId: number
    productId?: number | null
    initialBranch: number | null
    initialDate: string
  } | null>(null)
  const context = useCostContext()
  const [branch, setBranch] = useState<number | null>(null)
  const [date, setDate] = useState<string | null>(null)
  const [kind, setKind] = useState('product')
  const [status, setStatus] = useState('all')
  const [filter, setFilter] = useState<string | null>(null)
  const selected = branch ?? context.data?.branches[0]?.id ?? null
  const asOf = date ?? context.data?.business_date ?? ''
  const query = useQuery({
    queryKey: ['production-cost-report', filter],
    enabled: !!filter,
    queryFn: ({ signal }) => api<Result>(`recipe-costs/production/report?${filter}`, { signal }),
  })
  function clear() {
    setFilter(null)
  }
  const money = (value: string | null | undefined) =>
    value == null ? 'Incompleto' : formatMoney(value, query.data?.context.currency ?? 'COP')
  return (
    <section className="production-cost-report">
      <PageTitle
        eyebrow="RECETAS Y COSTOS"
        title="Costos de producción estimados"
        description="Versiones actuales, costos por sucursal y desglose de ingredientes. No representa costo histórico de preparaciones."
        action={
          <Link className="button" to="/admin/recetas/costos">
            Costos e historial de insumos
          </Link>
        }
      />
      <form
        className="catalog-toolbar"
        onSubmit={(event) => {
          event.preventDefault()
          if (selected && asOf) {
            const next = new URLSearchParams({
              branch_id: String(selected),
              as_of: asOf,
              kind,
              status,
            }).toString()
            if (next === filter) void query.refetch()
            else setFilter(next)
          }
        }}
      >
        <OperationalBranchPicker
          branches={context.data?.branches ?? []}
          value={selected}
          onChange={(value) => {
            setBranch(value)
            clear()
          }}
        />
        <Field label="Costos vigentes al cierre de">
          <input
            type="date"
            required
            value={asOf}
            onChange={(event) => {
              setDate(event.target.value)
              clear()
            }}
          />
        </Field>
        <Field label="Tipo">
          <select
            value={kind}
            onChange={(event) => {
              setKind(event.target.value)
              clear()
            }}
          >
            <option value="product">Recetas de productos y variantes</option>
            <option value="virtual">Subrecetas</option>
            {can('catalog.view') && <option value="missing">Cobertura sin receta activa</option>}
          </select>
        </Field>
        <Field label="Costeo">
          <select
            value={status}
            onChange={(event) => {
              setStatus(event.target.value)
              clear()
            }}
          >
            <option value="all">Todos</option>
            <option value="complete">Completo</option>
            <option value="incomplete">Incompleto</option>
          </select>
        </Field>
        <button className="button primary" disabled={!selected || !asOf || query.isFetching}>
          Consultar
        </button>
      </form>
      <ErrorNotice error={context.error ?? query.error} />
      {filter && query.data && !query.isError && (
        <>
          <p>
            {query.data.context.branch_name} · {query.data.context.as_of} · {query.data.count}{' '}
            registros · {query.data.complete_count} con costo completo
          </p>
          <p className="recipe-cost-note">
            {query.data.context.basis}{' '}
            {kind !== 'missing' && (
              <>
                Orden por mayor costo del lote completo; rendimientos diferentes no son directamente
                comparables.
              </>
            )}
          </p>
          <div className="table-scroll">
            <table>
              <thead>
                <tr>
                  <th>Receta / producto</th>
                  <th>Versión</th>
                  <th>Estado</th>
                  <th>Costo del lote</th>
                  <th>Por porción</th>
                  <th>Rendimiento</th>
                  <th>Ingredientes</th>
                </tr>
              </thead>
              <tbody>
                {query.data.data.map((row) => (
                  <tr key={row.row_key ?? row.recipe_id}>
                    <td>
                      <strong>{row.name}</strong>
                      <br />
                      {row.product_name} {row.variant_name}
                      {row.recipe_id && row.recipe_version_id && row.product_id && (
                        <button
                          type="button"
                          className="button"
                          onClick={() =>
                            setCosting({
                              recipeId: row.recipe_id!,
                              versionId: row.recipe_version_id!,
                              productId: row.product_id,
                              initialBranch: selected,
                              initialDate: asOf,
                            })
                          }
                        >
                          Costear opciones
                        </button>
                      )}
                    </td>
                    <td>{row.recipe_version ?? '—'}</td>
                    <td>{row.issue ?? (row.complete ? 'Completo' : 'Costos incompletos')}</td>
                    <td>{money(row.total_cost)}</td>
                    <td>{money(row.cost_per_portion)}</td>
                    <td>
                      {row.yield_quantity ?? '—'} {row.yield_unit}
                    </td>
                    <td>
                      {row.ingredients.length > 0 ? (
                        <details>
                          <summary>Ver desglose ({row.ingredients.length})</summary>
                          <ul>
                            {row.ingredients.map((ingredient) => (
                              <li key={ingredient.inventory_item_id}>
                                {ingredient.name}: {ingredient.quantity} {ingredient.unit} ·{' '}
                                {money(ingredient.cost)}
                              </li>
                            ))}
                          </ul>
                        </details>
                      ) : (
                        '—'
                      )}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          {!query.data.count && <p>No hay registros para estos filtros.</p>}
          <PaymentReportExport
            key={filter}
            domain="production"
            params={`${filter}&export=1`}
            ready
          />
        </>
      )}
      {costing && <RecipeCostEstimate {...costing} onClose={() => setCosting(null)} />}
    </section>
  )
}
