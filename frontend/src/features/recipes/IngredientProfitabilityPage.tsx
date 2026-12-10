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
import { PaymentReportExport } from '../sales/PaymentReportExport'
import { useCan } from '../auth/SessionProvider'
import { CategoryPicker } from '../catalog/CategoryPicker'
import { ComboProductPicker } from '../catalog/ComboProductPicker'
import type { CategorySummary } from '../catalog/types'
import './recipes.css'
import './production-cost-report.css'

type ExcludedSale = {
  sale_id: number
  order_id: number
  status: string
  reason: string
  paid_amount: string
  refunded_amount: string
  balance_due: string
  cancelled_balance: string
}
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
  comparison?: {
    context: { branch_name: string; from: string; to: string }
    summary: Metrics
    financial_scope: { sales_count: number; eligible_sales: number; excluded_sales: number }
    delta: Pick<
      Metrics,
      'net_revenue' | 'ingredient_cost' | 'ingredient_margin' | 'food_cost_percent'
    >
    basis: string
  }
  exclusions: ExcludedSale[]
  financial_scope?: {
    sales_count: number
    eligible_sales: number
    excluded_sales: number
    refunded_sales: number
    pending_sales: number
    discount_amount: string
    paid_amount: string
    refunded_amount: string
    net_paid_amount: string
    balance_due: string
    cancelled_balance: string
  } | null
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
  const can = useCan()
  const [category, setCategory] = useState<CategorySummary | null>(null)
  const [product, setProduct] = useState<{ id: number; name: string } | null>(null)
  const [pickingProduct, setPickingProduct] = useState(false)
  const [comparing, setComparing] = useState(false)
  const [compareFrom, setCompareFrom] = useState('')
  const [compareTo, setCompareTo] = useState('')
  const [compareBranch, setCompareBranch] = useState<number | null>(null)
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
  const requestParams = new URLSearchParams({
    scope: 'filter',
    branch_id: String(selected),
    from,
    to,
    cost_as_of: costAsOf,
    sort,
  })
  if (can('catalog.view')) {
    if (product) requestParams.set('product_id', String(product.id))
    if (category) requestParams.set('category_id', String(category.id))
  }
  if (comparing) {
    requestParams.set('compare_from', compareFrom)
    requestParams.set('compare_to', compareTo)
    requestParams.set('compare_branch_id', String(compareBranch ?? selected))
  }
  const params = requestParams.toString()
  const q = useQuery({
    queryKey: ['ingredient-profitability', 'filter', params, page],
    enabled:
      !!selected &&
      [from, to, costAsOf, ...(comparing ? [compareFrom, compareTo] : [])].every((v) =>
        /^\d{4}-\d{2}-\d{2}$/.test(v),
      ),
    queryFn: ({ signal }) =>
      api<Result>(`recipe-costs/profitability?${params}&page=${page}`, { signal }),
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
      {can('catalog.view') && (
        <div className="catalog-toolbar">
          <CategoryPicker
            value={category}
            allowAll
            onChange={(value) => {
              setCategory(value)
              setPage(1)
            }}
          />
          <button className="button" onClick={() => setPickingProduct(true)}>
            Producto: {product?.name ?? 'Todos'}
          </button>
          {product && (
            <button
              onClick={() => {
                setProduct(null)
                setPage(1)
              }}
            >
              Quitar filtro de producto
            </button>
          )}
          <small>
            Categoria por ID guardado, sin heredar hijas. Ventas antiguas sin categoria registrada
            no coinciden con ese filtro.
          </small>
        </div>
      )}
      <label>
        <input
          type="checkbox"
          checked={comparing}
          onChange={(event) => {
            setComparing(event.target.checked)
            setPage(1)
          }}
        />{' '}
        Comparar otro periodo o sucursal
      </label>
      {comparing && (
        <div className="recipe-profit-filters">
          <OperationalBranchPicker
            branches={context.data?.branches ?? []}
            value={compareBranch ?? selected}
            onChange={(id) => {
              setCompareBranch(id)
              setPage(1)
            }}
          />
          <Field label="Comparar ventas desde">
            <input
              type="date"
              required
              value={compareFrom}
              onChange={(event) => {
                setCompareFrom(event.target.value)
                setPage(1)
              }}
            />
          </Field>
          <Field label="Comparar ventas hasta">
            <input
              type="date"
              required
              min={compareFrom}
              value={compareTo}
              onChange={(event) => {
                setCompareTo(event.target.value)
                setPage(1)
              }}
            />
          </Field>
          <p>
            Misma fecha de costos para ambos periodos; importes y recetas actuales, sin costo
            historico.
          </p>
        </div>
      )}
      <div className="recipe-profit-scope">
        <strong>Margen estimado · ventas saldadas sin devoluciones del periodo completo</strong>
        <p>
          {q.data?.context.basis ??
            'Hasta 2000 ventas y 20000 lineas. Las recetas son actuales; los costos corresponden a la fecha elegida.'}
        </p>
        <small>
          {q.data?.context.sales_on_page ?? 0} ventas evaluadas · moneda {currency} ·{' '}
          {q.data?.context.timezone ?? context.data?.timezone}
        </small>
      </div>
      {q.isFetching && <p role="status">Calculando periodo…</p>}
      {q.data && !q.isError && (
        <>
          {q.data.financial_scope && (
            <section aria-label="Cobertura financiera del periodo">
              <h2>Ventas registradas del periodo</h2>
              <p>
                {q.data.financial_scope.sales_count} ventas ·{' '}
                {q.data.financial_scope.eligible_sales} evaluadas para margen ·{' '}
                {q.data.financial_scope.excluded_sales} excluidas ·{' '}
                {q.data.financial_scope.refunded_sales} con devoluciones ·{' '}
                {q.data.financial_scope.pending_sales} pendientes.
              </p>
              <div className="recipe-profit-metrics">
                {(
                  [
                    ['discount_amount', 'Descuentos originales'],
                    ['paid_amount', 'Pagos registrados'],
                    ['refunded_amount', 'Devoluciones acumuladas'],
                    ['net_paid_amount', 'Neto de pagos registrados'],
                    ['balance_due', 'Saldo pendiente'],
                    ['cancelled_balance', 'Saldo cancelado sin cobrar'],
                  ] as const
                ).map(([key, label]) => (
                  <section key={key}>
                    <small>{label}</small>
                    <strong>{money(q.data!.financial_scope![key])}</strong>
                  </section>
                ))}
              </div>
              <p>
                Importes acumulados de esas ventas; no son movimientos ocurridos exclusivamente en
                el periodo. Descuentos ya incluidos en el ingreso neto. Las devoluciones no se
                asignan a productos sin datos persistidos que lo permitan.
              </p>
            </section>
          )}
          <h2>Margen estimado de ventas elegibles</h2>
          {q.data.comparison && (
            <section aria-label="Comparacion de periodos">
              <h3>Comparación de margen estimado</h3>
              <p>
                Comparado: {q.data.comparison.context.branch_name} ·{' '}
                {q.data.comparison.context.from} a {q.data.comparison.context.to} ·{' '}
                {q.data.comparison.financial_scope.eligible_sales} de{' '}
                {q.data.comparison.financial_scope.sales_count} ventas elegibles ·{' '}
                {q.data.comparison.financial_scope.excluded_sales} excluidas.
              </p>
              <div className="table-scroll">
                <table>
                  <thead>
                    <tr>
                      <th>Concepto</th>
                      <th>Periodo principal</th>
                      <th>Periodo comparado</th>
                      <th>Diferencia</th>
                    </tr>
                  </thead>
                  <tbody>
                    {(
                      [
                        ['net_revenue', 'Ingreso neto elegible'],
                        ['ingredient_cost', 'Ingredientes estimados'],
                        ['ingredient_margin', 'Margen estimado'],
                        ['food_cost_percent', 'Food Cost'],
                      ] as const
                    ).map(([key, label]) => (
                      <tr key={key}>
                        <td>{label}</td>
                        <td>
                          {key === 'food_cost_percent'
                            ? q.data!.summary[key] == null
                              ? 'No disponible'
                              : `${q.data!.summary[key]}%`
                            : money(q.data!.summary[key])}
                        </td>
                        <td>
                          {key === 'food_cost_percent'
                            ? q.data!.comparison!.summary[key] == null
                              ? 'No disponible'
                              : `${q.data!.comparison!.summary[key]}%`
                            : money(q.data!.comparison!.summary[key])}
                        </td>
                        <td>
                          {key === 'food_cost_percent'
                            ? q.data!.comparison!.delta[key] == null
                              ? 'No disponible'
                              : `${q.data!.comparison!.delta[key]} pp`
                            : money(q.data!.comparison!.delta[key])}
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
              <p>{q.data.comparison.basis}</p>
            </section>
          )}
          <div className="recipe-profit-metrics">
            <section>
              <small>Ingreso neto de productos elegibles</small>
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
              <small>Food Cost de ventas elegibles</small>
              <strong>
                {q.data.summary.food_cost_percent === null
                  ? 'Sin porcentaje'
                  : `${q.data.summary.food_cost_percent}%`}
              </strong>
            </section>
          </div>
          {!q.data.summary.complete && (
            <p role="status">
              El costo estimado está incompleto. Revisa las recetas y los costos faltantes antes de
              interpretar márgenes.
            </p>
          )}
          <div className="catalog-toolbar">
            <Field label="Orden del periodo completo">
              <select
                value={sort}
                onChange={(e) => {
                  setSort(e.target.value)
                  setPage(1)
                }}
              >
                <option value="margin_desc">Mayor margen sobre ingredientes</option>
                <option value="margin_asc">Menor margen sobre ingredientes</option>
                <option value="cost_desc">Mayor costo de ingredientes</option>
                <option value="food_cost_desc">Mayor Food Cost</option>
              </select>
            </Field>
            <button onClick={() => void q.refetch()} disabled={q.isFetching}>
              Actualizar periodo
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
          {!q.data.data.length && <p>Sin productos elegibles para esta página y periodo.</p>}
          {q.data.issues.map((i) => (
            <p key={i.sale_id}>
              Venta #{i.sale_id}: {i.reason}
            </p>
          ))}
          <p className="recipe-cost-note">
            La paginación corresponde a productos. El orden y los totales se calculan sobre todas
            las ventas elegibles del filtro. Propina, envío e impuestos quedan fuera del ingreso de
            productos; saldos pendientes y ventas con devoluciones no entran en esta comparación.
          </p>
          <Pagination meta={q.data.meta} onPage={setPage} pending={q.isFetching} />
          {q.data.exclusions.length > 0 && (
            <ExcludedSales key={params} entries={q.data.exclusions} currency={currency} />
          )}
          <div className="recipe-cost-export">
            <PaymentReportExport
              key={params}
              params={`${params}&export=1`}
              domain="profitability"
              ready={!q.isFetching}
            />
          </div>
        </>
      )}
      {pickingProduct && (
        <ComboProductPicker
          title="Filtrar producto o combo"
          includeArchived
          includeCombos
          onClose={() => setPickingProduct(false)}
          onPick={(value) => {
            setProduct({ id: value.id, name: value.name })
            setPickingProduct(false)
            setPage(1)
          }}
        />
      )}
    </>
  )
}

function ExcludedSales({ entries, currency }: { entries: ExcludedSale[]; currency: string }) {
  const [open, setOpen] = useState(false)
  const [page, setPage] = useState(1)
  const start = (page - 1) * 20
  return (
    <section>
      <button
        type="button"
        className="button"
        aria-expanded={open}
        onClick={() => setOpen((value) => !value)}
      >
        Ver ventas excluidas ({entries.length})
      </button>
      {open && (
        <>
          <p>
            Se excluyen del margen, pero permanecen en la cobertura financiera. No se asignan
            devoluciones a productos.
          </p>
          <div className="table-scroll">
            <table aria-label="Ventas excluidas del margen">
              <thead>
                <tr>
                  <th>Venta / pedido</th>
                  <th>Estado registrado</th>
                  <th>Motivo</th>
                  <th>Pagos registrados</th>
                  <th>Devoluciones</th>
                  <th>Pendiente</th>
                  <th>Saldo cancelado</th>
                </tr>
              </thead>
              <tbody>
                {entries.slice(start, start + 20).map((row) => (
                  <tr key={row.sale_id}>
                    <td>
                      #{row.sale_id} / #{row.order_id}
                    </td>
                    <td>
                      {(
                        {
                          pending: 'Pendiente',
                          partially_paid: 'Abonada',
                          paid: 'Saldada',
                          refunded: 'Reembolsada / cancelada',
                        } as Record<string, string>
                      )[row.status] ?? row.status}
                    </td>
                    <td>{row.reason}</td>
                    <td>{formatMoney(row.paid_amount, currency)}</td>
                    <td>{formatMoney(row.refunded_amount, currency)}</td>
                    <td>{formatMoney(row.balance_due, currency)}</td>
                    <td>{formatMoney(row.cancelled_balance, currency)}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          <Pagination
            meta={{
              current_page: page,
              last_page: Math.max(1, Math.ceil(entries.length / 20)),
              total: entries.length,
              from: start + 1,
              to: Math.min(start + 20, entries.length),
            }}
            onPage={setPage}
            pending={false}
          />
        </>
      )}
    </section>
  )
}
