import { useEffect, useRef, useState } from 'react'
import { api } from '../../lib/api'
import { ErrorNotice } from '../../components/ui'
import { formatMoney } from '../../lib/money'
import { useSession } from '../auth/SessionProvider'

type Report = {
  count: number
  from: string
  to: string
  timezone: string
  generated_at: string
  file_name: string
  spreadsheet_base64: string
  summary: {
    currency: string
    applied_amount: string
    refunded_amount: string
    net_paid_amount: string
  }[]
}

export function PaymentReportExport({ params, ready }: { params: string; ready: boolean }) {
  const { screenBlocked, session } = useSession()
  const hidden = screenBlocked || !session
  const blocked = useRef(hidden)
  blocked.current = hidden
  const controller = useRef<AbortController | null>(null)
  const [report, setReport] = useState<Report | null>(null)
  const [error, setError] = useState<unknown>(null)
  const [pending, setPending] = useState(false)
  useEffect(
    () => () => {
      controller.current?.abort()
    },
    [],
  )
  useEffect(() => {
    if (hidden) {
      controller.current?.abort()
      setReport(null)
      setError(null)
      setPending(false)
    }
  }, [hidden])
  async function prepare() {
    controller.current?.abort()
    const current = new AbortController()
    controller.current = current
    setReport(null)
    setError(null)
    setPending(true)
    try {
      const result = await api<Report>(`finance/payments/report?${params}`, {
        signal: current.signal,
      })
      if (!blocked.current && !current.signal.aborted) setReport(result)
    } catch (e) {
      if (!current.signal.aborted && !blocked.current) setError(e)
    } finally {
      if (!current.signal.aborted) setPending(false)
    }
  }
  function download() {
    if (!report || blocked.current) return
    const bytes = Uint8Array.from(atob(report.spreadsheet_base64), (c) => c.charCodeAt(0))
    const url = URL.createObjectURL(
      new Blob([bytes], {
        type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
      }),
    )
    const anchor = document.createElement('a')
    anchor.href = url
    anchor.download = report.file_name
    anchor.click()
    setTimeout(() => URL.revokeObjectURL(url), 1000)
  }
  if (hidden) return null
  return (
    <section className="panel" aria-label="Reporte completo de pagos">
      <h2>Reporte del filtro completo · Excel</h2>
      <p>
        Aplica un período desde/hasta. Incluye todas las páginas del filtro: hasta 2000 pagos y
        50000 devoluciones, sin truncar resultados.
      </p>
      <p>
        Las fechas corresponden al pago; las devoluciones son acumuladas al consultar. El neto no es
        ganancia ni confirmación bancaria.
      </p>
      <button type="button" disabled={!ready || pending} onClick={() => void prepare()}>
        {pending ? 'Preparando reporte…' : 'Preparar reporte Excel'}
      </button>
      <ErrorNotice error={error} />
      {report && (
        <>
          <p>
            {report.count} pagos · {report.from} a {report.to} · {report.timezone} · Consultado{' '}
            {new Date(report.generated_at).toLocaleString('es-CO', { timeZone: report.timezone })}
          </p>
          <div className="table-scroll">
            <table aria-label="Resumen de todas las páginas">
              <thead>
                <tr>
                  <th>Moneda</th>
                  <th>Aplicado</th>
                  <th>Devuelto acumulado</th>
                  <th>Neto</th>
                </tr>
              </thead>
              <tbody>
                {report.summary.map((s) => (
                  <tr key={s.currency}>
                    <td>{s.currency}</td>
                    <td>{formatMoney(s.applied_amount, s.currency)}</td>
                    <td>{formatMoney(s.refunded_amount, s.currency)}</td>
                    <td>{formatMoney(s.net_paid_amount, s.currency)}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          <p>
            Excel conserva los importes como texto decimal exacto. Las referencias se exportan como
            texto, nunca como fórmulas.
          </p>
          <button type="button" className="button-primary" onClick={download}>
            Descargar Excel
          </button>
        </>
      )}
    </section>
  )
}
