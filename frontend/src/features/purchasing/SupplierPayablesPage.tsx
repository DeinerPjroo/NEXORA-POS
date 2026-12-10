import { PaymentReportExport } from '../sales/PaymentReportExport'
import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { api } from '../../lib/api'
import { formatMoney } from '../../lib/money'
import { ErrorNotice, Field, PageTitle } from '../../components/ui'
import { Pagination, useDebounce } from '../catalog/catalog-ui'
import type { CatalogPage } from '../catalog/types'
import type { OperationalBranch } from '../operations/types'
import { PurchaseDetail } from './PurchaseOrdersPage'
import { useSession } from '../auth/SessionProvider'

type Row = {
  id: number
  purchase_order_id: number
  branch_id: number
  supplier: { name: string; code: string }
  document_number: string
  due_on: string
  timezone: string
  currency: string
  amount: string
  balance: {
    paid: string
    credited: string
    recovered: string
    net_paid: string
    due: string
    status: string
  }
  is_overdue: boolean
}
type Summary = {
  currency: string
  documents: number
  overdue_documents: number
  amount: string
  paid: string
  recovered: string
  net_paid: string
  credited: string
  due: string
}

export function SupplierPayablesPage() {
  const { session } = useSession()
  const [branch, setBranch] = useState('')
  const [state, setState] = useState('pending')
  const [search, setSearch] = useState('')
  const debounced = useDebounce(search)
  const [from, setFrom] = useState('')
  const [to, setTo] = useState('')
  const [page, setPage] = useState(1)
  const [detail, setDetail] = useState<number | null>(null)
  const context = useQuery({
    queryKey: ['purchase-context'],
    queryFn: () =>
      api<{ branches: OperationalBranch[]; currency: string }>('purchase-orders/context'),
  })
  const params = new URLSearchParams({
    state,
    page: String(page),
    ...(branch ? { branch_id: branch } : {}),
    ...(debounced ? { search: debounced } : {}),
    ...(from ? { due_from: from } : {}),
    ...(to ? { due_to: to } : {}),
  })
  const q = useQuery({
    queryKey: ['supplier-payables', branch, state, debounced, from, to, page],
    enabled: detail === null,
    refetchOnWindowFocus: false,
    refetchOnReconnect: false,
    queryFn: ({ signal }) =>
      api<CatalogPage<Row> & { summary: Summary[]; as_of: string }>(`supplier-payables?${params}`, {
        signal,
      }),
  })
  return (
    <>
      <PageTitle
        eyebrow="NEXORA ADMIN · PROVEEDORES"
        title="Cuentas por pagar"
        description="Documentos registrados, abonos y saldos reales. Consultar no modifica compras, pagos ni caja."
      />
      <div className="catalog-toolbar">
        <Field label="Sucursal de cuentas por pagar">
          <select
            value={branch}
            onChange={(e) => {
              setBranch(e.target.value)
              setPage(1)
            }}
          >
            <option value="">Todas las autorizadas</option>
            {context.data?.branches.map((b) => (
              <option key={b.id} value={b.id}>
                {b.name}
                {b.is_active ? '' : ' · Inactiva'}
              </option>
            ))}
          </select>
        </Field>
        <Field label="Estado de cuentas por pagar">
          <select
            value={state}
            onChange={(e) => {
              setState(e.target.value)
              setPage(1)
            }}
          >
            <option value="pending">Pendientes</option>
            <option value="all">Todos</option>
            <option value="unpaid">Sin abonos</option>
            <option value="partial">Con abonos</option>
            <option value="paid">Pagados</option>
            <option value="settled">Saldados con ajuste</option>
            <option value="overdue">Vencidos</option>
          </select>
        </Field>
        <Field label="Buscar proveedor o documento">
          <input
            maxLength={100}
            value={search}
            onChange={(e) => {
              setSearch(e.target.value)
              setPage(1)
            }}
          />
        </Field>
        <Field label="Vence desde">
          <input
            type="date"
            value={from}
            onChange={(e) => {
              setFrom(e.target.value)
              setPage(1)
            }}
          />
        </Field>
        <Field label="Vence hasta">
          <input
            type="date"
            min={from}
            value={to}
            onChange={(e) => {
              setTo(e.target.value)
              setPage(1)
            }}
          />
        </Field>
        <button type="button" disabled={q.isFetching} onClick={() => void q.refetch()}>
          Actualizar cuentas
        </button>
      </div>
      <ErrorNotice error={context.error ?? q.error} />
      {!q.error && q.data && detail === null && (
        <PaymentReportExport
          key={params.toString()}
          params={params.toString()}
          ready={!q.isFetching}
          domain="payables"
        />
      )}
      {!q.error && q.data && (
        <>
          <p>
            Totales de todos los documentos que coinciden con los filtros, separados por moneda. El
            vencimiento se evalúa en la zona registrada de cada documento, sin intereses
            automáticos.
          </p>
          <div className="table-scroll">
            <table aria-label="Resumen de cuentas por pagar">
              <thead>
                <tr>
                  <th>Moneda</th>
                  <th>Documentos</th>
                  <th>Vencidos</th>
                  <th>Documentado</th>
                  <th>Pagado</th>
                  <th>Recuperado</th>
                  <th>Neto pagado</th>
                  <th>Ajustes de deuda</th>
                  <th>Pendiente</th>
                </tr>
              </thead>
              <tbody>
                {q.data.summary.map((s) => (
                  <tr key={s.currency}>
                    <td>{s.currency}</td>
                    <td>{s.documents}</td>
                    <td>{s.overdue_documents}</td>
                    <td>{formatMoney(s.amount, s.currency)}</td>
                    <td>{formatMoney(s.paid, s.currency)}</td>
                    <td>{formatMoney(s.recovered, s.currency)}</td>
                    <td>{formatMoney(s.net_paid, s.currency)}</td>
                    <td>{formatMoney(s.credited, s.currency)}</td>
                    <td>
                      <strong>{formatMoney(s.due, s.currency)}</strong>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          <div className="table-scroll">
            <table aria-label="Documentos por pagar">
              <thead>
                <tr>
                  <th>Proveedor</th>
                  <th>Documento</th>
                  <th>Sucursal</th>
                  <th>Vencimiento</th>
                  <th>Documentado</th>
                  <th>Pagado</th>
                  <th>Recuperado</th>
                  <th>Neto pagado</th>
                  <th>Ajustes de deuda</th>
                  <th>Pendiente</th>
                  <th>Estado</th>
                  <th>Acciones</th>
                </tr>
              </thead>
              <tbody>
                {q.data.data.map((row) => (
                  <tr key={row.id}>
                    <td>
                      <strong>{row.supplier.name}</strong>
                      <br />
                      {row.supplier.code}
                    </td>
                    <td>
                      {row.document_number}
                      <br />
                      Compra #{row.purchase_order_id}
                    </td>
                    <td>
                      {context.data?.branches.find((b) => b.id === row.branch_id)?.name ??
                        `Sucursal #${row.branch_id}`}
                    </td>
                    <td>
                      {row.due_on}
                      <br />
                      <small>{row.timezone}</small>
                    </td>
                    <td>{formatMoney(row.amount, row.currency)}</td>
                    <td>{formatMoney(row.balance.paid, row.currency)}</td>
                    <td>{formatMoney(row.balance.recovered, row.currency)}</td>
                    <td>{formatMoney(row.balance.net_paid, row.currency)}</td>
                    <td>{formatMoney(row.balance.credited, row.currency)}</td>
                    <td>
                      <strong>{formatMoney(row.balance.due, row.currency)}</strong>
                    </td>
                    <td>
                      <span className="badge">
                        {row.balance.status === 'settled'
                          ? 'Saldado con ajuste'
                          : row.balance.status === 'paid'
                            ? 'Pagado'
                            : row.balance.status === 'partial'
                              ? 'Con abonos'
                              : 'Sin abonos'}
                      </span>
                      {row.is_overdue && <strong className="badge">Vencido</strong>}
                    </td>
                    <td>
                      <button type="button" onClick={() => setDetail(row.purchase_order_id)}>
                        Consultar compra y pagos
                      </button>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          {q.data.meta.total === 0 && <p>Sin documentos que coincidan con los filtros.</p>}
          <Pagination meta={q.data.meta} onPage={setPage} pending={q.isFetching} />
          <small>
            Consulta:{' '}
            {new Date(q.data.as_of).toLocaleString('es-CO', {
              timeZone: session?.company.timezone,
            })}
            . Límite: 5.000 documentos y 50.000 movimientos por consulta; acota sucursal o
            vencimientos si se supera.
          </small>
        </>
      )}
      {detail !== null && <PurchaseDetail id={detail} onClose={() => setDetail(null)} />}
    </>
  )
}
