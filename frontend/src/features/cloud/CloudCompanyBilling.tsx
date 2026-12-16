import { randomUuid } from '../../lib/uuid'
import { useEffect, useState, type FormEvent } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { ErrorNotice, Field, Loading, Modal } from '../../components/ui'
import { ReportPrintSurface } from '../../components/ReportPrintPreview'
import { ApiError } from '../../lib/api'
import { formatMoney } from '../../lib/money'
import { Pagination } from '../catalog/catalog-ui'
import type { CatalogPage } from '../catalog/types'
import { cloudApi } from './cloud-api'

type Balance = {
  revision: number
  paid: string
  credited: string
  due: string
  status: string
  overdue: boolean
}
type Document = {
  id: number
  concept: string
  currency: string
  amount: string
  issued_on: string
  due_on: string
  timezone: string
  period_from: string
  period_to: string
  source_event_id: number
  contract_snapshot: { plan_version_id: number }
  balance: Balance
}
type Entry = {
  id: number
  kind: string
  amount: string
  reason: string
  created_by: number
  occurred_on: string
  reference: string | null
  method: string | null
  reversible_amount: string
}
type Detail = Document & { entries: { data: Entry[]; current_page: number; last_page: number } }
type Period = {
  id: number
  amount: string
  currency: string
  starts_at: string
  ends_at: string
  timezone: string
  plan_version_id: number
}
type Command = {
  kind: 'issue' | 'payment' | 'credit' | 'payment_reversal' | 'credit_reversal'
  document?: Document
  target?: Entry
}
type Report = {
  company_name: string
  from: string
  to: string
  columns: string[]
  rows: string[][]
  summary: ({ currency: string } & Record<string, string>)[]
  notes: string
  file_name: string
  spreadsheet_base64: string
  generated_at: string
}
const labels: Record<string, string> = {
  pending: 'Pendiente',
  partial: 'Con abonos',
  paid: 'Pagado',
  settled: 'Saldado con ajuste',
  payment: 'Pago manual',
  credit: 'Ajuste autorizado',
  payment_reversal: 'Reversion de pago',
  credit_reversal: 'Reversion de ajuste',
}
const code = (id: number) => `NC-${String(id).padStart(6, '0')}`
const today = (zone = 'UTC') =>
  new Intl.DateTimeFormat('en-CA', {
    timeZone: zone,
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
  }).format(new Date())

export function CloudCompanyBilling({
  companyId,
  userId,
  permissions,
}: {
  companyId: number
  userId: number
  permissions: string[]
}) {
  const can = (key: string) => permissions.includes(`cloud.billing.${key}`)
  const [open, setOpen] = useState(false)
  const [page, setPage] = useState(1)
  const [state, setState] = useState('all')
  const [selected, setSelected] = useState<number | null>(null)
  const [historyPage, setHistoryPage] = useState(1)
  const [command, setCommand] = useState<Command | null>(null)
  const [from, setFrom] = useState(today().slice(0, 7) + '-01')
  const [to, setTo] = useState(today())
  const [basis, setBasis] = useState('documents')
  const [report, setReport] = useState<Report | null>(null)
  const [reportBusy, setReportBusy] = useState(false)
  const [error, setError] = useState<unknown>(null)
  const client = useQueryClient()
  const path = `companies/${companyId}/billing`
  const key = ['cloud', 'billing', userId, companyId]
  const list = useQuery({
    queryKey: [...key, 'list', state, page],
    enabled: open && !command,
    refetchOnWindowFocus: false,
    queryFn: ({ signal }) =>
      cloudApi<CatalogPage<Document>>(`${path}?state=${state}&page=${page}`, { signal }),
  })
  const detail = useQuery({
    queryKey: [...key, 'detail', selected, historyPage],
    enabled: open && selected !== null && !command,
    refetchOnWindowFocus: false,
    queryFn: ({ signal }) =>
      cloudApi<{ data: Detail }>(`${path}/${selected}?page=${historyPage}`, { signal }),
  })
  const document = detail.data?.data
  function refreshed() {
    setCommand(null)
    void client.invalidateQueries({ queryKey: key })
  }
  async function prepare(print: boolean) {
    setError(null)
    setReportBusy(true)
    try {
      const data = await cloudApi<Report>(
        `${path}/report?from=${from}&to=${to}&basis=${basis}&state=${state}`,
      )
      if (print) {
        setReport(data)
        return
      }
      const bytes = Uint8Array.from(atob(data.spreadsheet_base64), (c) => c.charCodeAt(0))
      const url = URL.createObjectURL(
        new Blob([bytes], {
          type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        }),
      )
      const link = window.document.createElement('a')
      link.href = url
      link.download = data.file_name
      link.click()
      setTimeout(() => URL.revokeObjectURL(url), 1000)
    } catch (e) {
      setError(e)
    } finally {
      setReportBusy(false)
    }
  }
  return (
    <section className="panel">
      <button
        className="cloud-action"
        aria-expanded={open}
        disabled={!!command}
        onClick={() => setOpen(!open)}
      >
        Facturacion SaaS
      </button>
      {open && (
        <>
          <h3>Documentos comerciales internos de Nexora Cloud</h3>
          <p>
            Registro manual independiente de las ventas y cajas del restaurante. No es facturacion
            DIAN ni confirmacion bancaria; no renueva ni modifica licencias.
          </p>
          <ErrorNotice error={error ?? list.error ?? detail.error} />
          <div className="operation-toolbar">
            <Field label="Estado de documentos SaaS">
              <select
                value={state}
                disabled={!!command}
                onChange={(e) => {
                  setState(e.target.value)
                  setPage(1)
                }}
              >
                <option value="all">Todos</option>
                <option value="pending">Pendientes</option>
                <option value="paid">Pagados o saldados</option>
                <option value="overdue">Vencidos</option>
              </select>
            </Field>
            <button
              disabled={list.isFetching || !!command}
              onClick={() => void client.invalidateQueries({ queryKey: key })}
            >
              Actualizar documentos
            </button>
            {can('issue') && (
              <button className="button primary" onClick={() => setCommand({ kind: 'issue' })}>
                Emitir documento interno
              </button>
            )}
          </div>
          {list.isPending ? (
            <Loading />
          ) : (
            list.data && (
              <>
                <div className="table-scroll">
                  <table aria-label="Documentos comerciales SaaS">
                    <thead>
                      <tr>
                        <th>Documento</th>
                        <th>Concepto</th>
                        <th>Emision / vence</th>
                        <th>Total</th>
                        <th>Pendiente</th>
                        <th>Estado</th>
                        <th>Acciones</th>
                      </tr>
                    </thead>
                    <tbody>
                      {list.data.data.map((row) => (
                        <tr key={row.id}>
                          <td>{code(row.id)}</td>
                          <td>{row.concept}</td>
                          <td>
                            {row.issued_on} / {row.due_on}
                          </td>
                          <td>{formatMoney(row.amount, row.currency)}</td>
                          <td>{formatMoney(row.balance.due, row.currency)}</td>
                          <td>
                            {labels[row.balance.status]}
                            {row.balance.overdue ? ' - Vencido' : ''}
                          </td>
                          <td>
                            <button
                              onClick={() => {
                                setSelected(row.id)
                                setHistoryPage(1)
                              }}
                            >
                              Ver documento {code(row.id)}
                            </button>
                          </td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
                {list.data.meta.total === 0 && (
                  <p>Sin documentos comerciales registrados para este filtro.</p>
                )}
                <Pagination meta={list.data.meta} onPage={setPage} pending={list.isFetching} />
              </>
            )
          )}
          {selected !== null && detail.isPending && <Loading />}
          {document && !detail.error && (
            <article aria-label="Detalle de documento SaaS" className="panel">
              <h4>
                {code(document.id)} - {document.concept}
              </h4>
              <p>
                Periodo contractual #{document.source_event_id} · Version #
                {document.contract_snapshot.plan_version_id} ·{' '}
                {new Date(document.period_from).toLocaleString('es-CO', {
                  timeZone: document.timezone,
                })}{' '}
                a{' '}
                {new Date(document.period_to).toLocaleString('es-CO', {
                  timeZone: document.timezone,
                })}{' '}
                (exclusivo).
              </p>
              <p>
                Total: {formatMoney(document.amount, document.currency)} · Cobrado neto:{' '}
                {formatMoney(document.balance.paid, document.currency)} · Ajustado:{' '}
                {formatMoney(document.balance.credited, document.currency)} · Pendiente:{' '}
                <strong>{formatMoney(document.balance.due, document.currency)}</strong>
              </p>
              <div className="operation-toolbar">
                {can('payments') && document.balance.due !== '0.00' && (
                  <button
                    disabled={detail.isFetching}
                    onClick={() => setCommand({ kind: 'payment', document })}
                  >
                    Registrar pago comercial
                  </button>
                )}
                {can('adjust') && document.balance.due !== '0.00' && (
                  <button
                    disabled={detail.isFetching}
                    onClick={() => setCommand({ kind: 'credit', document })}
                  >
                    Registrar ajuste comercial
                  </button>
                )}
                <button onClick={() => setSelected(null)}>Cerrar documento</button>
              </div>
              <div className="table-scroll">
                <table aria-label="Historial financiero SaaS">
                  <thead>
                    <tr>
                      <th>Movimiento</th>
                      <th>Fecha declarada</th>
                      <th>Importe</th>
                      <th>Metodo / referencia</th>
                      <th>Responsable</th>
                      <th>Motivo</th>
                      <th>Acciones</th>
                    </tr>
                  </thead>
                  <tbody>
                    {document.entries.data.map((entry) => (
                      <tr key={entry.id}>
                        <td>
                          #{entry.id} {labels[entry.kind]}
                        </td>
                        <td>{entry.occurred_on}</td>
                        <td>{formatMoney(entry.amount, document.currency)}</td>
                        <td>
                          {entry.method ?? 'No aplica'} / {entry.reference ?? 'Sin referencia'}
                        </td>
                        <td>Cloud #{entry.created_by}</td>
                        <td>{entry.reason}</td>
                        <td>
                          {can('adjust') && entry.reversible_amount !== '0.00' && (
                            <button
                              disabled={detail.isFetching}
                              onClick={() =>
                                setCommand({
                                  kind:
                                    entry.kind === 'payment'
                                      ? 'payment_reversal'
                                      : 'credit_reversal',
                                  document,
                                  target: entry,
                                })
                              }
                            >
                              Revertir movimiento #{entry.id}
                            </button>
                          )}
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
              <p>
                Pagina {document.entries.current_page} de {document.entries.last_page}
              </p>
              <button disabled={historyPage <= 1} onClick={() => setHistoryPage(historyPage - 1)}>
                Movimientos anteriores
              </button>
              <button
                disabled={historyPage >= document.entries.last_page}
                onClick={() => setHistoryPage(historyPage + 1)}
              >
                Mas movimientos
              </button>
            </article>
          )}
          {can('export') && (
            <section aria-label="Informes comerciales SaaS">
              <h4>Informes comerciales internos</h4>
              <div className="operation-toolbar">
                <Field label="Informe SaaS desde">
                  <input type="date" value={from} onChange={(e) => setFrom(e.target.value)} />
                </Field>
                <Field label="Informe SaaS hasta">
                  <input type="date" value={to} onChange={(e) => setTo(e.target.value)} />
                </Field>
                <Field label="Base del informe SaaS">
                  <select value={basis} onChange={(e) => setBasis(e.target.value)}>
                    <option value="documents">Documentos por emision y saldos actuales</option>
                    <option value="payments">Pagos y reversiones por fecha declarada</option>
                  </select>
                </Field>
                <button disabled={reportBusy || !from || !to} onClick={() => void prepare(false)}>
                  Exportar Excel SaaS
                </button>
                <button disabled={reportBusy || !from || !to} onClick={() => void prepare(true)}>
                  Vista PDF SaaS
                </button>
              </div>
              <p>
                Monedas separadas. Las referencias y fechas de pagos son declaraciones del operador.
              </p>
            </section>
          )}
        </>
      )}
      {command && (
        <BillingCommand
          key={`${command.kind}-${command.document?.id}-${command.target?.id}`}
          companyId={companyId}
          command={command}
          onClose={refreshed}
        />
      )}
      {report && (
        <ReportPrintSurface onClose={() => setReport(null)}>
          <article className="report-a4">
            <h1>Nexora Cloud - Documento comercial interno</h1>
            <h2>{report.company_name}</h2>
            <p>
              {report.from} a {report.to} · Consultado: {report.generated_at}
            </p>
            <p>{report.notes}</p>
            {report.summary.map((s) => (
              <p key={s.currency}>
                {s.currency}:{' '}
                {Object.entries(s)
                  .filter(([k]) => k !== 'currency')
                  .map(([k, v]) => `${k}: ${v}`)
                  .join(' · ')}
              </p>
            ))}
            <table>
              <thead>
                <tr>
                  {report.columns.map((c) => (
                    <th key={c}>{c}</th>
                  ))}
                </tr>
              </thead>
              <tbody>
                {report.rows.map((row, i) => (
                  <tr key={i}>
                    {row.map((cell, j) => (
                      <td key={j}>{cell}</td>
                    ))}
                  </tr>
                ))}
              </tbody>
            </table>
          </article>
        </ReportPrintSurface>
      )}
    </section>
  )
}

function BillingCommand({
  companyId,
  command,
  onClose,
}: {
  companyId: number
  command: Command
  onClose: () => void
}) {
  const [periodPage, setPeriodPage] = useState(1)
  const periods = useQuery({
    queryKey: ['cloud', 'billing-periods', companyId, periodPage],
    enabled: command.kind === 'issue',
    queryFn: ({ signal }) =>
      cloudApi<CatalogPage<Period>>(
        `companies/${companyId}/subscription/history?page=${periodPage}`,
        { signal },
      ),
  })
  const [periodId, setPeriodId] = useState<number | null>(null)
  const period = periods.data?.data.find((p) => p.id === periodId)
  const [payload, setPayload] = useState<Record<string, unknown> | null>(null)
  const [pending, setPending] = useState(false)
  const [error, setError] = useState<unknown>(null)
  const [method, setMethod] = useState('transfer')
  const issue = command.kind === 'issue'
  useEffect(() => {
    if (!payload) return
    const warn = (e: BeforeUnloadEvent) => {
      e.preventDefault()
      e.returnValue = ''
    }
    window.addEventListener('beforeunload', warn)
    return () => window.removeEventListener('beforeunload', warn)
  }, [payload])
  async function send(body: Record<string, unknown>) {
    setPayload(body)
    setPending(true)
    setError(null)
    try {
      await cloudApi(
        `companies/${companyId}/billing${issue ? '' : `/${command.document!.id}/entries`}`,
        { method: 'POST', body },
      )
      setPayload(null)
      onClose()
    } catch (e) {
      setError(e)
      if (e instanceof ApiError && [401, 403, 404, 409, 419, 422].includes(e.status))
        setPayload(null)
    } finally {
      setPending(false)
    }
  }
  function submit(e: FormEvent<HTMLFormElement>) {
    e.preventDefault()
    if (payload) {
      void send(payload)
      return
    }
    const f = new FormData(e.currentTarget)
    const common = {
      operation_id: randomUuid(),
      observations: String(f.get('observations') ?? '') || null,
      confirmed: true,
    }
    if (issue) {
      if (!period) return
      void send({
        ...common,
        source_event_id: period.id,
        expected_currency: period.currency,
        expected_amount: period.amount,
        concept: f.get('concept'),
        due_on: f.get('due_on'),
      })
    } else {
      void send({
        ...common,
        kind: command.kind,
        revision: command.document!.balance.revision,
        expected_due: command.document!.balance.due,
        currency: command.document!.currency,
        amount: String(f.get('amount')).replace(',', '.'),
        reason: f.get('reason'),
        ...(command.kind === 'payment'
          ? {
              method,
              reference: String(f.get('reference') ?? '') || null,
              occurred_on: f.get('occurred_on'),
            }
          : {}),
        ...(command.target ? { target_entry_id: command.target.id } : {}),
      })
    }
  }
  const title = issue ? 'Emitir documento comercial interno' : labels[command.kind]
  return (
    <Modal title={title} locked={!!payload} onClose={onClose}>
      <form className="form-stack" onSubmit={submit}>
        <p>
          Operacion comercial interna de Nexora Cloud. No envia dinero ni confirma pagos bancarios.
        </p>
        <ErrorNotice error={error ?? periods.error} />
        {payload && !pending && (
          <p role="alert">
            Respuesta incierta. Reintenta la misma operacion sin cambiar sus datos.
          </p>
        )}
        <fieldset className="form-stack" disabled={!!payload}>
          {issue ? (
            <>
              <Field label="Periodo contractual a documentar">
                <select
                  value={periodId ?? ''}
                  required
                  onChange={(e) => setPeriodId(Number(e.target.value) || null)}
                >
                  <option value="">Selecciona un periodo registrado</option>
                  {periods.data?.data.map((p) => (
                    <option value={p.id} key={p.id}>
                      #{p.id} - Version {p.plan_version_id} - {formatMoney(p.amount, p.currency)}
                    </option>
                  ))}
                </select>
              </Field>
              {periods.data && (
                <Pagination
                  meta={periods.data.meta}
                  pending={periods.isFetching}
                  onPage={(p) => {
                    setPeriodId(null)
                    setPeriodPage(p)
                  }}
                />
              )}
              {period && (
                <p>
                  Importe contractual:{' '}
                  <strong>{formatMoney(period.amount, period.currency)}</strong>.{' '}
                  {new Date(period.starts_at).toLocaleString('es-CO', {
                    timeZone: period.timezone,
                  })}{' '}
                  a{' '}
                  {new Date(period.ends_at).toLocaleString('es-CO', { timeZone: period.timezone })}{' '}
                  (exclusivo).
                </p>
              )}
              <Field label="Concepto comercial SaaS">
                <input
                  name="concept"
                  required
                  minLength={3}
                  maxLength={200}
                  defaultValue="Suscripcion Nexora POS"
                />
              </Field>
              <Field label="Vencimiento del documento SaaS">
                <input name="due_on" type="date" required defaultValue={today(period?.timezone)} />
              </Field>
            </>
          ) : (
            <>
              <p>
                {code(command.document!.id)} · Pendiente:{' '}
                {formatMoney(command.document!.balance.due, command.document!.currency)}
                {command.target &&
                  ` · Reversible: ${formatMoney(command.target.reversible_amount, command.document!.currency)}`}
              </p>
              <Field label="Importe comercial SaaS">
                <input
                  name="amount"
                  required
                  inputMode="decimal"
                  pattern="[0-9]+([.,][0-9]{1,2})?"
                  maxLength={18}
                />
              </Field>
              {command.kind === 'payment' && (
                <>
                  <Field label="Metodo de pago comercial">
                    <select value={method} onChange={(e) => setMethod(e.target.value)}>
                      <option value="transfer">Transferencia declarada</option>
                      <option value="cash">Efectivo declarado</option>
                      <option value="card">Tarjeta declarada</option>
                      <option value="other">Otro metodo declarado</option>
                    </select>
                  </Field>
                  <Field label="Referencia del pago comercial">
                    <input name="reference" maxLength={120} required={method !== 'cash'} />
                  </Field>
                  <Field label="Fecha declarada del pago comercial">
                    <input
                      type="date"
                      name="occurred_on"
                      required
                      defaultValue={today(command.document!.timezone)}
                    />
                  </Field>
                </>
              )}
              <Field label="Motivo de la operacion comercial">
                <textarea name="reason" required minLength={3} maxLength={500} />
              </Field>
            </>
          )}
          <Field label="Observaciones comerciales">
            <textarea name="observations" maxLength={1000} />
          </Field>
          <label>
            <input type="checkbox" required /> Confirmo los datos y la operacion comercial interna.
          </label>
        </fieldset>
        <div className="form-actions">
          <button type="button" disabled={!!payload} onClick={onClose}>
            Cerrar
          </button>
          <button
            className="button primary"
            disabled={pending || (!payload && issue && !period)}
            type="submit"
          >
            {payload
              ? 'Reintentar misma operacion'
              : issue
                ? 'Confirmar documento interno'
                : 'Confirmar movimiento comercial'}
          </button>
        </div>
      </form>
    </Modal>
  )
}
