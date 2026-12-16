import { useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { api, ApiError } from '../../lib/api'
import { cloudApi } from '../cloud/cloud-api'
import { ErrorNotice, Loading } from '../../components/ui'
import { useCan, useSession } from '../auth/SessionProvider'

type Notice = {
  ticket_id: number
  event_id: number
  kind: string
  event_status: string
  current_status: string
  created_at: string
}
type Feed = { data: Notice[]; total: number; current_page: number; last_page: number }
function useNotices(cloud: boolean, scope: string, page: number, paused = false) {
  return useQuery({
    queryKey: ['support', cloud ? 'cloud' : 'admin', scope, 'notices', page],
    queryFn: ({ signal }) =>
      (cloud ? cloudApi : api)<Feed>(`support/notices?page=${page}`, { signal }),
    refetchInterval: paused ? false : 5000,
  })
}
export function AdminSupportBadge() {
  const { session, screenBlocked } = useSession()
  const can = useCan()
  return !session || screenBlocked || !can('support.view') ? null : (
    <SupportNoticeBadge cloud={false} scope={`${session.company.id}:${session.user.id}`} />
  )
}
export function SupportNoticeBadge({ cloud, scope }: { cloud: boolean; scope: string }) {
  const feed = useNotices(cloud, scope, 1)
  if (feed.error || !feed.data?.total) return null
  return (
    <span
      aria-label="Avisos de soporte pendientes"
      style={{
        borderRadius: 999,
        padding: '2px 7px',
        background: '#1673c9',
        color: '#fff',
        fontSize: 12,
      }}
    >
      {feed.data.total}
    </span>
  )
}
export function SupportNotices({
  cloud,
  scope,
  paused,
  onOpen,
}: {
  cloud: boolean
  scope: string
  paused: boolean
  onOpen: (id: number) => void
}) {
  const [page, setPage] = useState(1)
  const [busy, setBusy] = useState<number | null>(null)
  const [error, setError] = useState<unknown>(null)
  const feed = useNotices(cloud, scope, page, paused)
  const client = useQueryClient()
  async function acknowledge(notice: Notice) {
    setBusy(notice.ticket_id)
    setError(null)
    try {
      await (cloud ? cloudApi : api)(`support/tickets/${notice.ticket_id}/read`, {
        method: 'POST',
        body: { event_id: notice.event_id },
      })
      await client.invalidateQueries({
        queryKey: ['support', cloud ? 'cloud' : 'admin', scope, 'notices'],
      })
    } catch (err) {
      setError(err)
    } finally {
      setBusy(null)
    }
  }
  const kinds: Record<string, string> = {
    opened: 'Solicitud nueva',
    reply: 'Respuesta nueva',
    reopen: 'Solicitud reabierta',
    state: 'Cambio de estado',
    assign: 'Responsable asignado',
  }
  if (feed.error instanceof ApiError && feed.error.status === 503)
    return (
      <section className="panel" aria-label="Avisos de soporte">
        <p>
          Los avisos de soporte estan pendientes de activacion. Puedes seguir trabajando con las
          solicitudes.
        </p>
      </section>
    )
  return (
    <section className="panel" aria-label="Avisos de soporte">
      <h2>Novedades de soporte {feed.data && !feed.error ? `(${feed.data.total})` : ''}</h2>
      <small>
        {cloud ? 'Actividad recibida del restaurante.' : 'Actividad recibida de Nexora.'} Lectura
        individual, actualizacion mientras Nexora esta abierto.
      </small>
      {error != null && <ErrorNotice error={error} />}
      {feed.isPending ? (
        <Loading />
      ) : feed.error ? (
        <ErrorNotice error={feed.error} />
      ) : (
        <>
          <ul>
            {feed.data.data.map((notice) => (
              <li key={notice.event_id} className="panel" style={{ padding: 12, marginBlock: 6 }}>
                <strong>
                  NX-S{notice.ticket_id} · {kinds[notice.kind] ?? 'Actividad de soporte'}
                </strong>
                <small> · {new Date(notice.created_at).toLocaleString('es-CO')}</small>
                <div className="operation-toolbar">
                  <button disabled={paused} onClick={() => onOpen(notice.ticket_id)}>
                    Ver aviso NX-S{notice.ticket_id}
                  </button>
                  <button
                    disabled={paused || busy !== null}
                    onClick={() => void acknowledge(notice)}
                  >
                    Marcar visto NX-S{notice.ticket_id}
                  </button>
                </div>
              </li>
            ))}
          </ul>
          {!feed.data.total && <p>Sin avisos pendientes.</p>}
          <div className="operation-toolbar">
            <button disabled={page === 1 || paused} onClick={() => setPage(page - 1)}>
              Avisos recientes
            </button>
            <span>
              Pagina {page} de {feed.data.last_page}
            </span>
            <button
              disabled={page >= feed.data.last_page || paused}
              onClick={() => setPage(page + 1)}
            >
              Avisos anteriores
            </button>
          </div>
        </>
      )}
    </section>
  )
}
