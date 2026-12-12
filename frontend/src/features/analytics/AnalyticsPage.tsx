import { SaleReportPanel } from '../sales/SaleReportPanel'
import { Link, useSearchParams } from 'react-router-dom'
import {
  ChartNoAxesCombined,
  Search,
  ArrowUpRight,
  FileChartColumn,
  ListFilter,
  X,
} from 'lucide-react'
import { PageTitle, Loading, ErrorNotice } from '../../components/ui'
import { useCan, useCanStart } from '../auth/SessionProvider'
import { useOperationContext } from '../operations/OperationalBranchPicker'
import { availableAnalyticsReports, type AnalyticsReport } from './report-catalog'
import './analytics.css'
const normalized = (value: string) =>
  value
    .normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '')
    .toLowerCase()
function FinancialReport({ report }: { report: AnalyticsReport }) {
  const context = useOperationContext()
  if (context.isPending) return <Loading />
  if (context.isError) return <ErrorNotice error={context.error} />
  return (
    <SaleReportPanel
      branchId={context.data.branches[0]?.id ?? null}
      branches={context.data.branches}
      domain={report.domain}
      initiallyOpen
      initialDiscountsOnly={report.discountsOnly}
    />
  )
}
export function AnalyticsPage() {
  const can = useCan()
  const canStart = useCanStart()
  const [params, setParams] = useSearchParams()
  const reports = availableAnalyticsReports(can)
  const search = params.get('q') ?? ''
  const category = params.get('category') ?? ''
  const selected = reports.find((r) => r.id === params.get('report') && r.domain)
  const categories = [...new Set(reports.map((r) => r.category))]
  const visible = reports.filter(
    (r) =>
      (!category || r.category === category) &&
      normalized(`${r.title} ${r.category} ${r.description}`).includes(normalized(search)),
  )
  const update = (key: string, value: string) => {
    const next = new URLSearchParams(params)
    if (value) next.set(key, value)
    else next.delete(key)
    setParams(next, { replace: true })
  }
  if (!reports.length)
    return (
      <section role="alert">
        <h1>Acceso restringido</h1>
        <p>No tienes permisos para consultar estos reportes.</p>
      </section>
    )
  if (!canStart('analytics'))
    return (
      <section className="panel" role="status">
        <h1>Nexora Analytics</h1>
        <p>
          La licencia actual no permite iniciar nuevos informes. Los registros operativos y las
          operaciones pendientes siguen disponibles en sus secciones.
        </p>
      </section>
    )
  return (
    <section className="analytics-page">
      <PageTitle
        eyebrow="NEXORA ANALYTICS"
        title="Tu restaurante, en perspectiva"
        description="Reportes y consultas existentes, organizados por area. Cada destino conserva sus filtros, permisos y fuentes de datos."
      />
      <div className="analytics-intro">
        <ChartNoAxesCombined size={28} aria-hidden="true" />
        <p>
          <strong>Encuentra la informacion que necesitas</strong>
          <span>
            Ingresos, movimientos de caja, costos estimados y margenes tienen alcances diferentes.
            No equivalen a utilidad neta.
          </span>
        </p>
      </div>
      <label className="search-input analytics-search">
        <Search size={18} aria-hidden="true" />
        <input
          type="search"
          aria-label="Buscar reportes"
          placeholder="Buscar por nombre, area o contenido..."
          maxLength={150}
          value={search}
          onChange={(e) => update('q', e.target.value)}
        />
      </label>
      <nav className="analytics-categories" aria-label="Categorias de reportes">
        <button type="button" aria-pressed={!category} onClick={() => update('category', '')}>
          Todos
        </button>
        {categories.map((c) => (
          <button
            type="button"
            key={c}
            aria-pressed={category === c}
            onClick={() => update('category', c)}
          >
            {c}
          </button>
        ))}
      </nav>
      {selected && (
        <section className="analytics-selected" aria-label="Reporte seleccionado">
          <header>
            <h2>{selected.title}</h2>
            <button type="button" onClick={() => update('report', '')}>
              <X size={16} />
              Cerrar reporte
            </button>
          </header>
          <FinancialReport key={selected.id} report={selected} />
        </section>
      )}
      <p className="muted small" aria-live="polite">
        {visible.length} accesos disponibles con tus permisos. Las consultas operativas se
        identifican por separado.
      </p>
      <div className="analytics-grid">
        {visible.map((r) => (
          <article
            key={r.id}
            className="analytics-card"
            data-kind={r.exportable ? 'report' : 'query'}
          >
            <div className="analytics-card-top">
              {r.exportable ? <FileChartColumn size={22} /> : <ListFilter size={22} />}
              <span>{r.category}</span>
            </div>
            <h2>{r.title}</h2>
            <p>{r.description}</p>
            <small>
              {r.exportable ? 'Reporte / Excel y PDF en el destino' : 'Consulta operativa'}
            </small>
            {r.domain ? (
              <button
                type="button"
                onClick={() => {
                  update('report', r.id)
                  window.scrollTo({ top: 0, behavior: 'auto' })
                }}
                aria-label={`Abrir ${r.title}`}
              >
                Abrir filtros y exportacion
                <ArrowUpRight size={17} />
              </button>
            ) : (
              <Link to={r.to!} aria-label={`Abrir ${r.title}`}>
                {r.exportable ? 'Abrir reporte' : 'Abrir consulta'}
                <ArrowUpRight size={17} />
              </Link>
            )}
          </article>
        ))}
      </div>
      {!visible.length && (
        <div className="analytics-empty">
          <h2>No encontramos coincidencias</h2>
          <p>Cambia el texto o selecciona otra categoria.</p>
          <button
            type="button"
            onClick={() => {
              const next = new URLSearchParams(params)
              next.delete('q')
              next.delete('category')
              setParams(next, { replace: true })
            }}
          >
            Limpiar filtros
          </button>
        </div>
      )}
    </section>
  )
}
