import { InventoryReportNavigation } from './InventoryReportNavigation'
import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { api } from '../../lib/api'
import { PageTitle, Field, ErrorNotice } from '../../components/ui'
import { useSession } from '../auth/SessionProvider'
import { OperationalBranchPicker, useOperationContext } from '../operations/OperationalBranchPicker'
import { Pagination } from '../catalog/catalog-ui'
import type { CatalogPage } from '../catalog/types'
import { PaymentReportExport } from '../sales/PaymentReportExport'
import { InventoryLotEvents, type LotSnapshot } from './InventoryLotAction'
import '../recipes/production-cost-report.css'

type Row = LotSnapshot & {
  inventory_item_id: number
  item_name: string
  unit: string
  received_quantity: string
  expires_on: string | null
  expiry_status: string
  timezone: string
  created_at: string
  source_lot_receipt_id: number | null
  inventory_transfer_id: number | null
  inventory_movement_id: number
}
type Summary = {
  unit: string
  receipts: number
  unverified: number
  assigned: string
  expired: string
  today: string
  soon: string
  unknown: string
}
type Result = CatalogPage<Row> & {
  summary: Summary[]
  context: { branch_name: string; timezone: string; generated_at: string; basis: string }
}
const expiryLabels: Record<string, string> = {
  all: 'Todas las fechas',
  unknown: 'Sin fecha registrada',
  expired: 'Vencido',
  today: 'Vence hoy',
  soon: 'Proximos 7 dias',
  dated: 'Posterior a 7 dias',
}
export function InventoryLotsReportPage() {
  const context = useOperationContext()
  const { session } = useSession()
  const [branch, setBranch] = useState<number | null>(null)
  const selected = branch ?? context.data?.branches[0]?.id ?? null
  const [search, setSearch] = useState('')
  const [item, setItem] = useState('')
  const [expiry, setExpiry] = useState('all')
  const [stock, setStock] = useState('all')
  const [params, setParams] = useState<string | null>(null)
  const [page, setPage] = useState(1)
  const [history, setHistory] = useState<LotSnapshot | null>(null)
  const clear = () => {
    setParams(null)
    setPage(1)
    setHistory(null)
  }
  const query = useQuery({
    queryKey: ['inventory-lots-report', params, page],
    enabled: !!params,
    queryFn: ({ signal }) =>
      api<Result>(`inventory/lots/report?${params}&page=${page}`, { signal }),
  })
  return (
    <section className="production-cost-report">
      <PageTitle
        eyebrow="INVENTARIO"
        title="Lotes y vencimientos"
        description="Recepciones reales, saldos asignados verificados y trazabilidad de cada lote."
      />
      <InventoryReportNavigation />
      <form
        className="catalog-toolbar production-cost-filters"
        onSubmit={(e) => {
          e.preventDefault()
          if (!selected) return
          const data = new URLSearchParams({
            branch_id: String(selected),
            search,
            expiry,
            stock,
            expected_timezone: session!.company.timezone,
          })
          if (item) data.set('inventory_item_id', item)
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
        <Field label="Nombre registrado o lote">
          <input
            value={search}
            maxLength={100}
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
        <Field label="Vencimiento">
          <select
            value={expiry}
            onChange={(e) => {
              setExpiry(e.target.value)
              clear()
            }}
          >
            {Object.entries(expiryLabels).map(([v, l]) => (
              <option key={v} value={v}>
                {l}
              </option>
            ))}
          </select>
        </Field>
        <Field label="Saldo asignado">
          <select
            value={stock}
            onChange={(e) => {
              setStock(e.target.value)
              clear()
            }}
          >
            {Object.entries({
              all: 'Todos',
              positive: 'Verificado positivo',
              zero: 'Verificado en cero',
              unverified: 'Sin verificar',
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
            {query.data.context.branch_name} / Consultado{' '}
            {new Date(query.data.context.generated_at).toLocaleString('es-CO', {
              timeZone: query.data.context.timezone,
            })}
          </p>
          <p className="recipe-cost-note">{query.data.context.basis}</p>
          <h2>Totales del filtro por unidad</h2>
          <div className="table-scroll">
            <table aria-label="Totales de lotes por unidad">
              <thead>
                <tr>
                  {[
                    'Unidad',
                    'Recepciones',
                    'Sin verificar',
                    'Asignado',
                    'Vencido asignado',
                    'Vence hoy asignado',
                    'Proximos 7 dias asignado',
                    'Sin fecha asignado',
                  ].map((h) => (
                    <th key={h}>{h}</th>
                  ))}
                </tr>
              </thead>
              <tbody>
                {query.data.summary.map((s) => (
                  <tr key={s.unit}>
                    {[
                      s.unit,
                      s.receipts,
                      s.unverified,
                      s.assigned,
                      s.expired,
                      s.today,
                      s.soon,
                      s.unknown,
                    ].map((v, i) => (
                      <td key={i}>{v}</td>
                    ))}
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          <div className="table-scroll">
            <table aria-label="Recepciones y saldos por lote">
              <thead>
                <tr>
                  {[
                    'Lote',
                    'Insumo',
                    'Recibido',
                    'Asignado actual',
                    'Unidad',
                    'Vencimiento',
                    'Zona original',
                    'Recibido en',
                    'Origen',
                    'Trazabilidad',
                  ].map((h) => (
                    <th key={h}>{h}</th>
                  ))}
                </tr>
              </thead>
              <tbody>
                {query.data.data.map((r) => (
                  <tr key={r.id}>
                    <td>
                      <strong>{r.lot_code}</strong>
                      <br />
                      Recepcion #{r.id}
                    </td>
                    <td>
                      {r.item_name} / #{r.inventory_item_id}
                    </td>
                    <td>{r.received_quantity}</td>
                    <td>{r.assigned_quantity ?? 'Sin verificar'}</td>
                    <td>{r.unit}</td>
                    <td>
                      {r.expires_on ?? 'Sin fecha'}
                      <br />
                      {expiryLabels[r.expiry_status]}
                    </td>
                    <td>{r.timezone}</td>
                    <td>
                      {new Date(r.created_at).toLocaleString('es-CO', {
                        timeZone: query.data!.context.timezone,
                      })}
                    </td>
                    <td>
                      Movimiento #{r.inventory_movement_id}
                      {r.source_lot_receipt_id && (
                        <>
                          <br />
                          Recepcion origen #{r.source_lot_receipt_id}
                        </>
                      )}
                      {r.inventory_transfer_id && (
                        <>
                          <br />
                          Traslado #{r.inventory_transfer_id}
                        </>
                      )}
                    </td>
                    <td>
                      <button type="button" onClick={() => setHistory(r)}>
                        Ver historial de {r.lot_code}
                      </button>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          {!query.data.meta.total && <p>No hay recepciones para este filtro.</p>}
          <Pagination meta={query.data.meta} onPage={setPage} pending={query.isFetching} />
          <PaymentReportExport
            key={params}
            domain="inventory-lots"
            params={`${params}&export=1`}
            ready={!query.isFetching}
          />
        </>
      )}
      {history && <InventoryLotEvents receipt={history} onClose={() => setHistory(null)} />}
    </section>
  )
}
