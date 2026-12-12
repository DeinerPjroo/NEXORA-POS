import { useEffect, useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { ErrorNotice, Field, Loading, Modal } from '../../components/ui'
import { Pagination } from '../catalog/catalog-ui'
import type { CatalogPage } from '../catalog/types'
import { ApiError } from '../../lib/api'
import { cloudApi } from './cloud-api'

export type Grace = {
  id: number
  revision: number
  source_event_id: number
  granted_days: number
  timezone: string
  starts_at: string
  ends_at: string
  reason: string
  actor_id: number
  created_at: string
  status: string
}
export type GraceSnapshot = { revision: number; sourceEventId: number; timezone: string }
const labels: Record<string, string> = {
  active: 'Vigente',
  expired: 'Vencida',
  scheduled: 'Programada',
  superseded: 'Sustituida por un periodo posterior',
}
const date = (value: string, zone: string) =>
  new Date(value).toLocaleString('es-CO', { timeZone: zone })
export function GraceSummary({ grace }: { grace: Grace }) {
  return (
    <article aria-label="Gracia comercial">
      <h3>Gracia comercial: {labels[grace.status] ?? grace.status}</h3>
      <p>
        {grace.granted_days} dias, desde {date(grace.starts_at, grace.timezone)} hasta{' '}
        {date(grace.ends_at, grace.timezone)} (exclusivo).
      </p>
      <p>{grace.reason}</p>
      <p>No es un periodo contratado ni un pago. El acceso operativo actual se conserva.</p>
    </article>
  )
}
export function GraceModal({
  companyId,
  snapshot,
  onClose,
  onSaved,
}: {
  companyId: number
  snapshot: GraceSnapshot
  onClose: () => void
  onSaved: () => void
}) {
  const [fixed] = useState(snapshot)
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
      await cloudApi(`companies/${companyId}/subscription/graces`, { method: 'POST', body: data })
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
    <Modal title="Conceder gracia" onClose={onClose} locked={busy || (!!payload && !conflict)}>
      <p>
        Comienza al confirmar en el servidor, en {fixed.timezone}. No cambia el vencimiento
        contratado ni registra pagos. Conserva el acceso operativo actual.
      </p>
      <ErrorNotice error={error} />
      <form
        onSubmit={(event) => {
          event.preventDefault()
          if (busy || conflict) return
          const form = new FormData(event.currentTarget)
          void save(
            payload ?? {
              operation_id: crypto.randomUUID(),
              revision: fixed.revision,
              source_event_id: fixed.sourceEventId,
              days: Number(form.get('days')),
              expected_timezone: fixed.timezone,
              reason: form.get('reason'),
              confirmed: true,
            },
          )
        }}
      >
        <fieldset disabled={busy || !!payload}>
          <Field label="Dias de gracia">
            <input name="days" type="number" min={1} max={366} step={1} required />
          </Field>
          <Field label="Motivo de gracia">
            <textarea name="reason" maxLength={500} required />
          </Field>
          <label>
            <input type="checkbox" required /> Confirmo los dias y el motivo de la gracia.
          </label>
        </fieldset>
        {conflict ? (
          <button className="cloud-action" type="button" onClick={onSaved}>
            Cerrar y actualizar gracia
          </button>
        ) : (
          <button className="cloud-action" disabled={busy}>
            {busy ? 'Registrando...' : payload ? 'Reintentar gracia' : 'Confirmar gracia'}
          </button>
        )}
        {!!payload && !busy && !conflict && (
          <p>Resultado sin confirmar. Reintenta la misma operacion.</p>
        )}
      </form>
    </Modal>
  )
}
export function GraceHistory({ companyId, userId }: { companyId: number; userId: number }) {
  const [open, setOpen] = useState(false)
  const [page, setPage] = useState(1)
  const query = useQuery({
    queryKey: ['cloud', 'subscription-graces', userId, companyId, page],
    enabled: open,
    queryFn: ({ signal }) =>
      cloudApi<CatalogPage<Grace>>(`companies/${companyId}/subscription/graces?page=${page}`, {
        signal,
      }),
  })
  return (
    <section>
      <button className="cloud-action" aria-expanded={open} onClick={() => setOpen(!open)}>
        Historial de gracias
      </button>
      {open && (
        <>
          <button
            className="cloud-action"
            disabled={query.isFetching}
            onClick={() => void query.refetch()}
          >
            Actualizar gracias
          </button>
          <ErrorNotice error={query.error} />
          {query.isPending ? (
            <Loading />
          ) : (
            query.data &&
            !query.isError && (
              <>
                <div className="table-scroll">
                  <table aria-label="Historial de gracias">
                    <thead>
                      <tr>
                        <th>Registro</th>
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
                            {labels[row.status]}
                            <br />
                            Periodo original #{row.source_event_id}
                          </td>
                          <td>
                            {date(row.starts_at, row.timezone)} a {date(row.ends_at, row.timezone)}{' '}
                            (exclusivo)
                            <br />
                            {row.granted_days} dias / {row.timezone}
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
                          <td colSpan={3}>Sin gracias registradas.</td>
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
