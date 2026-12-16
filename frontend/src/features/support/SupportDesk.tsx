import { useState, type FormEvent } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { ErrorNotice, Field, Loading, Modal } from '../../components/ui'
import { api, ApiError } from '../../lib/api'
import { randomUuid } from '../../lib/uuid'
import { cloudApi } from '../cloud/cloud-api'
import { useCan, useSession } from '../auth/SessionProvider'
import { SupportNotices } from './SupportNotices'
import { SupportAuthorizations } from './SupportAuthorizations'

const states: Record<string, string> = {
  open: 'Abierto',
  review: 'En revision',
  in_progress: 'En proceso',
  waiting: 'Esperando respuesta',
  resolved: 'Resuelto',
  closed: 'Cerrado',
}
type Ticket = {
  id: number
  public_id: string
  tenant_id: number
  branch_id: number
  subject: string
  category: string
  priority: string
  status: string
  revision: number
  company_name?: string
  branch_name?: string
  requester_name?: string
  assigned_name?: string
  first_response_at: string | null
  resolved_at: string | null
  closed_at: string | null
  created_at: string
}
type Event = {
  attachments?: { id: number; mime: string; byte_size: number }[]
  id: number
  revision: number
  kind: string
  body: string
  status: string
  user_id: number | null
  cloud_user_id: number | null
  created_at: string
}
type Page<T> = { data: T[]; current_page: number; last_page: number; total: number }
type Command = { kind: 'create' | 'reply' | 'state' | 'assign' | 'reopen'; ticket?: Ticket }
export function SupportPage() {
  const { session, screenBlocked } = useSession()
  const can = useCan()
  return !session || screenBlocked ? null : (
    <SupportDesk
      key={`${session.company.id}:${session.user.id}`}
      cloud={false}
      canManage={can('support.manage')}
      canAuthorize={can('support.authorize')}
      scope={`${session.company.id}:${session.user.id}`}
    />
  )
}
export function SupportDesk({
  cloud,
  canManage,
  scope,
  canAuthorize = false,
  cloudUserId,
}: {
  cloud: boolean
  canManage: boolean
  scope: string
  canAuthorize?: boolean
  cloudUserId?: number
}) {
  const client = useQueryClient()
  const request = cloud ? cloudApi : api
  const prefix = ['support', cloud ? 'cloud' : 'admin', scope]
  const [authorizationBusy, setAuthorizationBusy] = useState(false)
  const [status, setStatus] = useState('')
  const [search, setSearch] = useState('')
  const [term, setTerm] = useState('')
  const [page, setPage] = useState(1)
  const [selected, setSelected] = useState<number | null>(null)
  const [historyPage, setHistoryPage] = useState(1)
  const [command, setCommand] = useState<Command | null>(null)
  const list = useQuery({
    queryKey: [...prefix, 'list', status, term, page],
    queryFn: ({ signal }) =>
      request<Page<Ticket>>(
        `support/tickets?page=${page}${status ? `&status=${status}` : ''}${term ? `&q=${encodeURIComponent(term)}` : ''}`,
        { signal },
      ),
    refetchInterval: command || authorizationBusy ? false : 5000,
  })
  const detail = useQuery({
    queryKey: [...prefix, 'ticket', selected, historyPage],
    queryFn: ({ signal }) =>
      request<{ ticket: Ticket; events: Page<Event> }>(
        `support/tickets/${selected}?page=${historyPage}`,
        { signal },
      ),
    enabled: selected !== null,
    refetchInterval: command || authorizationBusy ? false : 5000,
  })
  const ticket = detail.data?.ticket
  function refresh() {
    void client.invalidateQueries({ queryKey: prefix })
  }
  return (
    <section
      className="panel"
      aria-label={cloud ? 'Soporte de plataforma' : 'Soporte del restaurante'}
    >
      <h1>Centro de soporte</h1>
      <SupportNotices
        cloud={cloud}
        scope={scope}
        paused={!!command || authorizationBusy}
        onOpen={(id) => {
          setSelected(id)
          setHistoryPage(1)
        }}
      />
      <p>
        Comparte solo informacion necesaria para atender tu solicitud. El soporte no inicia sesion
        como empleado ni obtiene acceso a pedidos, pagos o credenciales.
      </p>
      <form
        className="operation-toolbar"
        onSubmit={(e) => {
          e.preventDefault()
          setTerm(search)
          setPage(1)
          refresh()
        }}
      >
        <Field label="Buscar solicitud">
          <input
            maxLength={100}
            value={search}
            onChange={(e) => setSearch(e.target.value)}
            placeholder="Asunto o identificador completo"
          />
        </Field>
        <Field label="Estado de soporte">
          <select
            value={status}
            onChange={(e) => {
              setStatus(e.target.value)
              setPage(1)
            }}
          >
            <option value="">Todos</option>
            {Object.entries(states).map(([key, label]) => (
              <option key={key} value={key}>
                {label}
              </option>
            ))}
          </select>
        </Field>
        <button>Consultar soporte</button>
        {!cloud && canManage && (
          <button
            type="button"
            className="button primary"
            onClick={() => setCommand({ kind: 'create' })}
          >
            Nueva solicitud
          </button>
        )}
      </form>
      {list.isPending ? (
        <Loading />
      ) : list.error ? (
        <ErrorNotice error={list.error} />
      ) : (
        <>
          <div className="table-scroll">
            <table aria-label="Solicitudes de soporte">
              <thead>
                <tr>
                  <th>Seguimiento</th>
                  <th>Asunto</th>
                  {cloud && <th>Empresa</th>}
                  <th>Estado</th>
                  <th>Prioridad</th>
                  <th />
                </tr>
              </thead>
              <tbody>
                {list.data.data.map((row) => (
                  <tr key={row.id}>
                    <td>NX-S{row.id}</td>
                    <td>{row.subject}</td>
                    {cloud && <td>#{row.tenant_id}</td>}
                    <td>{states[row.status]}</td>
                    <td>{row.priority}</td>
                    <td>
                      <button
                        onClick={() => {
                          setSelected(row.id)
                          setHistoryPage(1)
                        }}
                      >
                        Abrir NX-S{row.id}
                      </button>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          {!list.data.total && <p>Sin solicitudes para este filtro.</p>}
          <div className="operation-toolbar">
            <button disabled={page === 1} onClick={() => setPage(page - 1)}>
              Anteriores
            </button>
            <span>
              Pagina {list.data.current_page} de {list.data.last_page}
            </span>
            <button disabled={page >= list.data.last_page} onClick={() => setPage(page + 1)}>
              Siguientes
            </button>
          </div>
        </>
      )}
      {selected !== null && detail.isPending && <Loading />}
      {detail.error && <ErrorNotice error={detail.error} />}
      {ticket && !detail.error && (
        <article className="panel" aria-label="Detalle de soporte">
          <h2>
            NX-S{ticket.id} · {ticket.subject}
          </h2>
          <p>
            {ticket.company_name} · {ticket.branch_name} · Solicitante: {ticket.requester_name}
          </p>
          <p>
            {states[ticket.status]} · Categoria: {ticket.category} · Responsable:{' '}
            {ticket.assigned_name ?? 'Sin asignar'}
          </p>
          <small>
            Creado: {new Date(ticket.created_at).toLocaleString('es-CO')} · Primera respuesta:{' '}
            {ticket.first_response_at
              ? new Date(ticket.first_response_at).toLocaleString('es-CO')
              : 'Pendiente'}
            {ticket.resolved_at &&
              ` · Resuelto: ${new Date(ticket.resolved_at).toLocaleString('es-CO')}`}
            {ticket.closed_at &&
              ` · Cerrado: ${new Date(ticket.closed_at).toLocaleString('es-CO')}`}
          </small>
          <p>Identificador completo: {ticket.public_id}</p>
          <SupportAuthorizations
            key={ticket.id}
            ticket={ticket}
            cloud={cloud}
            cloudUserId={cloudUserId}
            canAuthorize={canAuthorize}
            canManage={canManage}
            scope={scope}
            onBusy={setAuthorizationBusy}
            onDone={refresh}
          />
          {canManage && (
            <div className="operation-toolbar">
              {!['resolved', 'closed'].includes(ticket.status) && (
                <button
                  disabled={detail.isFetching}
                  onClick={() => setCommand({ kind: 'reply', ticket })}
                >
                  Responder solicitud
                </button>
              )}
              {cloud ? (
                <>
                  <button
                    disabled={detail.isFetching}
                    onClick={() => setCommand({ kind: 'state', ticket })}
                  >
                    Cambiar estado
                  </button>
                  <button
                    disabled={detail.isFetching}
                    onClick={() => setCommand({ kind: 'assign', ticket })}
                  >
                    Asignarme solicitud
                  </button>
                </>
              ) : (
                ['resolved', 'closed'].includes(ticket.status) && (
                  <button
                    disabled={detail.isFetching}
                    onClick={() => setCommand({ kind: 'reopen', ticket })}
                  >
                    Reabrir solicitud
                  </button>
                )
              )}
            </div>
          )}
          <ol aria-label="Conversacion de soporte">
            {detail.data?.events.data.map((event) => (
              <li key={event.id} className="panel">
                <strong>
                  {event.cloud_user_id ? 'Nexora' : 'Restaurante'} ·{' '}
                  {new Date(event.created_at).toLocaleString('es-CO')}
                </strong>
                <small>
                  {' '}
                  · Revision {event.revision} · {states[event.status]}
                </small>
                <p style={{ whiteSpace: 'pre-wrap', overflowWrap: 'anywhere' }}>{event.body}</p>
                {event.attachments?.map((file) => (
                  <a
                    key={file.id}
                    className="button"
                    download
                    href={`/api/v1/${cloud ? 'cloud/' : ''}support/tickets/${ticket.id}/attachments/${file.id}`}
                  >
                    Descargar imagen #{file.id} · {Math.ceil(file.byte_size / 1024)} KiB
                  </a>
                ))}
              </li>
            ))}
          </ol>
          <div className="operation-toolbar">
            <button disabled={historyPage === 1} onClick={() => setHistoryPage(historyPage - 1)}>
              Mensajes recientes
            </button>
            <span>Pagina {historyPage}</span>
            <button
              disabled={historyPage >= (detail.data?.events.last_page ?? 1)}
              onClick={() => setHistoryPage(historyPage + 1)}
            >
              Mensajes anteriores
            </button>
          </div>
          <button onClick={() => setSelected(null)}>Cerrar detalle</button>
        </article>
      )}
      {command && (
        <SupportEditor
          command={command}
          cloud={cloud}
          scope={scope}
          onClose={() => {
            setCommand(null)
            refresh()
          }}
          onDone={(id) => {
            setSelected(id)
            setHistoryPage(1)
            setCommand(null)
            refresh()
          }}
        />
      )}
    </section>
  )
}
function SupportEditor({
  command,
  cloud,
  scope,
  onClose,
  onDone,
}: {
  command: Command
  cloud: boolean
  scope: string
  onClose: () => void
  onDone: (id: number) => void
}) {
  const request = cloud ? cloudApi : api
  const creating = command.kind === 'create'
  const [pending, setPending] = useState(false)
  const [payload, setPayload] = useState<Record<string, unknown> | FormData | null>(null)
  const [error, setError] = useState<unknown>(null)
  const branches = useQuery({
    queryKey: ['support', 'admin', scope, 'branches'],
    queryFn: ({ signal }) => api<{ id: number; name: string }[]>('support/branches', { signal }),
    enabled: creating && !cloud,
  })
  async function submit(e: FormEvent<HTMLFormElement>) {
    e.preventDefault()
    const f = new FormData(e.currentTarget)
    let data: Record<string, unknown> | FormData = payload ?? {
      idempotency_key: randomUuid(),
      body: String(f.get('body') ?? ''),
      ...(creating
        ? {
            branch_id: Number(f.get('branch_id')),
            subject: String(f.get('subject')),
            category: String(f.get('category')),
            priority: String(f.get('priority')),
          }
        : {
            revision: command.ticket!.revision,
            kind: command.kind,
            ...(command.kind === 'state' ? { status: String(f.get('status')) } : {}),
          }),
    }
    if (!payload) {
      const image = f.get('image')
      if (image instanceof File && image.size > 0) {
        const upload = new FormData()
        for (const [key, value] of Object.entries(data)) upload.append(key, String(value))
        upload.append('image', image)
        data = upload
      }
    }
    setPayload(data)
    setPending(true)
    setError(null)
    try {
      const result = await request<{ data: { ticket_id: number } }>(
        `support/tickets${creating ? '' : `/${command.ticket!.id}`}`,
        { method: 'POST', body: data },
      )
      onDone(result.data.ticket_id)
    } catch (err) {
      setError(err)
      if (err instanceof ApiError && [401, 403, 404, 409, 419, 422, 429].includes(err.status))
        setPayload(null)
    } finally {
      setPending(false)
    }
  }
  return (
    <Modal
      title={creating ? 'Nueva solicitud de soporte' : 'Actualizar solicitud de soporte'}
      locked={!!payload}
      onClose={onClose}
    >
      <form onSubmit={submit}>
        {error != null && <ErrorNotice error={error} />}
        <fieldset disabled={pending || !!payload}>
          {(creating || command.kind === 'reply') && (
            <Field label="Imagen de soporte opcional">
              <input type="file" name="image" accept="image/jpeg,image/png,image/webp" />
              <small>
                JPG, PNG o WebP · hasta 5 MiB y 12 megapixeles. Una imagen por mensaje, 20 por
                ticket y 100 MiB por empresa. Se elimina metadata y puede reducirse la resolucion.
                Sin borrado automatico.
              </small>
            </Field>
          )}
          {creating && (
            <>
              {branches.error && <ErrorNotice error={branches.error} />}
              <Field label="Sucursal de la solicitud">
                <select name="branch_id" required>
                  <option value="">Selecciona una sucursal</option>
                  {branches.data?.map((b) => (
                    <option value={b.id} key={b.id}>
                      {b.name}
                    </option>
                  ))}
                </select>
              </Field>
              <Field label="Asunto de soporte">
                <input name="subject" minLength={3} maxLength={160} required />
              </Field>
              <div className="form-grid">
                <Field label="Categoria de soporte">
                  <select name="category">
                    <option value="technical">Tecnico</option>
                    <option value="payments">Cobros</option>
                    <option value="account">Cuenta</option>
                    <option value="suggestion">Sugerencia</option>
                    <option value="other">Otro</option>
                  </select>
                </Field>
                <Field label="Prioridad de soporte">
                  <select name="priority" defaultValue="normal">
                    <option value="low">Baja</option>
                    <option value="normal">Normal</option>
                    <option value="high">Alta</option>
                    <option value="urgent">Urgente</option>
                  </select>
                </Field>
              </div>
            </>
          )}
          {command.kind === 'state' && (
            <Field label="Nuevo estado de soporte">
              <select name="status" required defaultValue="">
                <option value="">Selecciona estado</option>
                {Object.entries(states)
                  .filter(([key]) => key !== command.ticket?.status)
                  .map(([key, label]) => (
                    <option value={key} key={key}>
                      {label}
                    </option>
                  ))}
              </select>
            </Field>
          )}
          <Field label={creating ? 'Descripcion de soporte' : 'Mensaje o motivo de soporte'}>
            <textarea name="body" required minLength={3} maxLength={5000} rows={5} />
          </Field>
        </fieldset>
        {payload && (
          <p>
            Solicitud en curso o sin confirmacion. Reintenta los mismos datos; conserva este
            formulario.
          </p>
        )}
        <div className="form-actions">
          <button type="button" disabled={!!payload} onClick={onClose}>
            Cancelar
          </button>
          <button className="button primary" disabled={pending}>
            {pending ? 'Enviando...' : payload ? 'Reintentar solicitud' : 'Enviar a soporte'}
          </button>
        </div>
      </form>
    </Modal>
  )
}
