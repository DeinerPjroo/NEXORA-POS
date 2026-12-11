import { profileFields } from './CloudCompanyProfile'
import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { ErrorNotice, Loading } from '../../components/ui'
import { Pagination } from '../catalog/catalog-ui'
import type { CatalogPage } from '../catalog/types'
import { cloudApi } from './cloud-api'

const actionLabels: Record<string, string> = {
  'cloud.company.created': 'Alta de empresa',
  'cloud.company.updated': 'Edicion de empresa',
  'cloud.company.access': 'Acceso comercial',
  'cloud.company.profile': 'Perfil comercial',
  'cloud.branch.saved': 'Sucursal',
  'cloud.branch.state': 'Estado de sucursal',
}
const fieldLabels: Record<string, string> = {
  ...profileFields,
  name: 'Nombre',
  business_type: 'Tipo',
  state: 'Acceso',
  code: 'Codigo',
  phone: 'Telefono',
  is_active: 'Estado',
  primary_admin_id: 'Administrador principal',
}
const valueLabel = (value: string | number | boolean | null | undefined) =>
  typeof value === 'boolean' ? (value ? 'Activa' : 'Inactiva') : (value ?? 'Sin registro')
type Event = {
  id: number
  action: string
  created_at: string
  actor_id: number | null
  actor_name_current: string | null
  reason: string | null
  before: Record<string, string | number | boolean | null>
  after: Record<string, string | number | boolean | null>
}
export function CloudCompanyHistory({ companyId, userId }: { companyId: number; userId: number }) {
  const [open, setOpen] = useState(false)
  const [page, setPage] = useState(1)
  const query = useQuery({
    queryKey: ['cloud', 'company-history', userId, companyId, page],
    enabled: open,
    queryFn: ({ signal }) =>
      cloudApi<CatalogPage<Event>>(`companies/${companyId}/history?page=${page}`, { signal }),
  })
  return (
    <section className="panel">
      <button className="cloud-action" onClick={() => setOpen(!open)} aria-expanded={open}>
        Historial de empresa
      </button>
      {open && (
        <>
          <p>
            Altas y cambios registrados desde Cloud. El nombre del operador es el actual; no incluye
            cambios anteriores no registrados por Cloud.
          </p>
          <button
            className="cloud-action"
            onClick={() => void query.refetch()}
            disabled={query.isFetching}
          >
            Actualizar historial
          </button>
          <ErrorNotice error={query.error} />
          {query.isPending ? (
            <Loading />
          ) : (
            query.data &&
            !query.isError && (
              <>
                <div className="table-scroll">
                  <table aria-label="Historial de empresa">
                    <thead>
                      <tr>
                        <th>Fecha</th>
                        <th>Operacion</th>
                        <th>Operador</th>
                        <th>Cambios</th>
                        <th>Motivo</th>
                      </tr>
                    </thead>
                    <tbody>
                      {query.data.data.map((event) => (
                        <tr key={event.id}>
                          <td>{new Date(event.created_at).toLocaleString('es-CO')}</td>
                          <td>{actionLabels[event.action] ?? event.action}</td>
                          <td>
                            {event.actor_name_current ?? 'Operador no disponible'}{' '}
                            {event.actor_id !== null && `(#${event.actor_id})`}
                          </td>
                          <td>
                            {Object.entries(event.after).map(([field, value]) => (
                              <div key={field}>
                                {fieldLabels[field] ?? field}: {valueLabel(event.before[field])} a{' '}
                                {valueLabel(value)}
                              </div>
                            ))}
                          </td>
                          <td>{event.reason ?? 'Sin motivo registrado'}</td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
                {!query.data.meta.total && (
                  <p>No hay cambios registrados desde Cloud para esta empresa.</p>
                )}
                <Pagination meta={query.data.meta} onPage={setPage} pending={query.isFetching} />
              </>
            )
          )}
        </>
      )}
    </section>
  )
}
