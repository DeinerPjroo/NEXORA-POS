import { useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { ErrorNotice, Field, Loading } from '../../components/ui'
import { formatMoney } from '../../lib/money'
import { cloudApi } from './cloud-api'
import { CloudDashboardPortfolio } from './CloudDashboardPortfolio'
import { CloudFinancialEvolution, type FinancialDay } from './CloudFinancialEvolution'

type Metrics = {
  currency: string
  billed: string
  received: string
  reversed: string
  net_received: string
  outstanding: string
  overdue: string
  documents: number
}

export function CloudDashboard({ portfolio = false }: { portfolio?: boolean }) {
  const queryClient = useQueryClient()
  const today = new Intl.DateTimeFormat('en-CA', { timeZone: 'America/Bogota' }).format(new Date())
  const [from, setFrom] = useState(today.slice(0, 8) + '01')
  const [to, setTo] = useState(today)
  const [period, setPeriod] = useState({ from, to })
  const report = useQuery({
    queryKey: ['cloud', 'financial-dashboard', period],
    queryFn: ({ signal }) =>
      cloudApi<{
        generated_at: string
        currencies: Metrics[]
        contractual: { currency: string; mrr: string; arr: string; contracts: number }[]
        excluded_current_periods: number
        evolution: { currency: string; days: FinancialDay[] }[]
      }>(`dashboard/financial?from=${period.from}&to=${period.to}`, { signal }),
  })
  return (
    <section className="panel" aria-label="Resumen financiero SaaS">
      <h2>Actividad comercial SaaS</h2>
      <form
        className="operation-toolbar"
        onSubmit={(e) => {
          e.preventDefault()
          if (from === period.from && to === period.to) {
            void report.refetch()
            if (portfolio)
              void queryClient.invalidateQueries({
                queryKey: ['cloud', 'portfolio-dashboard', from, to],
              })
          } else setPeriod({ from, to })
        }}
      >
        <Field label="Dashboard desde">
          <input type="date" required value={from} onChange={(e) => setFrom(e.target.value)} />
        </Field>
        <Field label="Dashboard hasta">
          <input
            type="date"
            required
            min={from}
            value={to}
            onChange={(e) => setTo(e.target.value)}
          />
        </Field>
        <button type="submit" disabled={report.isFetching}>
          Consultar actividad SaaS
        </button>
      </form>
      {portfolio && <CloudDashboardPortfolio from={period.from} to={period.to} />}
      <p>
        Documentado por fecha de emision. Cobros y reversiones por fecha declarada; registro manual,
        sin confirmacion bancaria. Saldos pendientes y vencidos actuales de todos los documentos,
        independientes del periodo.
      </p>
      {report.isPending ? (
        <Loading />
      ) : report.error ? (
        <ErrorNotice error={report.error} />
      ) : (
        <>
          <small>Consultado: {new Date(report.data.generated_at).toLocaleString('es-CO')}</small>
          {report.data.evolution.map((row) => (
            <CloudFinancialEvolution key={row.currency} currency={row.currency} days={row.days} />
          ))}
          <article className="panel" aria-label="Ingresos recurrentes contractuales">
            <h3>MRR / ARR contractuales actuales</h3>
            <p>
              Periodos mensuales y anuales con cobertura vigente. MRR normaliza el importe anual
              entre 12; ARR anualiza el mensual. No son cobros ni una promesa de renovacion. Una
              continuidad detenida o acceso restringido no elimina el periodo contratado vigente.
              Pruebas, periodos futuros, vencidos y gracia no generan ingreso recurrente.
            </p>
            {!report.data.contractual.length && <p>Sin periodos recurrentes vigentes.</p>}
            {report.data.contractual.map((row) => (
              <div className="cloud-account-grid" key={row.currency}>
                <strong>
                  {row.currency} · {row.contracts} contratos vigentes
                </strong>
                <div>
                  MRR <h3>{formatMoney(row.mrr, row.currency)}</h3>
                </div>
                <div>
                  ARR <h3>{formatMoney(row.arr, row.currency)}</h3>
                </div>
              </div>
            ))}
            <small>
              {report.data.excluded_current_periods} periodos actuales excluidos por prueba o
              formato no compatible. Metricas actuales independientes del filtro; redondeo final por
              moneda.
            </small>
          </article>
          {!report.data.currencies.length && <p>Sin documentos comerciales registrados.</p>}
          {report.data.currencies.map((row) => (
            <article className="panel" key={row.currency} aria-label={`Metricas ${row.currency}`}>
              <h3>{row.currency}</h3>
              <div className="cloud-account-grid">
                {(
                  [
                    ['billed', 'Documentado en el periodo'],
                    ['received', 'Recibido en el periodo'],
                    ['reversed', 'Revertido en el periodo'],
                    ['net_received', 'Recibido neto en el periodo'],
                    ['outstanding', 'Saldo pendiente actual'],
                    ['overdue', 'Saldo vencido actual'],
                  ] as const
                ).map(([key, label]) => (
                  <div key={key}>
                    <span>{label}</span>
                    <h3>{formatMoney(row[key], row.currency)}</h3>
                  </div>
                ))}
              </div>
              <small>{row.documents} documentos emitidos en el periodo</small>
            </article>
          ))}
        </>
      )}
    </section>
  )
}
