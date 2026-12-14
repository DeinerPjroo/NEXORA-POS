import { useEffect, useRef, useState } from 'react'
import { api } from '../../lib/api'
import { formatMoney } from '../../lib/money'
import { ErrorNotice } from '../../components/ui'
import { useSession } from '../auth/SessionProvider'

type Report = {
  patterns: { title: string; columns: string[]; rows: string[][] }
  count: number
  as_of: string
  timezone: string
  summary: {
    currency: string
    applied_amount: string
    refunded_amount: string
    net_paid_amount: string
  }[]
  section: { title: string; columns: string[]; rows: string[][] }
}

export function PaymentInsightsPanel({ params, ready }: { params: string; ready: boolean }) {
  const { screenBlocked } = useSession()
  const [result, setResult] = useState<{ params: string; data: Report } | null>(null)
  const [pending, setPending] = useState(false)
  const [error, setError] = useState<unknown>(null)
  const active = useRef<AbortController | null>(null)
  useEffect(() => {
    active.current?.abort()
    setResult(null)
    setError(null)
    setPending(false)
    return () => active.current?.abort()
  }, [params, screenBlocked, ready])
  async function read() {
    active.current?.abort()
    const controller = new AbortController()
    active.current = controller
    setPending(true)
    setResult(null)
    setError(null)
    try {
      const response = await api<{ data: Report }>(`finance/payments/insights?${params}`, {
        signal: controller.signal,
      })
      if (!controller.signal.aborted) setResult({ params, data: response.data })
    } catch (failure) {
      if (!controller.signal.aborted) setError(failure)
    } finally {
      if (!controller.signal.aborted) setPending(false)
    }
  }
  if (screenBlocked) return null
  const report = result?.params === params ? result.data : null
  return (
    <section className="panel cash-ledger" aria-label="Resumen de pagos del periodo">
      <h2>Resumen del periodo completo</h2>
      <p className="small muted">
        Consulta todos los pagos del filtro, sin descargar archivos. Las devoluciones son acumuladas
        actuales. Las solicitudes pendientes no son cobros.
      </p>
      <button
        type="button"
        className="button secondary"
        disabled={!ready || pending}
        onClick={() => void read()}
      >
        {pending ? 'Consultando periodo...' : 'Consultar resumen del periodo'}
      </button>
      {!ready && <p className="small muted">Aplica un periodo desde y hasta para consultar.</p>}
      <ErrorNotice error={error} />
      {report && (
        <>
          <p className="small muted">
            {report.count} pagos · Consultado{' '}
            {new Intl.DateTimeFormat('es-CO', {
              dateStyle: 'short',
              timeStyle: 'short',
              timeZone: report.timezone,
            }).format(new Date(report.as_of))}
            . No es confirmacion bancaria.
          </p>
          {report.summary.map((s) => (
            <div className="cash-session-metrics" key={s.currency}>
              <section>
                <span>Aplicado · {s.currency}</span>
                <strong>{formatMoney(s.applied_amount, s.currency)}</strong>
              </section>
              <section>
                <span>Devuelto acumulado · {s.currency}</span>
                <strong>{formatMoney(s.refunded_amount, s.currency)}</strong>
              </section>
              <section>
                <span>Neto · {s.currency}</span>
                <strong>{formatMoney(s.net_paid_amount, s.currency)}</strong>
              </section>
            </div>
          ))}
          <details>
            <summary>{report.section.title}</summary>
            <div className="table-wrap">
              <table>
                <thead>
                  <tr>
                    {report.section.columns.map((c) => (
                      <th key={c}>{c}</th>
                    ))}
                  </tr>
                </thead>
                <tbody>
                  {report.section.rows.map((row, i) => (
                    <tr key={i}>
                      {row.map((cell, j) => (
                        <td key={j}>{cell}</td>
                      ))}
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
            <p className="small muted">
              Cada pago se cuenta una vez; las ventas distintas pueden repetirse entre grupos y no
              deben sumarse como ventas nuevas.
            </p>
          </details>
          <details>
            <summary>{report.patterns.title}</summary>
            <div className="table-wrap">
              <table>
                <thead>
                  <tr>
                    {report.patterns.columns.map((column) => (
                      <th key={column}>{column}</th>
                    ))}
                  </tr>
                </thead>
                <tbody>
                  {report.patterns.rows.map((row, i) => (
                    <tr key={i}>
                      {row.map((cell, j) => (
                        <td key={j}>{cell}</td>
                      ))}
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
            <p className="small muted">
              Se consideran los pagos anteriores a cada cobro, incluso fuera del periodo. Los
              subconjuntos pueden coincidir y no se suman al total ni representan el estado actual
              de la venta.
            </p>
          </details>
        </>
      )}
    </section>
  )
}
