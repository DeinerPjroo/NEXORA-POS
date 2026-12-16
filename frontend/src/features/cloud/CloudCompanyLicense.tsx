import {
  LicenseExceptionModal,
  LicenseExceptionHistory,
  exceptionValue,
  type LicenseException,
  type ExceptionContext,
} from './CloudLicenseExceptions'
import { useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { ErrorNotice, Loading } from '../../components/ui'
import { cloudApi } from './cloud-api'

type LicenseTerms = {
  payment_capabilities?: {
    code: string
    label: string
    available_in_application: boolean
    legacy_compatibility?: boolean
  }[]
  plan_id: number
  plan_version_id: number
  plan_name: string | null
  modules: {
    code: string
    label: string
    available_in_application: boolean
    included_by?: string
  }[]
  limits: Record<string, { configured: boolean; unlimited: boolean; limit: number | null }>
}
type License = {
  operational_usage: Record<string, number>
  effective_access: {
    modules: Record<string, { label: string; can_start: boolean }>
    existing_operations_preserved: boolean
  }
  payment_capability_catalog?: Record<string, string>
  payment_usage?: Record<string, number>
  base_terms: LicenseTerms | null
  company_timezone: string
  module_catalog: Record<string, string>
  exceptions: LicenseException[]
  evaluated_at: string
  company_status: string
  commercial_access_state: string
  mode: string
  coverage_state: string
  contract_id: string | null
  revision: number | null
  continuation: string | null
  source: {
    kind: string
    period_id: number
    grace_id: number | null
    starts_at: string
    ends_at: string
    timezone: string
  } | null
  terms: {
    plan_id: number
    plan_version_id: number
    plan_name: string | null
    modules: {
      code: string
      label: string
      available_in_application: boolean
      included_by?: string
    }[]
    limits: Record<string, { configured: boolean; unlimited: boolean; limit: number | null }>
  } | null
}
const states: Record<string, string> = {
  legacy_without_contract: 'Sin contrato registrado',
  active: 'Periodo vigente',
  trial: 'Periodo de prueba vigente',
  grace: 'Gracia vigente',
  expired: 'Sin cobertura vigente',
  scheduled: 'Periodo pendiente de inicio',
  unsupported_contract: 'Condiciones no compatibles para esta consulta',
}
const limitNames: Record<string, string> = {
  payment_capture_device: 'Telefonos Capture vigentes',
  payment_storage_mb: 'Almacenamiento privado (MiB)',
  payment_receiver: 'Cuentas receptoras activas',
  payment_terminal: 'Datafonos activos',
  branch: 'Sucursales',
  employee: 'Empleados',
  terminal: 'Terminales',
}
export function CloudCompanyLicense({
  companyId,
  userId,
  canManage = false,
}: {
  companyId: number
  userId: number
  canManage?: boolean
}) {
  const client = useQueryClient()
  const [editor, setEditor] = useState<{
    context: ExceptionContext
    withdraw?: LicenseException
  } | null>(null)
  const [open, setOpen] = useState(false)
  const query = useQuery({
    queryKey: ['cloud', 'company-license', userId, companyId],
    enabled: open && !editor,
    staleTime: 0,
    refetchOnWindowFocus: false,
    queryFn: ({ signal }) =>
      cloudApi<{ data: License }>(`companies/${companyId}/license`, { signal }),
  })
  const license = query.data?.data
  const date = (value: string) =>
    new Date(value).toLocaleString('es-CO', { timeZone: license?.source?.timezone ?? 'UTC' })
  const openEditor = (withdraw?: LicenseException) => {
    if (!license?.source || !license.terms || license.revision === null) return
    setEditor({
      context: {
        revision: license.revision,
        source: license.source,
        company_timezone: license.company_timezone,
        module_catalog: license.module_catalog,
        payment_capability_catalog: license.payment_capability_catalog,
        exceptions: license.exceptions,
      },
      withdraw,
    })
  }
  return (
    <section className="panel">
      <button className="cloud-action" aria-expanded={open} onClick={() => setOpen(!open)}>
        Licencia comercial
      </button>
      {open && (
        <>
          <button
            className="cloud-action"
            disabled={query.isFetching}
            onClick={() => void query.refetch()}
          >
            Actualizar licencia
          </button>
          <ErrorNotice error={query.error} />
          {license?.payment_usage && (
            <p>
              Uso real de Payments: {license.payment_usage.payment_receiver} cuentas activas,{' '}
              {license.payment_usage.payment_terminal} datafonos activos.{' '}
              {license.payment_usage.payment_capture_device ?? 0} telefonos Capture vigentes.
              Comprobantes: {license.payment_usage.payment_storage_bytes ?? 0} bytes (
              {license.payment_usage.payment_storage_mb ?? 0} MiB de cupo ocupado).
            </p>
          )}
          {query.isFetching ? (
            <Loading />
          ) : (
            license &&
            !query.isError && (
              <article aria-label="Licencia comercial registrada">
                <h3>{states[license.coverage_state] ?? license.coverage_state}</h3>
                <p>
                  Acceso comercial de la empresa:{' '}
                  {license.commercial_access_state === 'enabled'
                    ? 'Habilitado'
                    : license.commercial_access_state}
                </p>
                <p>
                  Consulta: {date(license.evaluated_at)} {license.source?.timezone ?? 'UTC'}.
                </p>
                {license.operational_usage && license.effective_access && (
                  <section aria-label="Derechos y consumo comercial">
                    <h4>Derechos y consumo actual</h4>
                    <p>
                      Estas condiciones comerciales se consultan aparte de los permisos del empleado
                      y sus sucursales autorizadas. Las obligaciones anteriores conservan sus
                      controles de continuidad.
                    </p>
                    <div className="table-scroll">
                      <table aria-label="Uso operativo actual">
                        <thead>
                          <tr>
                            <th>Recurso</th>
                            <th>Activos registrados</th>
                          </tr>
                        </thead>
                        <tbody>
                          {Object.entries(license.operational_usage).map(([kind, count]) => (
                            <tr key={kind}>
                              <td>{limitNames[kind] ?? kind}</td>
                              <td>{count}</td>
                            </tr>
                          ))}
                        </tbody>
                      </table>
                    </div>
                    <small>
                      Empleados: cuentas activas de roles no propietarios. Terminales: equipos
                      registrados activos, no sesiones conectadas.
                    </small>
                    <div className="table-scroll">
                      <table aria-label="Derechos efectivos de licencia">
                        <thead>
                          <tr>
                            <th>Modulo</th>
                            <th>Nuevas operaciones segun licencia</th>
                          </tr>
                        </thead>
                        <tbody>
                          {Object.entries(license.effective_access.modules).map(
                            ([code, module]) => (
                              <tr key={code}>
                                <td>{module.label}</td>
                                <td>
                                  {license.mode === 'legacy'
                                    ? 'Compatibilidad sin contrato'
                                    : module.can_start
                                      ? 'Incluido y vigente'
                                      : 'Sin autorizacion vigente'}
                                </td>
                              </tr>
                            ),
                          )}
                        </tbody>
                      </table>
                    </div>
                  </section>
                )}
                {license.mode === 'legacy' ? (
                  <p>
                    Sin contrato comercial: se conservan los accesos existentes. No se infieren
                    modulos ni limites.
                  </p>
                ) : (
                  <>
                    <p>
                      Contrato: {license.contract_id} / revision {license.revision}.
                    </p>
                    <p>
                      Continuidad:{' '}
                      {license.continuation === 'cancelled'
                        ? 'Cancelada; conserva periodos registrados'
                        : 'Habilitada'}
                      .
                    </p>
                    {license.source && (
                      <p>
                        Origen:{' '}
                        {license.source.kind === 'grace'
                          ? 'Gracia registrada'
                          : 'Periodo registrado'}{' '}
                        #
                        {license.source.kind === 'grace'
                          ? license.source.grace_id
                          : license.source.period_id}
                        . Desde {date(license.source.starts_at)} hasta{' '}
                        {date(license.source.ends_at)} (exclusivo).
                      </p>
                    )}
                    {license.terms ? (
                      <>
                        <h4>
                          {license.terms.plan_name} / version contratada #
                          {license.terms.plan_version_id}
                        </h4>
                        <ul aria-label="Modulos de licencia">
                          {license.terms.modules.map((module) => (
                            <li key={module.code}>
                              {module.label}
                              {module.included_by === 'pos' &&
                                ' (incluida por Terminal POS; contrato original conservado)'}
                              {!module.available_in_application &&
                                ' (sin disponibilidad en esta version del software)'}
                            </li>
                          ))}
                        </ul>
                        <div className="table-scroll">
                          <table aria-label="Limites de licencia">
                            <thead>
                              <tr>
                                <th>Recurso</th>
                                <th>Condicion efectiva</th>
                                <th>Uso actual</th>
                              </tr>
                            </thead>
                            <tbody>
                              {Object.entries(license.terms.limits).map(([kind, limit]) => (
                                <tr key={kind}>
                                  <td>{limitNames[kind] ?? kind}</td>
                                  <td>
                                    {!limit.configured
                                      ? 'Sin definir'
                                      : limit.unlimited
                                        ? 'Sin limite (explicito)'
                                        : limit.limit}
                                  </td>
                                  <td>
                                    {license.operational_usage[kind] ??
                                      license.payment_usage?.[kind] ??
                                      'No disponible'}
                                  </td>
                                </tr>
                              ))}
                            </tbody>
                          </table>
                        </div>
                      </>
                    ) : (
                      <p>No hay condiciones vigentes para mostrar como licencia actual.</p>
                    )}
                  </>
                )}
                {license.terms && (
                  <section aria-label="Excepciones vigentes">
                    <h4>Condiciones especiales de esta vigencia</h4>
                    <p>
                      El plan original se conserva. Las excepciones modifican las condiciones
                      efectivas durante esta vigencia; no cambian precios ni permisos del empleado.
                    </p>
                    {license.exceptions.length === 0 && <p>Sin excepciones vigentes.</p>}
                    {license.exceptions.map((row) => (
                      <div key={row.id}>
                        <p>
                          {row.resource_label}: {exceptionValue(row.value)}. {row.reason}
                        </p>
                        {canManage && (
                          <button className="cloud-action" onClick={() => openEditor(row)}>
                            Retirar {row.resource_label}
                          </button>
                        )}
                      </div>
                    ))}
                  </section>
                )}
                {canManage && (
                  <button
                    className="cloud-action"
                    disabled={!license.terms || !license.source || query.isFetching}
                    onClick={() => openEditor()}
                  >
                    Nueva condicion especial
                  </button>
                )}
                {license.mode === 'subscription' && !editor && (
                  <LicenseExceptionHistory companyId={companyId} userId={userId} />
                )}
                {editor && (
                  <LicenseExceptionModal
                    companyId={companyId}
                    context={editor.context}
                    withdraw={editor.withdraw}
                    onClose={() => setEditor(null)}
                    onSaved={() => {
                      void client.invalidateQueries({
                        queryKey: ['cloud', 'license-exceptions', userId, companyId],
                        refetchType: 'none',
                      })
                      void client.invalidateQueries({
                        queryKey: ['cloud', 'company-subscription', userId, companyId],
                      })
                      setEditor(null)
                      void query.refetch()
                    }}
                  />
                )}
                <p>
                  Consultar no modifica el acceso ni acredita pagos. Las nuevas operaciones validan
                  la licencia en el servidor; las obligaciones previas conservan su continuidad.
                </p>
              </article>
            )
          )}
        </>
      )}
    </section>
  )
}
