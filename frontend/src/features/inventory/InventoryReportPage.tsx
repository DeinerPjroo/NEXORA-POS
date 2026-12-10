import { useState } from 'react'
import { Link } from 'react-router-dom'
import { useQuery } from '@tanstack/react-query'
import { api } from '../../lib/api'
import { PageTitle, Field, ErrorNotice } from '../../components/ui'
import { OperationalBranchPicker, useOperationContext } from '../operations/OperationalBranchPicker'
import { Pagination } from '../catalog/catalog-ui'
import type { CatalogPage } from '../catalog/types'
import { PaymentReportExport } from '../sales/PaymentReportExport'
import '../recipes/production-cost-report.css'

type Quantities = { quantity: string; assigned_quantity: string; unassigned_quantity: string }
type Row = Quantities & {
  id: number
  name: string
  code: string
  unit: string
  state: 'zero' | 'positive' | 'low'
  revision: number
}
type Result = CatalogPage<Row> & {
  summary: (Quantities & { unit: string; items: number; zero: number; low: number | null })[]
  context: { branch_name: string; timezone: string; generated_at: string; basis: string }
}
const units: Record<string, string> = { unit: 'Unidades', kg: 'kg', l: 'Litros' }
const states = { zero: 'Sin existencias', positive: 'Con existencias', low: 'Bajo referencia' }
export function InventoryReportPage() {
  const context = useOperationContext()
  const [branch, setBranch] = useState<number | null>(null)
  const selected = branch ?? context.data?.branches[0]?.id ?? null
  const [search, setSearch] = useState('')
  const [unit, setUnit] = useState('')
  const [threshold, setThreshold] = useState('')
  const [state, setState] = useState('all')
  const [params, setParams] = useState<string | null>(null)
  const [page, setPage] = useState(1)
  const query = useQuery({
    queryKey: ['inventory-report', params, page],
    enabled: !!params,
    queryFn: ({ signal }) => api<Result>(`inventory/report?${params}&page=${page}`, { signal }),
  })
  function clear() {
    setParams(null)
    setPage(1)
  }
  return (
    <section className="production-cost-report">
      <PageTitle
        eyebrow="INVENTARIO"
        title="Reporte de existencias actuales"
        description="Saldos registrados por sucursal, asignados y sin asignar a lotes. Sin valoracion monetaria ni reconstruccion historica."
        action={
          <Link className="button" to="/inventario">
            Inventario y kardex
          </Link>
        }
      />
      <p>
        <Link className="button" to="/admin/inventario/movimientos">
          Movimientos y kardex consolidado
        </Link>
      </p>
      <form
        className="catalog-toolbar production-cost-filters"
        onSubmit={(event) => {
          event.preventDefault()
          if (!selected) return
          const data = new URLSearchParams({ branch_id: String(selected), search, state })
          if (unit) data.set('unit', unit)
          if (threshold !== '') data.set('threshold', threshold)
          const next = data.toString()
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
        <Field label="Insumo o código">
          <input
            value={search}
            maxLength={100}
            onChange={(event) => {
              setSearch(event.target.value)
              clear()
            }}
          />
        </Field>
        <Field label="Unidad">
          <select
            value={unit}
            onChange={(event) => {
              setUnit(event.target.value)
              setThreshold('')
              setState('all')
              clear()
            }}
          >
            <option value="">Todas</option>
            {Object.entries(units).map(([key, label]) => (
              <option key={key} value={key}>
                {label}
              </option>
            ))}
          </select>
        </Field>
        <Field label="Umbral solo para esta consulta">
          <input
            type="number"
            min="0"
            step={unit === 'unit' ? '1' : '0.0001'}
            disabled={!unit}
            value={threshold}
            placeholder={unit ? 'Opcional' : 'Elige unidad'}
            onChange={(event) => {
              setThreshold(event.target.value)
              if (!event.target.value) setState('all')
              clear()
            }}
          />
        </Field>
        <Field label="Saldo registrado">
          <select
            value={state}
            onChange={(event) => {
              setState(event.target.value)
              clear()
            }}
          >
            <option value="all">Todos</option>
            <option value="zero">Sin existencias</option>
            <option value="positive">Con existencias</option>
            <option value="low" disabled={threshold === ''}>
              Bajo referencia positiva
            </option>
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
            {query.data.context.branch_name} · Consultado{' '}
            {new Date(query.data.context.generated_at).toLocaleString('es-CO', {
              timeZone: query.data.context.timezone,
            })}
          </p>
          <p className="recipe-cost-note">{query.data.context.basis}</p>
          <h2>Totales del filtro completo por unidad</h2>
          <div className="table-scroll">
            <table aria-label="Totales de existencias por unidad">
              <thead>
                <tr>
                  <th>Unidad</th>
                  <th>Insumos</th>
                  <th>Sin existencias</th>
                  <th>Bajo referencia</th>
                  <th>Cantidad global</th>
                  <th>Asignada a lotes</th>
                  <th>Sin asignar</th>
                </tr>
              </thead>
              <tbody>
                {query.data.summary.map((row) => (
                  <tr key={row.unit}>
                    <td>{units[row.unit]}</td>
                    <td>{row.items}</td>
                    <td>{row.zero}</td>
                    <td>{row.low ?? 'Sin referencia'}</td>
                    <td>{row.quantity}</td>
                    <td>{row.assigned_quantity}</td>
                    <td>{row.unassigned_quantity}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          <div className="table-scroll">
            <table aria-label="Existencias por insumo">
              <thead>
                <tr>
                  <th>Insumo</th>
                  <th>Unidad</th>
                  <th>Cantidad global</th>
                  <th>Asignada a lotes</th>
                  <th>Sin asignar</th>
                  <th>Estado de consulta</th>
                  <th>Revisión</th>
                </tr>
              </thead>
              <tbody>
                {query.data.data.map((row) => (
                  <tr key={row.id}>
                    <td>
                      <strong>{row.name}</strong>
                      <br />
                      {row.code}
                    </td>
                    <td>{units[row.unit]}</td>
                    <td>{row.quantity}</td>
                    <td>{row.assigned_quantity}</td>
                    <td>{row.unassigned_quantity}</td>
                    <td>{states[row.state]}</td>
                    <td>{row.revision}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          {!query.data.meta.total && <p>No hay insumos para este filtro.</p>}
          <Pagination meta={query.data.meta} onPage={setPage} pending={query.isFetching} />
          <PaymentReportExport
            key={params}
            domain="inventory"
            params={`${params}&export=1`}
            ready={!query.isFetching}
          />
        </>
      )}
    </section>
  )
}
