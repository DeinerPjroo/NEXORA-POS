import { useEffect, useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { ErrorNotice, Field, Loading, Modal } from '../../components/ui'
import { Pagination } from '../catalog/catalog-ui'
import type { CatalogPage } from '../catalog/types'
import { ApiError } from '../../lib/api'
import { cloudApi } from './cloud-api'

export type ContinuationSnapshot = {
  revision: number
  continuation: 'enabled' | 'cancelled'
  timezone: string
}
type Transition = {
  id: number
  revision: number
  from_state: string
  to_state: string
  timezone: string
  reason: string
  actor_id: number
  created_at: string
}
const labels: Record<string, string> = { enabled: 'Habilitada', cancelled: 'Cancelada' }

export function SubscriptionStateModal({
  companyId,
  snapshot,
  onClose,
  onSaved,
}: {
  companyId: number
  snapshot: ContinuationSnapshot
  onClose: () => void
  onSaved: () => void
}) {
  const [fixed] = useState(snapshot)
  const target = fixed.continuation === 'enabled' ? 'cancelled' : 'enabled'
  const [payload, setPayload] = useState<Record<string, unknown> | null>(null)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState<unknown>(null)
  const conflict = error instanceof ApiError && error.status === 409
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
      await cloudApi(`companies/${companyId}/subscription/state`, { method: 'POST', body: data })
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
      title={target === 'cancelled' ? 'Cancelar suscripcion' : 'Reactivar suscripcion'}
      onClose={onClose}
      locked={busy || (!!payload && !conflict)}
    >
      <p>
        {target === 'cancelled'
          ? 'Conserva todos los periodos registrados e impide agregar nuevos hasta reactivar. No suspende el restaurante ni devuelve pagos.'
          : 'Permite registrar nuevos periodos. No agrega vigencia ni registra pagos; tampoco reactiva el acceso comercial de la empresa.'}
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
              expected_state: fixed.continuation,
              state: target,
              expected_timezone: fixed.timezone,
              reason: new FormData(event.currentTarget).get('reason'),
              confirmed: true,
            },
          )
        }}
      >
        <fieldset disabled={busy || !!payload}>
          <Field label="Motivo del cambio de continuidad">
            <textarea name="reason" required maxLength={500} />
          </Field>
          <label>
            <input type="checkbox" required /> Confirmo el cambio sin modificar los periodos ni los
            pagos.
          </label>
        </fieldset>
        {conflict ? (
          <button className="cloud-action" type="button" onClick={onSaved}>
            Cerrar y actualizar continuidad
          </button>
        ) : (
          <button className="cloud-action" disabled={busy}>
            {busy
              ? 'Registrando...'
              : payload
                ? 'Reintentar cambio de continuidad'
                : 'Confirmar cambio de continuidad'}
          </button>
        )}
        {!!payload && !busy && !conflict && (
          <p>Resultado sin confirmar. Reintenta la misma operacion.</p>
        )}
      </form>
    </Modal>
  )
}

export function SubscriptionTransitionHistory({
  companyId,
  userId,
}: {
  companyId: number
  userId: number
}) {
  const [open, setOpen] = useState(false)
  const [page, setPage] = useState(1)
  const query = useQuery({
    queryKey: ['cloud', 'subscription-transitions', userId, companyId, page],
    enabled: open,
    queryFn: ({ signal }) =>
      cloudApi<CatalogPage<Transition>>(
        `companies/${companyId}/subscription/transitions?page=${page}`,
        { signal },
      ),
  })
  return (
    <section>
      <button className="cloud-action" aria-expanded={open} onClick={() => setOpen(!open)}>
        Historial de cancelaciones y reactivaciones
      </button>
      {open && (
        <>
          <button
            className="cloud-action"
            disabled={query.isFetching}
            onClick={() => void query.refetch()}
          >
            Actualizar cambios de continuidad
          </button>
          <ErrorNotice error={query.error} />
          {query.isPending ? (
            <Loading />
          ) : (
            query.data &&
            !query.isError && (
              <>
                <div className="table-scroll">
                  <table aria-label="Cambios de continuidad">
                    <thead>
                      <tr>
                        <th>Fecha y revision</th>
                        <th>Cambio</th>
                        <th>Responsable</th>
                        <th>Motivo</th>
                      </tr>
                    </thead>
                    <tbody>
                      {query.data.data.map((row) => (
                        <tr key={row.id}>
                          <td>
                            {new Date(row.created_at).toLocaleString('es-CO', {
                              timeZone: row.timezone,
                            })}
                            <br />
                            Revision {row.revision}
                            <br />
                            {row.timezone}
                          </td>
                          <td>
                            {labels[row.from_state]} a {labels[row.to_state]}
                          </td>
                          <td>Operador #{row.actor_id}</td>
                          <td>{row.reason}</td>
                        </tr>
                      ))}
                      {query.data.data.length === 0 && (
                        <tr>
                          <td colSpan={4}>Sin cambios de continuidad registrados.</td>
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
