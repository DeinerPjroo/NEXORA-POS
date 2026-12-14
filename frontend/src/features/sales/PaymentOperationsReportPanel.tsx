import { useEffect, useRef, useState } from 'react'
import { api } from '../../lib/api'
import { ErrorNotice, Field } from '../../components/ui'
import { useCan, useSession } from '../auth/SessionProvider'
import { PaymentReportExport } from './PaymentReportExport'

type Report = {
  count: number
  generated_at: string
  timezone: string
  notes: string
  sections: { title: string; columns: string[]; rows: string[][] }[]
}

export function PaymentOperationsReportPanel({ branch }: { branch: string }) {
  const [from, setFrom] = useState('')
  const [to, setTo] = useState('')
  const [employee, setEmployee] = useState('')
  const [device, setDevice] = useState('')
  const [pending, setPending] = useState(false)
  const [result, setResult] = useState<{ scope: string; report: Report } | null>(null)
  const [error, setError] = useState<unknown>(null)
  const can = useCan()
  const { screenBlocked } = useSession()
  const params = new URLSearchParams({ from, to })
  if (branch) params.set('branch_id', branch)
  if (employee) params.set('employee_name', employee)
  if (device) params.set('device_id', device)
  const scope = params.toString()
  const active = useRef<AbortController | null>(null)
  useEffect(() => {
    active.current?.abort()
    setResult(null)
    setError(null)
    setPending(false)
    return () => active.current?.abort()
  }, [scope, screenBlocked])
  const report = result?.scope === scope ? result.report : null
  async function read() {
    active.current?.abort()
    const controller = new AbortController()
    active.current = controller
    setPending(true)
    setResult(null)
    setError(null)
    try {
      const response = await api<{ data: Report }>(`finance/payment-operations?${scope}`, {
        signal: controller.signal,
      })
      if (!controller.signal.aborted) setResult({ scope, report: response.data })
    } catch (failure) {
      if (!controller.signal.aborted) setError(failure)
    } finally {
      if (!controller.signal.aborted) setPending(false)
    }
  }
  if (screenBlocked) return null
  return (
    <details className="panel cash-ledger">
      <summary>Informe de verificaciones y Nexora Capture</summary>
      <div className="form-grid">
        <Field label="Verificaciones desde">
          <input type="date" value={from} onChange={(e) => setFrom(e.target.value)} />
        </Field>
        <Field label="Verificaciones hasta">
          <input
            type="date"
            min={from || undefined}
            value={to}
            onChange={(e) => setTo(e.target.value)}
          />
        </Field>
        {can('team.view') && (
          <Field label="Solicitante (nombre actual)">
            <input maxLength={120} value={employee} onChange={(e) => setEmployee(e.target.value)} />
          </Field>
        )}
        <Field
          label="Dispositivo vinculado (ID)"
          hint="Solo filtra Capture y comprobantes, no las solicitudes de verificacion."
        >
          <input type="number" min="1" value={device} onChange={(e) => setDevice(e.target.value)} />
        </Field>
      </div>
      <p className="small muted">
        Usa la sucursal seleccionada arriba. Se consulta el periodo completo, independiente del
        filtro de estado de las tarjetas.
      </p>
      <button
        type="button"
        className="button secondary"
        disabled={!from || !to || to < from || pending}
        onClick={() => void read()}
      >
        {pending ? 'Consultando...' : 'Consultar verificaciones del periodo'}
      </button>
      <ErrorNotice error={error} />
      {report && (
        <div aria-label="Resultado verificaciones y Capture" role="region">
          <p>
            {report.count} solicitudes de verificacion · Consultado{' '}
            {new Intl.DateTimeFormat('es-CO', {
              timeZone: report.timezone,
              dateStyle: 'short',
              timeStyle: 'short',
            }).format(new Date(report.generated_at))}
          </p>
          <p className="small muted">{report.notes}</p>
          {report.sections.map((section) => (
            <section key={section.title}>
              <h3>{section.title}</h3>
              <div className="table-wrap">
                <table>
                  <thead>
                    <tr>
                      {section.columns.map((c) => (
                        <th key={c}>{c}</th>
                      ))}
                    </tr>
                  </thead>
                  <tbody>
                    {section.rows.map((row, i) => (
                      <tr key={i}>
                        {row.map((cell, j) => (
                          <td key={j}>{cell}</td>
                        ))}
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            </section>
          ))}
        </div>
      )}
      {can('payments.reports.export') && (
        <PaymentReportExport
          key={scope}
          domain="payment-operations"
          params={scope}
          ready={!!from && !!to && to >= from && !pending}
        />
      )}
    </details>
  )
}
