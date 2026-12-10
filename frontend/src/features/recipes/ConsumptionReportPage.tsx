import { InventoryReportNavigation } from '../inventory/InventoryReportNavigation'
import { PaymentReportExport } from '../sales/PaymentReportExport'
import { useState } from 'react'
import { Link } from 'react-router-dom'
import { useQuery } from '@tanstack/react-query'
import { api } from '../../lib/api'
import { PageTitle, Field, ErrorNotice } from '../../components/ui'
import { OperationalBranchPicker } from '../operations/OperationalBranchPicker'
import type { OperationalBranch } from '../operations/types'
import { Pagination } from '../catalog/catalog-ui'
import type { CatalogPage } from '../catalog/types'
import './recipes.css'

type Metrics = {
  unit: string
  consumed_quantity: string
  waste_quantity: string
  recovered_quantity: string
  net_outflow_quantity: string
}
type Row = Metrics & { inventory_item_id: number; name: string; rank_in_unit: number }
type Result = CatalogPage<Row> & {
  summary: Metrics[]
  context: { basis: string; timezone: string; from: string; to: string }
}
export function ConsumptionReportPage() {
  const context = useQuery({
    queryKey: ['consumption-context'],
    queryFn: () =>
      api<{ branches: OperationalBranch[]; timezone: string; business_date: string }>(
        'inventory-consumption/context',
      ),
  })
  const [branch, setBranch] = useState<number | null>(null)
  const selected = branch ?? context.data?.branches[0]?.id ?? null
  const [from, setFrom] = useState('')
  const [to, setTo] = useState('')
  const [filter, setFilter] = useState<{
    branch: number
    from: string
    to: string
    timezone: string
  } | null>(null)
  const [page, setPage] = useState(1)
  const q = useQuery({
    queryKey: ['consumption-report', filter, page],
    enabled: !!filter,
    retry: false,
    refetchOnWindowFocus: false,
    queryFn: ({ signal }) =>
      api<Result>(
        `inventory-consumption/report?branch_id=${filter!.branch}&from=${filter!.from}&to=${filter!.to}&expected_timezone=${encodeURIComponent(filter!.timezone)}&page=${page}`,
        { signal },
      ),
  })
  return (
    <>
      <PageTitle
        eyebrow="RECETAS E INVENTARIO"
        title="Consumos reales por período"
        description="Consumo, mermas y recuperaciones registrados. Sin estimaciones de catálogo ni utilidad financiera."
        action={
          <Link className="button" to="/admin/recetas">
            Volver a recetas
          </Link>
        }
      />
      <InventoryReportNavigation />
      <form
        className="catalog-toolbar"
        onSubmit={(e) => {
          e.preventDefault()
          if (selected && context.data) {
            const next = {
              branch: selected,
              from: from || context.data.business_date,
              to: to || context.data.business_date,
              timezone: context.data.timezone,
            }
            setPage(1)
            if (page === 1 && JSON.stringify(next) === JSON.stringify(filter)) void q.refetch()
            else setFilter(next)
          }
        }}
      >
        <OperationalBranchPicker
          branches={context.data?.branches ?? []}
          value={selected}
          onChange={setBranch}
        />
        <Field label="Desde">
          <input
            type="date"
            required
            value={from || context.data?.business_date || ''}
            onChange={(e) => setFrom(e.target.value)}
          />
        </Field>
        <Field label="Hasta">
          <input
            type="date"
            required
            value={to || context.data?.business_date || ''}
            onChange={(e) => setTo(e.target.value)}
          />
        </Field>
        <button className="button primary" disabled={!selected || !context.data || q.isFetching}>
          Consultar período
        </button>
      </form>
      <ErrorNotice error={context.error ?? q.error} />
      {q.isFetching && <p role="status">Consultando eventos registrados…</p>}
      {q.data && !q.error && !q.isFetching && (
        <>
          <p>
            {q.data.context.from} – {q.data.context.to} · {q.data.context.timezone}
          </p>
          <p className="recipe-cost-note">{q.data.context.basis}</p>
          {q.data.summary.map((s) => (
            <section className="recipe-rule-card" key={s.unit}>
              <strong>Totales del período · {s.unit}</strong>
              <span>
                Consumo: {s.consumed_quantity} · Merma identificada: {s.waste_quantity} ·
                Recuperado: {s.recovered_quantity} · Salida neta: {s.net_outflow_quantity}
              </span>
            </section>
          ))}
          <PaymentReportExport
            key={JSON.stringify(filter)}
            domain="consumption"
            ready={!!filter}
            params={new URLSearchParams({
              branch_id: String(filter!.branch),
              from: filter!.from,
              to: filter!.to,
              expected_timezone: filter!.timezone,
            }).toString()}
          />
          <div className="table-scroll">
            <table>
              <thead>
                <tr>
                  <th>Puesto en su unidad</th>
                  <th>Insumo</th>
                  <th>Unidad</th>
                  <th>Consumido</th>
                  <th>Merma</th>
                  <th>Recuperado</th>
                  <th>Salida neta</th>
                </tr>
              </thead>
              <tbody>
                {q.data.data.map((r) => (
                  <tr key={r.inventory_item_id}>
                    <td>{r.rank_in_unit}</td>
                    <td>{r.name}</td>
                    <td>{r.unit}</td>
                    <td>{r.consumed_quantity}</td>
                    <td>{r.waste_quantity}</td>
                    <td>{r.recovered_quantity}</td>
                    <td>{r.net_outflow_quantity}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          {!q.data.data.length && (
            <p>Sin eventos de consumo, merma o recuperación en este período.</p>
          )}
          <Pagination meta={q.data.meta} onPage={setPage} pending={q.isFetching} />
        </>
      )}
    </>
  )
}
