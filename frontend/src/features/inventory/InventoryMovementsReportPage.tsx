import { useState } from 'react'
import { Link } from 'react-router-dom'
import { useQuery } from '@tanstack/react-query'
import { api } from '../../lib/api'
import { PageTitle, Field, ErrorNotice } from '../../components/ui'
import { useSession } from '../auth/SessionProvider'
import { OperationalBranchPicker, useOperationContext } from '../operations/OperationalBranchPicker'
import { Pagination } from '../catalog/catalog-ui'
import type { CatalogPage } from '../catalog/types'
import { PaymentReportExport } from '../sales/PaymentReportExport'
import '../recipes/production-cost-report.css'

type Result = CatalogPage<string[]> & {
  columns: string[]
  summary_columns: string[]
  summary_rows: string[][]
  context: { branch_name: string; timezone: string; generated_at: string; basis: string }
}
function Rows({ columns, rows, label }: { columns: string[]; rows: string[][]; label: string }) {
  return (
    <div className="table-scroll">
      <table aria-label={label}>
        <thead>
          <tr>
            {columns.map((c) => (
              <th key={c}>{c}</th>
            ))}
          </tr>
        </thead>
        <tbody>
          {rows.map((r, i) => (
            <tr key={i}>
              {r.map((c, j) => (
                <td key={j}>{c}</td>
              ))}
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  )
}
export function InventoryMovementsReportPage() {
  const context = useOperationContext()
  const { session } = useSession()
  const zone = session!.company.timezone
  const today = new Intl.DateTimeFormat('en-CA', {
    timeZone: zone,
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
  }).format(new Date())
  const [branch, setBranch] = useState<number | null>(null)
  const selected = branch ?? context.data?.branches[0]?.id ?? null
  const [from, setFrom] = useState(today)
  const [to, setTo] = useState(today)
  const [kind, setKind] = useState('all')
  const [search, setSearch] = useState('')
  const [item, setItem] = useState('')
  const [actor, setActor] = useState('')
  const [params, setParams] = useState<string | null>(null)
  const [page, setPage] = useState(1)
  const query = useQuery({
    queryKey: ['inventory-movements-report', params, page],
    enabled: !!params,
    queryFn: ({ signal }) =>
      api<Result>(`inventory/movements/report?${params}&page=${page}`, { signal }),
  })
  const clear = () => {
    setParams(null)
    setPage(1)
  }
  return (
    <section className="production-cost-report">
      <PageTitle
        eyebrow="INVENTARIO"
        title="Movimientos y kardex consolidado"
        description="Entradas, salidas y eventos fisicos registrados. Sin valoracion monetaria ni saldos historicos inventados."
        action={
          <Link className="button" to="/admin/inventario/reportes">
            Existencias actuales
          </Link>
        }
      />
      <form
        className="catalog-toolbar production-cost-filters"
        onSubmit={(e) => {
          e.preventDefault()
          if (!selected) return
          const data = new URLSearchParams({
            branch_id: String(selected),
            from,
            to,
            kind,
            search,
            expected_timezone: zone,
          })
          if (item) data.set('inventory_item_id', item)
          if (actor) data.set('actor_id', actor)
          const next = data.toString()
          if (params === next && page === 1) void query.refetch()
          setParams(next)
          setPage(1)
        }}
      >
        <OperationalBranchPicker
          branches={context.data?.branches ?? []}
          value={selected}
          onChange={(v) => {
            setBranch(v)
            clear()
          }}
        />
        <Field label="Desde">
          <input
            type="date"
            value={from}
            required
            onChange={(e) => {
              setFrom(e.target.value)
              clear()
            }}
          />
        </Field>
        <Field label="Hasta">
          <input
            type="date"
            value={to}
            required
            onChange={(e) => {
              setTo(e.target.value)
              clear()
            }}
          />
        </Field>
        <Field label="Nombre registrado del insumo">
          <input
            maxLength={100}
            value={search}
            onChange={(e) => {
              setSearch(e.target.value)
              clear()
            }}
          />
        </Field>
        <Field label="Insumo ID (opcional)">
          <input
            type="number"
            min="1"
            step="1"
            value={item}
            onChange={(e) => {
              setItem(e.target.value)
              clear()
            }}
          />
        </Field>
        <Field label="Usuario ID (opcional)">
          <input
            type="number"
            min="1"
            step="1"
            value={actor}
            onChange={(e) => {
              setActor(e.target.value)
              clear()
            }}
          />
        </Field>
        <Field label="Tipo de evento">
          <select
            value={kind}
            onChange={(e) => {
              setKind(e.target.value)
              clear()
            }}
          >
            {Object.entries({
              all: 'Todos',
              in: 'Entradas',
              out: 'Salidas',
              manual: 'Manuales',
              purchase: 'Recepciones de compras',
              transfer: 'Traslados',
              count: 'Conteos y ajustes',
              consumption: 'Consumos',
              waste: 'Mermas clasificadas',
              recovery: 'Recuperaciones',
            }).map(([v, l]) => (
              <option key={v} value={v}>
                {l}
              </option>
            ))}
          </select>
        </Field>
        <button className="button primary" disabled={!selected || query.isFetching}>
          Consultar
        </button>
      </form>
      <ErrorNotice error={context.error ?? query.error} />
      {params && query.data && !query.isError && (
        <>
          <p>
            {query.data.context.branch_name} · Zona: {query.data.context.timezone} · Consultado{' '}
            {new Date(query.data.context.generated_at).toLocaleString('es-CO', {
              timeZone: query.data.context.timezone,
            })}
          </p>
          <p className="recipe-cost-note">{query.data.context.basis}</p>
          <h2>Totales del filtro completo por unidad</h2>
          <Rows
            columns={query.data.summary_columns}
            rows={query.data.summary_rows}
            label="Totales de movimientos por unidad"
          />
          <h2>Eventos registrados</h2>
          <Rows columns={query.data.columns} rows={query.data.data} label="Kardex consolidado" />
          {!query.data.meta.total && <p>No hay eventos para este filtro.</p>}
          <Pagination meta={query.data.meta} onPage={setPage} pending={query.isFetching} />
          <PaymentReportExport
            key={params}
            domain="inventory-movements"
            params={`${params}&export=1`}
            ready={!query.isFetching}
          />
        </>
      )}
    </section>
  )
}
