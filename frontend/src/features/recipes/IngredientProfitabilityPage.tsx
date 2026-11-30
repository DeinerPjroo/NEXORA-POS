import { useState } from 'react'
import { Link } from 'react-router-dom'
import { useQuery } from '@tanstack/react-query'
import { api } from '../../lib/api'
import { PageTitle, Field, ErrorNotice } from '../../components/ui'
import { Pagination } from '../catalog/catalog-ui'
import type { CatalogPage } from '../catalog/types'
import { OperationalBranchPicker } from '../operations/OperationalBranchPicker'
import { useCostContext } from './RecipeCostEstimate'
import { formatMoney } from '../../lib/money'
import './recipes.css'
type Metrics = {
  net_revenue: string | null
  ingredient_cost: string | null
  ingredient_margin: string | null
  food_cost_percent: string | null
  ingredient_margin_percent: string | null
  complete: boolean
}
type Row = Metrics & {
  product_id: number
  variant_id: number | null
  name: string
  variant_name: string | null
  kind: string
  quantity: number
  sales_count: number
  cost_complete: boolean
  revenue_complete: boolean
  missing_lines: number
}
type Result = CatalogPage<Row> & {
  summary: Metrics
  context: {
    currency: string
    timezone: string
    cost_as_of: string
    sales_on_page: number
    basis: string
  }
  issues: { sale_id: number; reason: string }[]
}
export function IngredientProfitabilityPage() {
  const context = useCostContext()
  const today = context.data?.business_date ?? ''
  const [branch, setBranch] = useState<number | null>(null)
  const selected = branch ?? context.data?.branches[0]?.id ?? null
  const [start, setStart] = useState<string | null>(null)
  const [end, setEnd] = useState<string | null>(null)
  const [costDate, setCostDate] = useState<string | null>(null)
  const from = start ?? (today ? `${today.slice(0, 7)}-01` : '')
  const to = end ?? today
  const costAsOf = costDate ?? today
  const [page, setPage] = useState(1)
  const [sort, setSort] = useState('margin_desc')
  const q = useQuery({
    queryKey: ['ingredient-profitability', selected, from, to, costAsOf, page, sort],
    enabled: !!selected && [from, to, costAsOf].every((v) => /^\d{4}-\d{2}-\d{2}$/.test(v)),
    queryFn: () =>
      api<Result>(
        `recipe-costs/profitability?branch_id=${selected}&from=${from}&to=${to}&cost_as_of=${costAsOf}&page=${page}&sort=${sort}`,
      ),
  })
  const currency = q.data?.context.currency ?? context.data?.currency ?? 'COP'
  const money = (v: string | null | undefined) =>
    v === null || v === undefined ? 'Incompleto' : formatMoney(v, currency)
  return (
    <>
      <PageTitle
        eyebrow="RECETAS Y COSTOS"
        title="Margen sobre ingredientes"
        description="Food Cost estimado sobre ingresos netos de productos. No representa utilidad neta del restaurante."
        action={
          <Link className="button" to="/admin/recetas">
            Volver a recetas
          </Link>
        }
      />
      <div className="recipe-profit-filters">
        <OperationalBranchPicker
          branches={context.data?.branches ?? []}
          value={selected}
          onChange={(id) => {
            setBranch(id)
            setPage(1)
          }}
        />
        <Field label="Ventas desde">
          <input
            type="date"
            value={from}
            onChange={(e) => {
              setStart(e.target.value)
              setPage(1)
            }}
          />
        </Field>
        <Field label="Ventas hasta">
          <input
            type="date"
            value={to}
            onChange={(e) => {
              setEnd(e.target.value)
              setPage(1)
            }}
          />
        </Field>
        <Field label="Vigencia de costos">
          <input
            type="date"
            value={costAsOf}
            onChange={(e) => {
              setCostDate(e.target.value)
              setPage(1)
            }}
          />
        </Field>
      </div>
      <ErrorNotice error={context.error ?? q.error} />
      <div className="recipe-profit-scope">
        <strong>Ventas saldadas sin devoluciones · muestra de esta página</strong>
        <p>
          {q.data?.context.basis ??
            'Hasta 20 ventas por página. Las recetas son actuales; los costos corresponden a la fecha elegida.'}
        </p>
        <small>
          {q.data?.context.sales_on_page ?? 0} ventas en la muestra · moneda {currency} ·{' '}
          {q.data?.context.timezone ?? context.data?.timezone}
        </small>
      </div>
      {q.isFetching && <p role="status">Calculando muestra…</p>}
      {q.data && (
        <>
          <div className="recipe-profit-metrics">
            <section>
              <small>Ingreso neto de productos</small>
              <strong>{money(q.data.summary.net_revenue)}</strong>
            </section>
            <section>
              <small>Ingredientes estimados</small>
              <strong>{money(q.data.summary.ingredient_cost)}</strong>
            </section>
            <section data-negative={q.data.summary.ingredient_margin?.startsWith('-')}>
              <small>Margen sobre ingredientes</small>
              <strong>{money(q.data.summary.ingredient_margin)}</strong>
            </section>
            <section>
              <small>Food Cost de la muestra</small>
              <strong>
                {q.data.summary.food_cost_percent === null
                  ? 'Sin porcentaje'
                  : `${q.data.summary.food_cost_percent}%`}
              </strong>
            </section>
          </div>
          {!q.data.summary.complete && (
            <p role="status">
              La muestra está incompleta. Revisa las recetas y los costos faltantes antes de
              interpretar márgenes.
            </p>
          )}
          <div className="catalog-toolbar">
            <Field label="Orden en esta página">
              <select value={sort} onChange={(e) => setSort(e.target.value)}>
                <option value="margin_desc">Mayor margen sobre ingredientes</option>
                <option value="margin_asc">Menor margen sobre ingredientes</option>
                <option value="cost_desc">Mayor costo de ingredientes</option>
                <option value="food_cost_desc">Mayor Food Cost</option>
              </select>
            </Field>
            <button onClick={() => void q.refetch()} disabled={q.isFetching}>
              Actualizar muestra
            </button>
          </div>
          <div className="table-scroll">
            <table>
              <thead>
                <tr>
                  <th>Producto / variante</th>
                  <th>Unidades</th>
                  <th>Ingreso neto</th>
                  <th>Ingredientes</th>
                  <th>Margen estimado</th>
                  <th>Food Cost</th>
                  <th>Información</th>
                </tr>
              </thead>
              <tbody>
                {q.data.data.map((r) => (
                  <tr key={`${r.kind}:${r.product_id}:${r.variant_id ?? 0}`}>
                    <td>
                      <strong>{r.name}</strong>
                      <br />
                      {r.variant_name ?? (r.kind === 'combo' ? 'Combo' : 'Producto')}
                    </td>
                    <td>{r.quantity}</td>
                    <td>{money(r.net_revenue)}</td>
                    <td>{money(r.ingredient_cost)}</td>
                    <td>{money(r.ingredient_margin)}</td>
                    <td>{r.food_cost_percent === null ? '—' : `${r.food_cost_percent}%`}</td>
                    <td>
                      {r.complete
                        ? 'Completa'
                        : !r.revenue_complete
                          ? 'Información financiera incompleta'
                          : 'Faltan recetas o costos'}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          {!q.data.data.length && <p>Sin ventas elegibles en esta página y periodo.</p>}
          {q.data.issues.map((i) => (
            <p key={i.sale_id}>
              Venta #{i.sale_id}: {i.reason}
            </p>
          ))}
          <p className="recipe-cost-note">
            La paginación corresponde a ventas, no a productos. El orden y los totales se calculan
            únicamente con las ventas cargadas. Propina, envío e impuestos quedan fuera del ingreso
            de productos; saldos pendientes y ventas con devoluciones no entran en esta comparación.
          </p>
          <Pagination meta={q.data.meta} onPage={setPage} pending={q.isFetching} />
        </>
      )}
    </>
  )
}
