import { useEffect, useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { ErrorNotice, Field, Loading, Modal } from '../../components/ui'
import { Pagination } from '../catalog/catalog-ui'
import type { CatalogPage } from '../catalog/types'
import { ApiError } from '../../lib/api'
import { cloudApi } from './cloud-api'

export type LicenseException = {
  id: number
  revision: number
  source_event_id: number
  previous_id: number | null
  action: string
  resource: string
  resource_label: string
  value: { enabled?: boolean; unlimited?: boolean; limit?: number | null } | null
  timezone: string
  starts_at: string
  ends_at: string
  reason: string
  actor_id: number
  created_at: string
}
export type ExceptionContext = {
  revision: number
  company_timezone: string
  payment_capability_catalog?: Record<string, string>
  module_catalog: Record<string, string>
  source: { period_id: number; ends_at: string; timezone: string }
  exceptions: LicenseException[]
}
export const exceptionValue = (value: LicenseException['value']) =>
  value === null
    ? 'Retirada'
    : typeof value.enabled === 'boolean'
      ? value.enabled
        ? 'Incluido'
        : 'Excluido'
      : value.unlimited
        ? 'Sin limite (explicito)'
        : String(value.limit)
export function LicenseExceptionModal({
  companyId,
  context,
  withdraw,
  onClose,
  onSaved,
}: {
  companyId: number
  context: ExceptionContext
  withdraw?: LicenseException
  onClose: () => void
  onSaved: () => void
}) {
  const [fixed] = useState(context)
  const [resource, setResource] = useState(withdraw?.resource ?? 'limit:branch')
  const [limit, setLimit] = useState('')
  const [unlimited, setUnlimited] = useState(false)
  const [enabled, setEnabled] = useState('')
  const [payload, setPayload] = useState<Record<string, unknown> | null>(null)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState<unknown>(null)
  const conflict = error instanceof ApiError && error.status === 409
  const module = resource.startsWith('module:') || resource.startsWith('capability:')
  useEffect(() => {
    if (!payload) return
    const warn = (event: BeforeUnloadEvent) => {
      event.preventDefault()
      event.returnValue = ''
    }
    window.addEventListener('beforeunload', warn)
    return () => window.removeEventListener('beforeunload', warn)
  }, [payload])
  async function save(data: Record<string, unknown>) {
    setPayload(data)
    setBusy(true)
    setError(null)
    try {
      await cloudApi(`companies/${companyId}/license/exceptions`, { method: 'POST', body: data })
      setPayload(null)
      onSaved()
    } catch (e) {
      setError(e)
      if (e instanceof ApiError && [401, 403, 419, 422].includes(e.status)) setPayload(null)
    } finally {
      setBusy(false)
    }
  }
  return (
    <Modal
      title={withdraw ? 'Retirar excepcion' : 'Condicion comercial especial'}
      onClose={onClose}
      locked={busy || (!!payload && !conflict)}
    >
      <p>
        Solo para la vigencia actual, desde la confirmacion hasta{' '}
        {new Date(fixed.source.ends_at).toLocaleString('es-CO', {
          timeZone: fixed.source.timezone,
        })}{' '}
        (exclusivo), en {fixed.source.timezone}. No cambia el plan, precios, permisos ni la
        operacion actual. No se hereda al renovar.
      </p>
      <ErrorNotice error={error} />
      <form
        onSubmit={(event) => {
          event.preventDefault()
          if (busy || conflict) return
          void save(
            payload ?? {
              operation_id: crypto.randomUUID(),
              revision: fixed.revision,
              source_event_id: fixed.source.period_id,
              action: withdraw ? 'withdraw' : 'set',
              resource,
              expected_exception_id:
                fixed.exceptions.find((row) => row.resource === resource)?.id ?? null,
              enabled: !withdraw && module ? enabled === 'yes' : null,
              unlimited: !withdraw && !module ? unlimited : null,
              limit: !withdraw && !module && !unlimited ? Number(limit) : null,
              expected_timezone: fixed.company_timezone,
              reason: new FormData(event.currentTarget).get('reason'),
              confirmed: true,
            },
          )
        }}
      >
        <fieldset disabled={busy || !!payload}>
          {withdraw ? (
            <p>
              {withdraw.resource_label}: {exceptionValue(withdraw.value)}. Se retira esta excepcion
              y se conserva la condicion original del plan.
            </p>
          ) : (
            <>
              <Field label="Recurso de la excepcion">
                <select
                  value={resource}
                  onChange={(event) => {
                    setResource(event.target.value)
                    setLimit('')
                    setUnlimited(false)
                    setEnabled('')
                  }}
                >
                  <option value="limit:branch">Sucursales</option>
                  <option value="limit:employee">Empleados</option>
                  <option value="limit:terminal">Terminales</option>
                  <option value="limit:payment_receiver">Cuentas receptoras activas</option>
                  <option value="limit:payment_capture_device">Telefonos Capture vigentes</option>
                  <option value="limit:payment_storage_mb">Almacenamiento privado (MiB)</option>
                  <option value="limit:payment_terminal">Datafonos activos</option>
                  {Object.entries(fixed.payment_capability_catalog ?? {}).map(([code, label]) => (
                    <option key={code} value={`capability:${code}`}>
                      Payments: {label}
                    </option>
                  ))}
                  {Object.entries(fixed.module_catalog).map(([code, label]) => (
                    <option key={code} value={`module:${code}`}>
                      Modulo: {label}
                    </option>
                  ))}
                </select>
              </Field>
              {module ? (
                <Field label="Estado del modulo">
                  <select
                    required
                    value={enabled}
                    onChange={(event) => setEnabled(event.target.value)}
                  >
                    <option value="" disabled>
                      Selecciona un estado
                    </option>
                    <option value="yes">Incluido</option>
                    <option value="no">Excluido</option>
                  </select>
                </Field>
              ) : (
                <>
                  <label>
                    <input
                      type="checkbox"
                      checked={unlimited}
                      onChange={(event) => {
                        setUnlimited(event.target.checked)
                        setLimit('')
                      }}
                    />{' '}
                    Sin limite explicito para este recurso
                  </label>
                  {!unlimited && (
                    <Field label="Limite especial">
                      <input
                        type="number"
                        min={1}
                        max={1000000}
                        step={1}
                        required
                        value={limit}
                        onChange={(event) => setLimit(event.target.value)}
                      />
                    </Field>
                  )}
                </>
              )}
            </>
          )}
          <Field label="Motivo de la excepcion">
            <textarea name="reason" required maxLength={500} />
          </Field>
          <label>
            <input type="checkbox" required /> Confirmo el recurso, la condicion y su vigencia.
          </label>
        </fieldset>
        {conflict ? (
          <button className="cloud-action" type="button" onClick={onSaved}>
            Cerrar y actualizar licencia
          </button>
        ) : (
          <button className="cloud-action" disabled={busy}>
            {busy
              ? 'Registrando...'
              : payload
                ? 'Reintentar excepcion'
                : withdraw
                  ? 'Confirmar retirada'
                  : 'Confirmar excepcion'}
          </button>
        )}
        {!!payload && !busy && !conflict && (
          <p>Resultado sin confirmar. Reintenta la misma operacion.</p>
        )}
      </form>
    </Modal>
  )
}
export function LicenseExceptionHistory({
  companyId,
  userId,
}: {
  companyId: number
  userId: number
}) {
  const [open, setOpen] = useState(false)
  const [page, setPage] = useState(1)
  const query = useQuery({
    queryKey: ['cloud', 'license-exceptions', userId, companyId, page],
    enabled: open,
    queryFn: ({ signal }) =>
      cloudApi<CatalogPage<LicenseException>>(
        `companies/${companyId}/license/exceptions?page=${page}`,
        { signal },
      ),
  })
  return (
    <section>
      <button className="cloud-action" aria-expanded={open} onClick={() => setOpen(!open)}>
        Historial de excepciones
      </button>
      {open && (
        <>
          <button
            className="cloud-action"
            disabled={query.isFetching}
            onClick={() => void query.refetch()}
          >
            Actualizar excepciones
          </button>
          <ErrorNotice error={query.error} />
          {query.isPending ? (
            <Loading />
          ) : (
            query.data &&
            !query.isError && (
              <>
                <div className="table-scroll">
                  <table aria-label="Historial de excepciones">
                    <thead>
                      <tr>
                        <th>Registro</th>
                        <th>Condicion</th>
                        <th>Vigencia</th>
                        <th>Responsable y motivo</th>
                      </tr>
                    </thead>
                    <tbody>
                      {query.data.data.map((row) => (
                        <tr key={row.id}>
                          <td>
                            Revision {row.revision}
                            <br />
                            {row.action === 'withdraw' ? 'Retirada' : 'Condicion especial'}
                            <br />
                            Periodo #{row.source_event_id}
                          </td>
                          <td>
                            {row.resource_label}: {exceptionValue(row.value)}
                          </td>
                          <td>
                            {new Date(row.starts_at).toLocaleString('es-CO', {
                              timeZone: row.timezone,
                            })}{' '}
                            hasta{' '}
                            {new Date(row.ends_at).toLocaleString('es-CO', {
                              timeZone: row.timezone,
                            })}{' '}
                            (exclusivo)
                          </td>
                          <td>
                            Operador #{row.actor_id}
                            <br />
                            {row.reason}
                          </td>
                        </tr>
                      ))}
                      {query.data.data.length === 0 && (
                        <tr>
                          <td colSpan={4}>Sin excepciones registradas.</td>
                        </tr>
                      )}
                    </tbody>
                  </table>
                </div>
                <Pagination meta={query.data.meta} onPage={setPage} pending={query.isFetching} />
              </>
            )
          )}
        </>
      )}
    </section>
  )
}
