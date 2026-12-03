import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { api } from '../../lib/api'
import { formatMoney } from '../../lib/money'
import { ErrorNotice, Field } from '../../components/ui'
import { Pagination } from '../catalog/catalog-ui'
import type { CatalogPage } from '../catalog/types'
import { localMinute } from '../dining/reservation-time'

type Row = {
  sale_id: number
  receipt_number: number
  created_at: string
  status: string
  employee_name: string | null
  policy_revision: number | null
  percentage: string | null
  base_amount: string | null
  commission_amount: string | null
}
const states: Record<string, string> = {
  ready: 'Estimación disponible',
  no_policy: 'Sin regla vigente al crear venta',
  disabled: 'Regla deshabilitada',
  currency_mismatch: 'Moneda de regla distinta',
  missing_employee: 'Sin atribución inicial registrada',
  revenue_unknown: 'Base neta no disponible',
  snapshot_missing: 'Venta sin registro de comisión',
  refunded: 'Con devolución · excluida',
  pending_payment: 'Saldo pendiente · excluida',
}

export function CommissionEstimates({
  branch,
  currency,
  timezone,
  enabled,
}: {
  branch: number
  currency: string
  timezone: string
  enabled: boolean
}) {
  const [from, setFrom] = useState(() => localMinute(Date.now(), timezone).slice(0, 10))
  const [to, setTo] = useState(() => localMinute(Date.now(), timezone).slice(0, 10))
  const [page, setPage] = useState(1)
  const q = useQuery({
    queryKey: ['commission-estimates', branch, currency, timezone, from, to, page],
    enabled: enabled && !!from && !!to,
    queryFn: ({ signal }) =>
      api<
        CatalogPage<Row> & {
          summary: {
            eligible_sales: number
            excluded_sales: number
            base_amount: string
            commission_amount: string
          }
        }
      >(
        `commission-estimates?${new URLSearchParams({ branch_id: String(branch), currency, expected_timezone: timezone, from, to, page: String(page) })}`,
        { signal },
      ),
    refetchOnWindowFocus: false,
    refetchOnReconnect: false,
  })
  return (
    <section className="panel">
      <h2>Estimaciones sobre ventas reales</h2>
      <p>
        Se conserva la regla y la atribución al crear la venta. Solo se incluyen ventas saldadas sin
        devoluciones; no se recalcula catálogo ni se aplican reglas nuevas a ventas anteriores. No
        son liquidaciones ni pagos a empleados.
      </p>
      <div className="catalog-toolbar">
        <Field label="Comisiones desde">
          <input
            type="date"
            value={from}
            onChange={(e) => {
              setFrom(e.target.value)
              setPage(1)
            }}
          />
        </Field>
        <Field label="Comisiones hasta">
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
        <button type="button" disabled={q.isFetching || !enabled} onClick={() => void q.refetch()}>
          Actualizar estimaciones
        </button>
      </div>
      <p>
        {currency} · {timezone} · Hasta 93 días. Totales únicamente de la página actual.
      </p>
      <ErrorNotice error={q.error} />
      {q.data && !q.error && (
        <>
          <p>
            Ventas elegibles de la página: {q.data.summary.eligible_sales} · Excluidas:{' '}
            {q.data.summary.excluded_sales}
          </p>
          <strong>
            Base elegible de la página: {formatMoney(q.data.summary.base_amount, currency)} ·
            Comisión estimada: {formatMoney(q.data.summary.commission_amount, currency)}
          </strong>
          <div className="table-scroll">
            <table aria-label="Estimaciones de comisiones">
              <thead>
                <tr>
                  <th>Venta</th>
                  <th>Empleado registrado</th>
                  <th>Revisión</th>
                  <th>Porcentaje</th>
                  <th>Base original</th>
                  <th>Estimación</th>
                  <th>Estado</th>
                </tr>
              </thead>
              <tbody>
                {q.data.data.map((r) => (
                  <tr key={r.sale_id}>
                    <td>
                      #{r.sale_id} · Recibo {r.receipt_number}
                      <br />
                      {new Date(r.created_at).toLocaleString('es-CO', { timeZone: timezone })}
                    </td>
                    <td>{r.employee_name ?? 'Sin atribución'}</td>
                    <td>{r.policy_revision ?? '—'}</td>
                    <td>{r.percentage === null ? '—' : `${r.percentage}%`}</td>
                    <td>{r.base_amount === null ? '—' : formatMoney(r.base_amount, currency)}</td>
                    <td>
                      {r.commission_amount === null
                        ? '—'
                        : formatMoney(r.commission_amount, currency)}
                    </td>
                    <td>{states[r.status] ?? 'No disponible'}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          {q.data.meta.total === 0 && <p>Sin ventas en el periodo seleccionado.</p>}
          <Pagination meta={q.data.meta} onPage={setPage} pending={q.isFetching} />
        </>
      )}
    </section>
  )
}
