import { useQuery } from '@tanstack/react-query'
import { Link } from 'react-router-dom'
import { ErrorNotice, Loading } from '../../components/ui'
import { cloudApi } from './cloud-api'

const labels: Record<string, string> = {
  companies: 'Empresas registradas',
  active_companies: 'Empresas activas',
  suspended_companies: 'Suspendidas comercialmente',
  new_companies: 'Nuevas en el periodo',
  trial_companies: 'Empresas en prueba',
  active_subscriptions: 'Coberturas recurrentes vigentes',
  expired_subscriptions: 'Suscripciones vencidas',
  scheduled_subscriptions: 'Suscripciones futuras',
  expiring_30_days: 'Vencen en los proximos 30 dias',
  renewals: 'Renovaciones registradas en el periodo',
  cancellations: 'Cancelaciones registradas en el periodo',
  branches: 'Sucursales registradas',
  employees: 'Empleados registrados sin propietarios',
  terminals: 'Terminales registradas',
}
type Portfolio = {
  timezone: string
  counts: Record<string, number>
  plans: { plan_id: number; companies: number }[]
  modules: { code: string; companies: number }[]
  new_companies_by_day: { day: string; companies: number }[]
}
export function CloudDashboardPortfolio({ from, to }: { from: string; to: string }) {
  const result = useQuery({
    queryKey: ['cloud', 'portfolio-dashboard', from, to],
    queryFn: ({ signal }) =>
      cloudApi<Portfolio>(`dashboard/portfolio?from=${from}&to=${to}`, { signal }),
  })
  if (result.isPending) return <Loading />
  if (result.error) return <ErrorNotice error={result.error} />
  const data = result.data
  const max = Math.max(1, ...data.new_companies_by_day.map((row) => row.companies))
  return (
    <section className="panel" aria-label="Indicadores empresariales Cloud">
      <h3>Empresas y cobertura comercial</h3>
      <p>
        Estados y registros actuales; altas, renovaciones y cancelaciones por fecha real de registro
        en {data.timezone}. Cobertura contratada independiente de suspension comercial y continuidad
        de renovacion. Los registros incluyen activos e inactivos; no representan consumo de cupos.
      </p>
      <div className="cloud-account-grid">
        {Object.entries(data.counts).map(([key, value]) => (
          <article className="panel" key={key}>
            <small>{labels[key] ?? key}</small>
            <h3>{value}</h3>
          </article>
        ))}
      </div>
      <div className="cloud-account-grid">
        <article className="panel">
          <h3>Clientes por plan vigente</h3>
          <table aria-label="Distribucion por plan" style={{ minWidth: 0, width: '100%' }}>
            <thead>
              <tr>
                <th>Plan</th>
                <th>Empresas</th>
              </tr>
            </thead>
            <tbody>
              {data.plans.map((row) => (
                <tr key={row.plan_id}>
                  <td>Plan #{row.plan_id}</td>
                  <td>{row.companies}</td>
                </tr>
              ))}
            </tbody>
          </table>
          {!data.plans.length && <p>Sin cobertura vigente.</p>}
        </article>
        <article className="panel">
          <h3>Modulos contratados vigentes</h3>
          <table aria-label="Distribucion por modulo" style={{ minWidth: 0, width: '100%' }}>
            <thead>
              <tr>
                <th>Modulo</th>
                <th>Empresas</th>
              </tr>
            </thead>
            <tbody>
              {data.modules.map((row) => (
                <tr key={row.code}>
                  <td>{row.code}</td>
                  <td>{row.companies}</td>
                </tr>
              ))}
            </tbody>
          </table>
          <small>
            Condiciones del periodo, incluidas pruebas. Una empresa puede tener varios modulos; no
            son permisos efectivos ni excepciones.
          </small>
        </article>
      </div>
      <article className="panel" aria-label="Evolucion de altas empresariales">
        <h3>Nuevas empresas por dia</h3>
        {!data.new_companies_by_day.length && <p>Sin altas en el periodo.</p>}
        {data.new_companies_by_day.map((row) => (
          <div
            key={row.day}
            style={{
              display: 'grid',
              gridTemplateColumns: '110px 1fr 45px',
              gap: 12,
              alignItems: 'center',
              marginBlock: 6,
            }}
          >
            <span>{row.day}</span>
            <div
              style={{
                height: 14,
                width: `${(100 * row.companies) / max}%`,
                background: 'var(--primary, #1673c9)',
                borderRadius: 5,
              }}
            />
            <strong>{row.companies}</strong>
          </div>
        ))}
      </article>
      <nav className="operation-toolbar" aria-label="Accesos comerciales">
        <Link to="/cloud/empresas">Ver empresas</Link>
        <Link to="/cloud/planes">Ver planes</Link>
      </nav>
    </section>
  )
}
