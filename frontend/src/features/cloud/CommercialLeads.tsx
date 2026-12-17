import { useState, type FormEvent } from 'react'
import { useQuery } from '@tanstack/react-query'
import { ErrorNotice, Field, Loading, Modal } from '../../components/ui'
import { ApiError } from '../../lib/api'
import { randomUuid } from '../../lib/uuid'
import { cloudApi } from './cloud-api'

type Lead = {
  id: number
  revision: number
  status: string
  branches: number
  business_type: string
  consented_at: string
  created_at: string
  converted_tenant_id: number | null
  contact: {
    name: string
    establishment: string
    city: string
    department: string
    email: string
    phone: string
    message: string
  }
  plan: { name: string } | null
}
const labels: Record<string, string> = {
  new: 'Nuevo',
  contacted: 'Contactado',
  qualified: 'Calificado',
  closed: 'Cerrado',
  lost: 'Descartado',
  converted: 'Convertido',
}
export function CommercialLeads({
  scope,
  canManage,
  canConvert,
}: {
  scope: number
  canManage: boolean
  canConvert: boolean
}) {
  const [status, setStatus] = useState('')
  const [page, setPage] = useState(1)
  const [history, setHistory] = useState<Lead | null>(null)
  const [command, setCommand] = useState<{ row: Lead; kind: 'state' | 'convert' } | null>(null)
  const query = useQuery({
    queryKey: ['cloud', 'commercial-leads', scope, status, page],
    queryFn: ({ signal }) =>
      cloudApi<{ data: Lead[]; current_page: number; last_page: number; total: number }>(
        `leads?page=${page}${status ? `&status=${status}` : ''}`,
        { signal },
      ),
  })
  return (
    <section className="panel" aria-label="Prospectos comerciales">
      <h1>Prospectos comerciales</h1>
      <p>
        Solicitudes consentidas desde el sitio público. Convertir requiere calificación y
        confirmación; no asigna contratos ni envía comunicaciones externas.
      </p>
      <Field label="Estado comercial">
        <select
          value={status}
          onChange={(e) => {
            setStatus(e.target.value)
            setPage(1)
          }}
        >
          <option value="">Todos</option>
          {Object.entries(labels).map(([id, label]) => (
            <option key={id} value={id}>
              {label}
            </option>
          ))}
        </select>
      </Field>
      {query.isPending ? (
        <Loading />
      ) : query.error ? (
        <ErrorNotice error={query.error} />
      ) : (
        <>
          <div className="table-scroll">
            <table>
              <thead>
                <tr>
                  <th>Establecimiento y contacto</th>
                  <th>Ciudad</th>
                  <th>Interés</th>
                  <th>Estado</th>
                  <th>Acciones</th>
                </tr>
              </thead>
              <tbody>
                {query.data.data.map((row) => (
                  <tr key={row.id}>
                    <td>
                      <strong>{row.contact.establishment}</strong>
                      <br />
                      {row.contact.name}
                      <br />
                      <a href={`mailto:${row.contact.email}`}>{row.contact.email}</a>
                      <br />
                      <a href={`tel:${row.contact.phone.replace(/[^+0-9]/g, '')}`}>
                        {row.contact.phone}
                      </a>
                    </td>
                    <td>
                      {row.contact.city}
                      <br />
                      {row.contact.department}
                    </td>
                    <td>
                      {row.plan?.name ?? 'Asesoría comercial'}
                      <br />
                      {row.branches} sucursales
                      <br />
                      <small>
                        Consentimiento: {new Date(row.consented_at).toLocaleString('es-CO')}
                      </small>
                    </td>
                    <td>
                      {labels[row.status]}
                      {row.converted_tenant_id && (
                        <>
                          <br />
                          <a href={`/cloud/empresas/${row.converted_tenant_id}`}>
                            Empresa #{row.converted_tenant_id}
                          </a>
                        </>
                      )}
                    </td>
                    <td>
                      <button onClick={() => setHistory(row)}>Historial del prospecto</button>
                      {canManage && !row.converted_tenant_id && (
                        <button onClick={() => setCommand({ row, kind: 'state' })}>
                          Gestionar prospecto
                        </button>
                      )}
                      {canConvert && row.status === 'qualified' && !row.converted_tenant_id && (
                        <button onClick={() => setCommand({ row, kind: 'convert' })}>
                          Crear empresa desde prospecto
                        </button>
                      )}
                      <details>
                        <summary>Mensaje</summary>
                        <p>{row.contact.message || 'Sin mensaje adicional.'}</p>
                      </details>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          {!query.data.total && <p>Sin solicitudes para este filtro.</p>}
          <div className="operation-toolbar">
            <button disabled={page === 1} onClick={() => setPage((p) => p - 1)}>
              Anteriores
            </button>
            <span>
              Página {page} de {query.data.last_page}
            </span>
            <button disabled={page >= query.data.last_page} onClick={() => setPage((p) => p + 1)}>
              Siguientes
            </button>
          </div>
        </>
      )}
      {command && (
        <LeadCommand
          key={`${command.row.id}:${command.kind}`}
          command={command}
          onClose={() => setCommand(null)}
          onDone={() => {
            setCommand(null)
            void query.refetch()
          }}
        />
      )}
      {history && (
        <LeadHistory
          key={history.id}
          scope={scope}
          row={history}
          onClose={() => setHistory(null)}
        />
      )}
    </section>
  )
}
function LeadHistory({ scope, row, onClose }: { scope: number; row: Lead; onClose: () => void }) {
  const [page, setPage] = useState(1)
  const query = useQuery({
    queryKey: ['cloud', 'lead-history', scope, row.id, page],
    queryFn: ({ signal }) =>
      cloudApi<{
        data: {
          id: number
          before: string
          after: string
          reason: string
          created_at: string
          actor: { id: number; name: string | null }
        }[]
        last_page: number
      }>(`leads/${row.id}/history?page=${page}`, { signal }),
  })
  return (
    <Modal title="Historial del prospecto" onClose={onClose}>
      <p>
        <strong>{row.contact.establishment}</strong>
      </p>
      <p>
        Solicitud recibida: {new Date(row.created_at).toLocaleString('es-CO')}. Consentimiento:{' '}
        {new Date(row.consented_at).toLocaleString('es-CO')}.
      </p>
      {query.isPending ? (
        <Loading />
      ) : query.error ? (
        <ErrorNotice error={query.error} />
      ) : (
        <>
          {!query.data.data.length && <p>Sin cambios comerciales registrados.</p>}
          <ol>
            {query.data.data.map((event) => (
              <li key={event.id}>
                <strong>
                  {labels[event.before]} → {labels[event.after]}
                </strong>
                <p>{event.reason}</p>
                <small>
                  {new Date(event.created_at).toLocaleString('es-CO')} ·{' '}
                  {event.actor.name ?? `Usuario #${event.actor.id}`} (nombre actual)
                </small>
              </li>
            ))}
          </ol>
          <div className="operation-toolbar">
            <button disabled={page === 1} onClick={() => setPage((p) => p - 1)}>
              Anteriores
            </button>
            <span>
              Página {page} de {query.data.last_page}
            </span>
            <button disabled={page >= query.data.last_page} onClick={() => setPage((p) => p + 1)}>
              Siguientes
            </button>
          </div>
        </>
      )}
    </Modal>
  )
}
function LeadCommand({
  command,
  onClose,
  onDone,
}: {
  command: { row: Lead; kind: 'state' | 'convert' }
  onClose: () => void
  onDone: () => void
}) {
  const [pending, setPending] = useState(false)
  const [payload, setPayload] = useState<Record<string, unknown> | null>(null)
  const [error, setError] = useState<unknown>(null)
  async function submit(e: FormEvent<HTMLFormElement>) {
    e.preventDefault()
    const f = new FormData(e.currentTarget)
    const dto = payload ?? {
      operation_id: randomUuid(),
      revision: command.row.revision,
      kind: command.kind,
      reason: String(f.get('reason')),
      confirmed: f.get('confirmed') === 'on',
      ...(command.kind === 'state'
        ? { status: String(f.get('status')) }
        : { owner_email: String(f.get('owner_email')), password: String(f.get('password')) }),
    }
    setPayload(dto)
    setPending(true)
    setError(null)
    try {
      await cloudApi(`leads/${command.row.id}`, { method: 'POST', body: dto })
      onDone()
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
      title={command.kind === 'state' ? 'Seguimiento comercial' : 'Confirmar alta empresarial'}
      locked={!!payload}
      onClose={onClose}
    >
      <form onSubmit={submit}>
        <ErrorNotice error={error} />
        <p>
          {command.row.contact.establishment} · {command.row.contact.name}
        </p>
        <fieldset disabled={pending || !!payload}>
          {command.kind === 'state' ? (
            <Field label="Nuevo estado del prospecto">
              <select name="status" defaultValue="contacted">
                {['contacted', 'qualified', 'closed', 'lost'].map((id) => (
                  <option key={id} value={id}>
                    {labels[id]}
                  </option>
                ))}
              </select>
            </Field>
          ) : (
            <>
              <p>
                Se creará una empresa nueva con sede principal y cuenta propietaria. No se
                reutilizan cuentas existentes ni se asigna automáticamente un contrato. No se
                enviará ningún correo.
              </p>
              <Field label="Correo de la nueva cuenta propietaria">
                <input
                  name="owner_email"
                  type="email"
                  defaultValue={command.row.contact.email}
                  required
                />
              </Field>
              <Field label="Contraseña inicial de la cuenta nueva">
                <input
                  name="password"
                  type="password"
                  minLength={12}
                  maxLength={128}
                  autoComplete="new-password"
                  required
                />
              </Field>
            </>
          )}
          <Field label="Motivo del seguimiento">
            <textarea name="reason" required minLength={5} maxLength={500} />
          </Field>
          <label className="checkbox">
            <input name="confirmed" type="checkbox" required />
            Confirmo la acción indicada para este prospecto.
          </label>
        </fieldset>
        {payload && <p>Reintenta exactamente la misma operación hasta confirmar el resultado.</p>}
        <div className="operation-toolbar">
          <button type="button" disabled={!!payload} onClick={onClose}>
            Volver
          </button>
          <button disabled={pending}>
            {payload ? 'Reintentar seguimiento' : 'Confirmar seguimiento'}
          </button>
        </div>
      </form>
    </Modal>
  )
}
