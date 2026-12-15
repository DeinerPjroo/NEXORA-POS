import { ReportPrintPreview } from '../../components/ReportPrintPreview'
import { useEffect, useRef, useState } from 'react'
import { api } from '../../lib/api'
import { ErrorNotice } from '../../components/ui'
import { formatMoney } from '../../lib/money'
import { useSession } from '../auth/SessionProvider'

type Report = {
  sections?: { title: string; columns: string[]; rows: string[][] }[]
  company_name: string
  period_label?: string
  columns: string[]
  payment_rows?: string[][]
  sale_rows?: string[][]
  product_rows?: string[][]
  consumption_rows?: string[][]
  payable_rows?: string[][]
  activity_rows?: string[][]
  refund_columns?: string[]
  refund_rows?: string[][]
  notes?: string
  filters: {
    discounts_only?: boolean | string
    group_by?: string
    state?: string
    search?: string
    branch_id?: number | null
    cash_session_id?: number | null
    device_id?: number | null
    method_name?: string | null
    instrument_name?: string | null
    employee_name?: string | null
    channel?: string | null
    method_kind?: string | null
    reference?: string | null
    review_status?: string | null
  }
  count: number
  from: string
  to: string
  timezone: string
  generated_at: string
  file_name: string
  spreadsheet_base64: string
  summary: ({ currency?: string; unit?: string } & Record<string, string | null | undefined>)[]
}

const PAYMENT_METRICS = [
  ['applied_amount', 'Aplicado'],
  ['refunded_amount', 'Devuelto acumulado'],
  ['net_paid_amount', 'Neto'],
] as const
const SALE_METRICS = [
  ['subtotal', 'Subtotal original'],
  ['discount_amount', 'Descuentos'],
  ['tax_amount', 'Impuestos persistidos'],
  ['tip_amount', 'Propinas'],
  ['delivery_fee_total', 'Domicilios'],
  ['total', 'Total original'],
  ['paid_amount', 'Pagado acumulado'],
  ['refunded_amount', 'Devuelto acumulado'],
  ['net_paid_amount', 'Neto cobrado'],
  ['balance_due', 'Pendiente'],
  ['cancelled_balance', 'Saldo cancelado'],
  ['effective_total', 'Total ajustado actual'],
] as const
const PRODUCT_METRICS = [
  ['product_net_amount', 'Base original sin impuestos'],
  ['paid_amount', 'Pagado de ventas'],
  ['refunded_amount', 'Devoluciones de ventas sin asignar'],
  ['net_paid_amount', 'Neto cobrado de ventas'],
  ['balance_due', 'Pendiente de ventas'],
] as const
const CONSUMPTION_METRICS = [
  ['consumed_quantity', 'Consumo'],
  ['waste_quantity', 'Merma identificada'],
  ['recovered_quantity', 'Recuperado'],
  ['net_outflow_quantity', 'Salida neta'],
] as const
const PAYABLE_METRICS = [
  ['amount', 'Original'],
  ['credited', 'Notas de credito'],
  ['paid', 'Pagado bruto'],
  ['recovered', 'Recuperado'],
  ['net_paid', 'Pago neto'],
  ['due', 'Pendiente'],
] as const
export function PaymentReportExport({
  params,
  ready,
  domain = 'payments',
  recipeVersion,
  costHistory = false,
}: {
  params: string
  ready: boolean
  recipeVersion?: { recipeId: number; versionId: number }
  costHistory?: boolean
  domain?:
    | 'payments'
    | 'payment-operations'
    | 'sales'
    | 'products'
    | 'consumption'
    | 'payables'
    | 'expenses'
    | 'cancellations'
    | 'production'
    | 'profitability'
    | 'inventory'
    | 'inventory-movements'
    | 'inventory-lots'
}) {
  const subject =
    domain === 'payment-operations'
      ? 'solicitudes de verificacion'
      : domain === 'inventory-lots'
        ? 'lotes y vencimientos'
        : domain === 'inventory-movements'
          ? 'movimientos de inventario'
          : domain === 'inventory'
            ? 'existencias'
            : domain === 'profitability'
              ? 'rentabilidad estimada'
              : domain === 'production'
                ? costHistory
                  ? 'costos registrados'
                  : 'costos estimados'
                : domain === 'expenses'
                  ? 'egresos'
                  : domain === 'cancellations'
                    ? 'cancelaciones'
                    : domain === 'payments'
                      ? 'pagos'
                      : domain === 'sales'
                        ? 'ventas'
                        : domain === 'products'
                          ? new URLSearchParams(params).get('group_by') === 'category'
                            ? 'categorías'
                            : 'productos'
                          : domain === 'consumption'
                            ? 'insumos'
                            : 'documentos'
  const metrics =
    domain === 'production' ||
    domain === 'profitability' ||
    domain === 'inventory' ||
    domain === 'inventory-movements' ||
    domain === 'inventory-lots' ||
    domain === 'payment-operations'
      ? []
      : domain === 'expenses'
        ? ([['expense_amount', 'Salidas de efectivo']] as const)
        : domain === 'cancellations'
          ? []
          : domain === 'payments'
            ? PAYMENT_METRICS
            : domain === 'sales'
              ? SALE_METRICS
              : domain === 'products'
                ? PRODUCT_METRICS
                : domain === 'consumption'
                  ? CONSUMPTION_METRICS
                  : PAYABLE_METRICS
  const { screenBlocked, session } = useSession()
  const hidden = screenBlocked || !session
  const blocked = useRef(hidden)
  blocked.current = hidden
  const controller = useRef<AbortController | null>(null)
  const [showPrint, setShowPrint] = useState(false)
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
      setShowPrint(false)
      setReport(null)
      setError(null)
      setPending(false)
    }
  }, [hidden])
  async function prepare() {
    controller.current?.abort()
    const current = new AbortController()
    controller.current = current
    setShowPrint(false)
    setReport(null)
    setError(null)
    setPending(true)
    try {
      const result = await api<Report>(
        `${domain === 'inventory-lots' ? 'inventory/lots/report' : domain === 'inventory-movements' ? 'inventory/movements/report' : domain === 'inventory' ? 'inventory/report' : domain === 'profitability' ? 'recipe-costs/profitability' : domain === 'production' ? (costHistory ? 'recipe-costs/history/report' : recipeVersion ? `recipe-costs/recipes/${recipeVersion.recipeId}/versions/${recipeVersion.versionId}` : 'recipe-costs/production/report') : domain === 'consumption' ? 'inventory-consumption/report/export' : domain === 'payables' ? 'supplier-payables/export' : `finance/${domain}/report`}?${params}`,
        {
          signal: current.signal,
        },
      )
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
    <section className="panel" aria-label={`Reporte completo de ${subject}`}>
      <h2>Reporte del filtro completo · Excel / PDF</h2>
      <p>
        {domain === 'payment-operations' ? (
          'Hasta 5000 registros por fuente y 366 dias, sin truncar. Solicitudes y cargas son cohortes independientes; los importes solicitados no son ingresos.'
        ) : domain === 'inventory-lots' ? (
          'Hasta 20000 recepciones del filtro completo. Saldos actuales verificados por unidad; recibido historico por recepcion sin sumar como stock.'
        ) : domain === 'inventory-movements' ? (
          'Hasta 93 dias y 20000 eventos, todas las paginas del filtro; sin truncar. Totales separados por unidad, sin valoracion monetaria.'
        ) : domain === 'inventory' ? (
          'Existencias actuales de todas las paginas del filtro: hasta 5000 insumos y 20000 saldos de lotes, sin truncar. Totales por unidad, sin valoracion monetaria.'
        ) : domain === 'profitability' ? (
          'Hasta 93 dias, 5000 ventas, 20000 lineas y 50000 pagos/devoluciones. Todas las paginas del filtro, sin truncar; margen elegible y cobertura financiera separados.'
        ) : domain === 'production' ? (
          costHistory ? (
            'Hasta 5000 registros y 366 dias, todas las paginas del filtro. Sin sumar costos unitarios ni reconstruir costos historicos de preparacion.'
          ) : recipeVersion ? (
            'Una version de receta y todas las opciones seleccionadas: desglose base, porcion y comparacion solicitada. Se consulta nuevamente al preparar; revisa la fecha de generacion.'
          ) : new URLSearchParams(params).get('kind') === 'missing' ? (
            'Cobertura completa: hasta 500 productos y 2000 variantes activas, sin truncar ni asignar costo cero a lo desconocido.'
          ) : (
            'Hasta 200 recetas por tipo, todas las filas del filtro. Costos estimados con recetas actuales; sin totalizar rendimientos diferentes.'
          )
        ) : domain === 'expenses' || domain === 'cancellations' ? (
          'Periodo por fecha del movimiento/evento, hasta 366 dias y 5000 registros completos; sin truncar.'
        ) : domain === 'payables' ? (
          'Todo el filtro actual: hasta 5000 documentos y limites de movimientos existentes; sin truncar resultados.'
        ) : domain === 'consumption' ? (
          'Reporte completo por unidad: hasta 5000 insumos, 20000 entradas y 20000 clasificaciones; no se truncan resultados.'
        ) : (
          <>
            Aplica un periodo desde/hasta. Incluye todas las paginas del filtro; hasta 5000 ventas o
            pagos y 50000 movimientos. Productos admite hasta 20000 lineas y cabeceras.
          </>
        )}
      </p>
      <p>
        {domain === 'payment-operations'
          ? 'Estados actuales de solicitudes creadas en el periodo; los tiempos sin resolucion registrada no se consideran cero.'
          : domain === 'inventory-lots'
            ? 'Fecha por zona original de recepcion; sin verificar no es cero, y saldo positivo no garantiza disponibilidad de preparacion.'
            : domain === 'inventory-movements'
              ? 'Eventos por su propia fecha; merma sin segunda salida y conteos sin diferencia sin movimientos ficticios. Snapshots globales por movimiento, sin saldos de cierre inventados.'
              : domain === 'inventory'
                ? 'Referencia de saldo bajo solo si se indica unidad y umbral; no configura alertas ni reconstruye existencias pasadas.'
                : domain === 'profitability'
                  ? 'Recetas actuales y costos de la fecha elegida; no es costo historico ni utilidad neta. Las ventas excluidas se exportan con su motivo sin asignar devoluciones a productos.'
                  : domain === 'production'
                    ? costHistory
                      ? 'Periodo por fecha de registro; vigencia original de cada referencia en columna separada.'
                      : new URLSearchParams(params).get('kind') === 'missing'
                        ? 'Cobertura del catalogo actual; la fecha de costos no reconstruye productos o recetas anteriores.'
                        : 'Fecha de vigencia de insumos aplicada a recetas actualmente activas; no reconstruye costos historicos de preparacion.'
                    : domain === 'expenses'
                      ? 'Egresos de caja registrados, incluso en sesiones cerradas. No son gasto contable, costo ni perdida.'
                      : domain === 'cancellations'
                        ? 'Cancelaciones completas registradas, sin devoluciones de ventas ni correcciones de lineas.'
                        : domain === 'payables'
                          ? 'Filtro por vencimiento; deuda, pagos, notas y recuperaciones acumulados actuales separados por moneda.'
                          : domain === 'consumption'
                            ? 'Eventos fisicos por su propia fecha, hasta 93 dias. No se suman unidades distintas ni se calculan costos. La merma no resta stock otra vez.'
                            : domain === 'payments'
                              ? 'Las fechas corresponden al pago; las devoluciones son acumuladas al consultar.'
                              : 'Las fechas corresponden a la venta; los pagos, devoluciones y saldos son acumulados actuales. No sumes subtotal e impuestos para recalcular totales con impuesto incluido.'}{' '}
        {domain !== 'payment-operations' &&
          domain !== 'consumption' &&
          domain !== 'inventory' &&
          domain !== 'inventory-movements' &&
          domain !== 'inventory-lots' &&
          domain !== 'production' &&
          domain !== 'cancellations' &&
          'El neto no es ganancia ni confirmaci\u00f3n bancaria.'}
      </p>
      <button type="button" disabled={!ready || pending} onClick={() => void prepare()}>
        {pending ? 'Preparando reporte…' : 'Preparar reporte Excel'}
      </button>
      <ErrorNotice error={error} />
      {report && (
        <>
          <p>
            {report.count}{' '}
            {report.count === 1
              ? domain === 'production' || domain === 'profitability'
                ? 'registro'
                : subject === 'cancelaciones'
                  ? 'cancelación'
                  : subject.slice(0, -1)
              : subject}{' '}
            · {report.period_label ?? `${report.from} a ${report.to}`} · {report.timezone} ·
            Consultado{' '}
            {new Date(report.generated_at).toLocaleString('es-CO', { timeZone: report.timezone })}
          </p>
          {report.summary.length > 0 && (
            <div className="table-scroll">
              <table aria-label="Resumen de todas las páginas">
                <thead>
                  <tr>
                    <th>{domain === 'consumption' ? 'Unidad' : 'Moneda'}</th>
                    {metrics.map(([key, label]) => (
                      <th key={key}>{label}</th>
                    ))}
                  </tr>
                </thead>
                <tbody>
                  {report.summary.map((s) => (
                    <tr key={s.currency ?? s.unit}>
                      <td>{s.currency ?? s.unit}</td>
                      {metrics.map(([key]) => (
                        <td key={key}>
                          {s[key] === null
                            ? 'No disponible'
                            : domain === 'consumption'
                              ? s[key]
                              : formatMoney(s[key]!, s.currency!)}
                        </td>
                      ))}
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
          {(domain === 'inventory' ||
            domain === 'inventory-lots' ||
            domain === 'inventory-movements' ||
            domain === 'profitability' ||
            domain === 'production' ||
            domain === 'expenses' ||
            domain === 'cancellations' ||
            report.filters.discounts_only ||
            domain === 'products' ||
            domain === 'consumption' ||
            domain === 'payables' ||
            report.filters.group_by === 'employee') && <p>{report.notes}</p>}
          {domain === 'products' && <RefundSection report={report} />}
          {report.sections && (
            <ul>
              {report.sections.map((section) => (
                <li key={section.title}>
                  {section.title}: {section.rows.length} registros.
                </li>
              ))}
            </ul>
          )}
          <p>
            Excel conserva los valores como texto decimal exacto. Las referencias se exportan como
            texto, nunca como fórmulas.
          </p>
          <button type="button" onClick={() => setShowPrint(true)}>
            Ver para imprimir / PDF
          </button>
          {showPrint && (
            <ReportPrintPreview onClose={() => setShowPrint(false)}>
              <FinancialReportDocument report={report} subject={subject} metrics={metrics} />
            </ReportPrintPreview>
          )}
          <button type="button" className="button-primary" onClick={download}>
            Descargar Excel
          </button>
        </>
      )}
    </section>
  )
}

function FinancialReportDocument({
  report,
  subject,
  metrics,
}: {
  report: Report
  subject: string
  metrics: ReadonlyArray<readonly [string, string]>
}) {
  return (
    <article className="payment-report-document">
      <h1>
        {report.company_name} - Reporte de {subject}
      </h1>
      <p>
        {report.period_label ??
          `${subject === 'documentos' ? 'Vence desde' : 'Desde'} ${report.from} hasta ${report.to} (inclusive)`}{' '}
        - {report.timezone}
      </p>
      <p>
        Consultado{' '}
        {new Date(report.generated_at).toLocaleString('es-CO', { timeZone: report.timezone })} -{' '}
        {report.count}{' '}
        {report.count === 1
          ? subject === 'cancelaciones'
            ? 'cancelación'
            : subject.slice(0, -1)
          : subject}{' '}
        - Todas las páginas del filtro
      </p>
      {!report.period_label && (
        <p>
          Sucursal solicitada: {report.filters.branch_id ?? 'Todas las autorizadas'} - Canal:{' '}
          {report.filters.channel ?? 'Todos'} - Tipo de método:{' '}
          {report.filters.method_kind ?? 'Todos'} - Revisión manual:{' '}
          {report.filters.review_status ?? 'Todas'}
          {report.filters.cash_session_id != null &&
            ` - Sesion de caja: ${report.filters.cash_session_id}`}
        </p>
      )}
      {subject === 'documentos' && (
        <p>
          Estado: {report.filters.state} - Proveedor/documento contiene:{' '}
          {report.filters.search || 'Sin filtro'}
        </p>
      )}
      {!report.period_label && (
        <p>Referencia contiene: {report.filters.reference || 'Sin filtro'}</p>
      )}
      {(report.filters.method_name ||
        report.filters.instrument_name ||
        report.filters.employee_name) && (
        <p>
          Metodo historico: {report.filters.method_name || 'Todos'} · Instrumento historico:{' '}
          {report.filters.instrument_name || 'Todos'} · Usuario (nombre actual):{' '}
          {report.filters.employee_name || 'Todos'}
        </p>
      )}
      {report.filters.device_id != null && (
        <p>Dispositivo vinculado: #{report.filters.device_id} (solo Capture y comprobantes).</p>
      )}
      <p>
        {report.notes ??
          'Fechas del pago y devoluciones acumuladas actuales. Neto no es ganancia ni confirmaci\u00f3n bancaria. Importes decimales exactos.'}
      </p>
      {report.summary.length > 0 && (
        <>
          {' '}
          <h2>{subject === 'insumos' ? 'Resumen por unidad' : 'Resumen por moneda'}</h2>
          <table aria-label="Resumen imprimible">
            <thead>
              <tr>
                <th>{subject === 'insumos' ? 'Unidad' : 'Moneda'}</th>
                <th>Concepto</th>
                <th>Importe</th>
              </tr>
            </thead>
            <tbody>
              {report.summary.flatMap((s) =>
                metrics.map(([key, label]) => (
                  <tr key={(s.currency ?? s.unit) + key}>
                    <td>{s.currency ?? s.unit}</td>
                    <td>{label}</td>
                    <td>{s[key] ?? 'No disponible'}</td>
                  </tr>
                )),
              )}
            </tbody>
          </table>
        </>
      )}
      <h2>Detalle de {subject}</h2>
      <table className="report-details" aria-label={`Detalle imprimible de ${subject}`}>
        <thead>
          <tr>
            {report.columns.map((c) => (
              <th key={c}>{c}</th>
            ))}
          </tr>
        </thead>
        <tbody>
          {(
            report.payment_rows ??
            report.sale_rows ??
            report.product_rows ??
            report.consumption_rows ??
            report.activity_rows ??
            report.payable_rows ??
            []
          ).map((row, rowIndex) => (
            <tr key={rowIndex}>
              {row.map((cell, index) => (
                <td key={index}>{cell}</td>
              ))}
            </tr>
          ))}
        </tbody>
      </table>
      <RefundSection report={report} />
      {report.sections?.map((section) => (
        <section key={section.title}>
          <h2>{section.title}</h2>
          <table>
            <thead>
              <tr>
                {section.columns.map((column) => (
                  <th key={column}>{column}</th>
                ))}
              </tr>
            </thead>
            <tbody>
              {section.rows.map((row, index) => (
                <tr key={index}>
                  {row.map((cell, column) => (
                    <td key={column}>{cell}</td>
                  ))}
                </tr>
              ))}
            </tbody>
          </table>
          {!section.rows.length && <p>Sin registros.</p>}
        </section>
      ))}
      {report.count === 0 && <p>Sin {subject} para el filtro seleccionado.</p>}
    </article>
  )
}

function RefundSection({ report }: { report: Report }) {
  if (!report.refund_rows?.length) return null
  return (
    <section>
      <h2>Devoluciones monetarias por venta (sin asignar a productos)</h2>
      <p>
        No restar estos importes de las cantidades originales ni interpretarlos como unidades
        devueltas.
      </p>
      <table className="report-details" aria-label="Devoluciones de ventas sin asignar">
        <thead>
          <tr>
            {report.refund_columns?.map((c) => (
              <th key={c}>{c}</th>
            ))}
          </tr>
        </thead>
        <tbody>
          {report.refund_rows.map((row, index) => (
            <tr key={index}>
              {row.map((cell, i) => (
                <td key={i}>{cell}</td>
              ))}
            </tr>
          ))}
        </tbody>
      </table>
    </section>
  )
}
