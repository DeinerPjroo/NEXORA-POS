import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { ErrorNotice, Loading } from '../../components/ui'
import { cloudApi } from './cloud-api'

type Overview = {
  generated_at: string
  registered_at: string
  last_recorded_activity_at: string | null
  configuration: {
    currency: string
    timezone: string
    locale: string
    checkout_confirmed: boolean
    primary_admin_active: boolean
  }
  counts: Record<string, number>
}
const labels: Record<string, string> = {
  branches: 'Sucursales registradas',
  active_branches: 'Sucursales activas',
  accounts: 'Cuentas registradas (incluye propietarios)',
  active_accounts: 'Cuentas activas',
  products: 'Productos registrados',
  active_products: 'Productos activos',
  orders: 'Pedidos registrados',
  unfinished_orders: 'Pedidos sin finalizar',
  open_cash_sessions: 'Sesiones de caja abiertas',
}
export function CloudCompanyOverview({ companyId, userId }: { companyId: number; userId: number }) {
  const [open, setOpen] = useState(false)
  const query = useQuery({
    queryKey: ['cloud', 'company-overview', userId, companyId],
    enabled: open,
    queryFn: ({ signal }) =>
      cloudApi<{ data: Overview }>(`companies/${companyId}/overview`, { signal }),
  })
  const overview = query.data?.data
  return (
    <section className="panel">
      <button className="cloud-action" aria-expanded={open} onClick={() => setOpen(!open)}>
        Resumen y configuracion
      </button>
      {open && (
        <>
          <p>
            Consulta puntual de esta empresa. Los conteos no son ingresos, licencias ni conexiones
            en tiempo real.
          </p>
          <button
            className="cloud-action"
            disabled={query.isFetching}
            onClick={() => void query.refetch()}
          >
            Actualizar resumen
          </button>
          <ErrorNotice error={query.error} />
          {query.isPending ? (
            <Loading />
          ) : (
            overview &&
            !query.isError && (
              <>
                <p>Consultado: {new Date(overview.generated_at).toLocaleString('es-CO')}</p>
                <div className="cloud-account-grid">
                  <article>
                    <h3>Configuracion registrada</h3>
                    <p>Moneda: {overview.configuration.currency}</p>
                    <p>Zona horaria: {overview.configuration.timezone}</p>
                    <p>Idioma: {overview.configuration.locale}</p>
                    <p>
                      Cobro confirmado por restaurante:{' '}
                      {overview.configuration.checkout_confirmed ? 'Si' : 'Pendiente'}
                    </p>
                    <p>
                      Administrador principal activo designado:{' '}
                      {overview.configuration.primary_admin_active ? 'Si' : 'No'}
                    </p>
                    <p>Incorporacion: {new Date(overview.registered_at).toLocaleString('es-CO')}</p>
                  </article>
                  <article>
                    <table aria-label="Resumen empresarial">
                      <tbody>
                        {Object.entries(overview.counts).map(([key, value]) => (
                          <tr key={key}>
                            <th>{labels[key] ?? key}</th>
                            <td>{value}</td>
                          </tr>
                        ))}
                      </tbody>
                    </table>
                  </article>
                </div>
                <p>
                  Ultima actividad registrada en auditoria del restaurante:{' '}
                  {overview.last_recorded_activity_at
                    ? new Date(overview.last_recorded_activity_at).toLocaleString('es-CO')
                    : 'Sin registros'}
                </p>
                <p className="muted">
                  Las condiciones comerciales y modulos contratados se consultaran cuando esten
                  implementadas las suscripciones y licencias. La configuracion tributaria del
                  restaurante no se modifica desde este resumen.
                </p>
              </>
            )
          )}
        </>
      )}
    </section>
  )
}
