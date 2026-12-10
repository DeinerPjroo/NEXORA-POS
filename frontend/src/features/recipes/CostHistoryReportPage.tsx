import { useState } from 'react'
import { Link } from 'react-router-dom'
import { useQuery } from '@tanstack/react-query'
import { api } from '../../lib/api'
import { PageTitle, Field, ErrorNotice } from '../../components/ui'
import { OperationalBranchPicker } from '../operations/OperationalBranchPicker'
import { Pagination } from '../catalog/catalog-ui'
import type { CatalogPage } from '../catalog/types'
import { PaymentReportExport } from '../sales/PaymentReportExport'
import { useCostContext } from './RecipeCostEstimate'
import { formatMoney } from '../../lib/money'
import './production-cost-report.css'

type Row = {
  id: number
  inventory_item_id: number
  actor_id: number
  revision: number
  item_name: string
  unit: string
  currency: string
  unit_cost: string | null
  registered_at: string
  effective_on: string
  timezone: string
  source: string
  reason: string
}
type Result = CatalogPage<Row> & {
  counts: { total: number; known: number; unknown: number }
  context: { timezone: string; branch_name: string; basis: string }
}

export function CostHistoryReportPage() {
  const context = useCostContext()
  const [branch, setBranch] = useState<number | null>(null)
  const selected = branch ?? context.data?.branches[0]?.id ?? null
  const today = context.data?.business_date ?? ''
  const [start, setStart] = useState<string | null>(null)
  const [end, setEnd] = useState<string | null>(null)
  const from = start ?? (today ? `${today.slice(0, 7)}-01` : '')
  const to = end ?? today
  const [search, setSearch] = useState('')
  const [params, setParams] = useState<string | null>(null)
  const [page, setPage] = useState(1)
  const query = useQuery({
    queryKey: ['cost-history-report', params, page],
    enabled: !!params,
    queryFn: ({ signal }) =>
      api<Result>(`recipe-costs/history/report?${params}&page=${page}`, { signal }),
  })
  function clear() {
    setParams(null)
    setPage(1)
  }
  return (
    <section className="production-cost-report">
      <PageTitle
        eyebrow="RECETAS Y COSTOS"
        title="Historial de costos registrados"
        description="Referencias manuales registradas: consulta su fecha de registro y vigencia original. No es costo histórico de preparaciones."
        action={
          <Link className="button" to="/admin/recetas/costos">
            Costos de insumos
          </Link>
        }
      />
      <form
        className="catalog-toolbar"
        onSubmit={(event) => {
          event.preventDefault()
          if (!selected || !from || !to) return
          const next = new URLSearchParams({
            branch_id: String(selected),
            from,
            to,
            search,
          }).toString()
          if (next === params && page === 1) void query.refetch()
          setParams(next)
          setPage(1)
        }}
      >
        <OperationalBranchPicker
          branches={context.data?.branches ?? []}
          value={selected}
          onChange={(id) => {
            setBranch(id)
            clear()
          }}
        />
        <Field label="Registro desde">
          <input
            type="date"
            required
            value={from}
            onChange={(event) => {
              setStart(event.target.value)
              clear()
            }}
          />
        </Field>
        <Field label="Registro hasta">
          <input
            type="date"
            required
            min={from}
            value={to}
            onChange={(event) => {
              setEnd(event.target.value)
              clear()
            }}
          />
        </Field>
        <Field label="Nombre registrado del insumo">
          <input
            value={search}
            maxLength={100}
            onChange={(event) => {
              setSearch(event.target.value)
              clear()
            }}
          />
        </Field>
        <button className="button primary" disabled={!selected || !from || !to || query.isFetching}>
          Consultar
        </button>
      </form>
      <ErrorNotice error={context.error ?? query.error} />
      {params && query.data && !query.isError && (
        <>
          <p>
            {query.data.context.branch_name} · {query.data.counts.total} registros ·{' '}
            {query.data.counts.known} con costo · {query.data.counts.unknown} desconocidos. Conteos
            de todo el filtro.
          </p>
          <p className="recipe-cost-note">{query.data.context.basis}</p>
          <div className="table-scroll">
            <table aria-label="Historial de costos">
              <thead>
                <tr>
                  <th>Fecha de registro</th>
                  <th>Insumo registrado</th>
                  <th>Revisión</th>
                  <th>Costo por unidad</th>
                  <th>Vigencia original</th>
                  <th>Trazabilidad</th>
                </tr>
              </thead>
              <tbody>
                {query.data.data.map((row) => (
                  <tr key={row.id}>
                    <td>
                      {new Date(row.registered_at).toLocaleString('es-CO', {
                        timeZone: query.data!.context.timezone,
                      })}
                    </td>
                    <td>
                      <strong>{row.item_name}</strong>
                      <br />
                      ID {row.inventory_item_id}
                    </td>
                    <td>{row.revision}</td>
                    <td>
                      {row.unit_cost === null
                        ? 'Desconocido'
                        : formatMoney(row.unit_cost, row.currency)}{' '}
                      / {row.unit}
                      <br />
                      {row.currency}
                    </td>
                    <td>
                      {row.effective_on}
                      <br />
                      {row.timezone}
                    </td>
                    <td>
                      <details>
                        <summary>Registro #{row.id}</summary>
                        <p>Fuente: {row.source}</p>
                        <p>Motivo: {row.reason}</p>
                        <p>Empleado ID: {row.actor_id}</p>
                      </details>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          {!query.data.counts.total && <p>No hay registros en este periodo.</p>}
          <Pagination meta={query.data.meta} onPage={setPage} pending={query.isFetching} />
          <PaymentReportExport
            key={params}
            domain="production"
            costHistory
            params={`${params}&export=1`}
            ready={!query.isFetching}
          />
        </>
      )}
    </section>
  )
}
