import { useEffect, useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { Monitor, Plus } from 'lucide-react'
import { api, ApiError } from '../../lib/api'
import type { Branch } from '../../lib/types'
import { ErrorNotice, Field, Loading, Modal } from '../../components/ui'

type Terminal = {
  id: number
  public_id: string
  branch_id: number
  name: string
  is_active: boolean
  revision: number
  binding_state: 'linked' | 'expired' | 'unlinked'
  binding_expires_at: string | null
}

export function TerminalRegistry({ branches }: { branches: Branch[] }) {
  const [open, setOpen] = useState(false)
  const [page, setPage] = useState(1)
  const [binding, setBinding] = useState<{ terminal: Terminal; action: 'bind' | 'revoke' } | null>(
    null,
  )
  const [editing, setEditing] = useState<Terminal | 'new' | null>(null)
  const current = useQuery({
    queryKey: ['pos-terminal-current'],
    queryFn: () => api<{ data: Terminal | null }>('pos-terminals/current'),
    enabled: open && !binding && !editing,
  })
  const query = useQuery({
    queryKey: ['pos-terminals', page],
    queryFn: () =>
      api<{ data: Terminal[]; meta: { page: number; last_page: number } }>(
        `pos-terminals?page=${page}`,
      ),
    enabled: open && !editing && !binding,
  })
  return (
    <section className="panel" style={{ marginTop: 20, padding: 20 }}>
      <div className="toolbar">
        <button className="button" onClick={() => setOpen(!open)}>
          <Monitor size={18} /> Terminales POS
        </button>
        {open && (
          <button className="button primary" onClick={() => setEditing('new')}>
            <Plus size={18} /> Registrar terminal
          </button>
        )}
      </div>
      {open && (
        <>
          <p className="muted">
            Vincula este perfil de navegador durante 30 dias. Cada empleado inicia sesion con sus
            propios accesos. Una nueva vinculacion sustituye a la anterior.
          </p>
          <ErrorNotice error={query.error ?? current.error} />
          <p role="status">
            {current.isFetching
              ? 'Comprobando navegador...'
              : current.error
                ? 'No se pudo comprobar la vinculacion.'
                : current.data?.data
                  ? `Este navegador: ${current.data.data.name}`
                  : 'Este navegador no tiene una terminal vinculada.'}
          </p>
          {query.isPending ? (
            <Loading />
          ) : (
            <>
              <div className="table-scroll">
                <table aria-label="Terminales registradas">
                  <thead>
                    <tr>
                      <th>Terminal</th>
                      <th>Sucursal</th>
                      <th>Estado</th>
                      <th>Vinculacion</th>
                      <th>Accion</th>
                    </tr>
                  </thead>
                  <tbody>
                    {query.data?.data.map((row) => (
                      <tr key={row.id}>
                        <td>
                          <strong>{row.name}</strong>
                        </td>
                        <td>
                          {branches.find((b) => b.id === row.branch_id)?.name ??
                            'Sucursal autorizada'}
                        </td>
                        <td>
                          <span className={`pill ${row.is_active ? 'green' : 'neutral'}`}>
                            {row.is_active ? 'Activa' : 'Inactiva'}
                          </span>
                        </td>
                        <td>
                          {row.binding_state === 'linked'
                            ? 'Vinculada'
                            : row.binding_state === 'expired'
                              ? 'Vencida'
                              : 'Sin vincular'}
                        </td>
                        <td>
                          <button
                            className="button"
                            disabled={query.isFetching}
                            onClick={() => setEditing(row)}
                            aria-label={`Editar terminal ${row.name}`}
                          >
                            Editar
                          </button>
                          <button
                            className="button"
                            disabled={query.isFetching || !row.is_active}
                            onClick={() => setBinding({ terminal: row, action: 'bind' })}
                            aria-label={`Vincular navegador a ${row.name}`}
                          >
                            Vincular navegador
                          </button>
                          <button
                            className="button"
                            disabled={query.isFetching || row.binding_state === 'unlinked'}
                            onClick={() => setBinding({ terminal: row, action: 'revoke' })}
                            aria-label={`Revocar vinculacion de ${row.name}`}
                          >
                            Revocar
                          </button>
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
              {!query.data?.data.length && <p>No hay terminales registradas.</p>}
              <div className="toolbar">
                <button className="button" disabled={page <= 1} onClick={() => setPage(page - 1)}>
                  Anterior
                </button>
                <span>
                  Pagina {page} de {query.data?.meta.last_page ?? 1}
                </span>
                <button
                  className="button"
                  disabled={page >= (query.data?.meta.last_page ?? 1)}
                  onClick={() => setPage(page + 1)}
                >
                  Siguiente
                </button>
              </div>
            </>
          )}
        </>
      )}
      {binding && (
        <TerminalBindingEditor
          terminal={binding.terminal}
          action={binding.action}
          onClose={() => setBinding(null)}
          onSaved={() => {
            setBinding(null)
            void query.refetch()
            void current.refetch()
          }}
        />
      )}
      {editing && (
        <TerminalEditor
          terminal={editing === 'new' ? null : editing}
          branches={branches}
          onClose={() => setEditing(null)}
          onSaved={() => {
            setEditing(null)
            void query.refetch()
            void current.refetch()
          }}
        />
      )}
    </section>
  )
}

function TerminalEditor({
  terminal,
  branches,
  onClose,
  onSaved,
}: {
  terminal: Terminal | null
  branches: Branch[]
  onClose: () => void
  onSaved: () => void
}) {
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
      await api(`pos-terminals${terminal ? `/${terminal.id}` : ''}`, {
        method: terminal ? 'PUT' : 'POST',
        body: data,
      })
      setPayload(null)
      onSaved()
    } catch (e) {
      setError(e)
      if (e instanceof ApiError && [401, 403, 404, 419, 422].includes(e.status)) setPayload(null)
    } finally {
      setBusy(false)
    }
  }
  return (
    <Modal
      title={terminal ? 'Editar terminal' : 'Registrar terminal POS'}
      onClose={onClose}
      locked={busy || (!!payload && !conflict)}
    >
      <ErrorNotice error={error} />
      <form
        className="form-stack"
        onSubmit={(event) => {
          event.preventDefault()
          if (busy || conflict) return
          const form = new FormData(event.currentTarget)
          void save(
            payload ?? {
              idempotency_key: crypto.randomUUID(),
              ...(terminal ? { revision: terminal.revision } : {}),
              name: form.get('name'),
              branch_id: terminal?.branch_id ?? Number(form.get('branch_id')),
              is_active: form.get('is_active') === 'on',
            },
          )
        }}
      >
        <fieldset disabled={busy || !!payload} className="form-stack">
          <Field label="Nombre de la terminal">
            <input
              name="name"
              required
              maxLength={80}
              defaultValue={terminal?.name}
              placeholder="Ej. Caja mostrador"
              autoFocus
            />
          </Field>
          <Field label="Sucursal">
            <select
              name="branch_id"
              defaultValue={terminal?.branch_id ?? ''}
              disabled={!!terminal}
              required
            >
              <option value="">Selecciona una sucursal</option>
              {branches
                .filter((b) => b.is_active || b.id === terminal?.branch_id)
                .map((b) => (
                  <option key={b.id} value={b.id}>
                    {b.name}
                  </option>
                ))}
            </select>
          </Field>
          <label>
            <input type="checkbox" name="is_active" defaultChecked={terminal?.is_active ?? true} />{' '}
            Terminal activa
          </label>
          <p className="muted">
            El cupo se aplica a registros activos de toda la empresa. Los usuarios conservan sus
            credenciales y permisos individuales.
          </p>
          <label>
            <input type="checkbox" required /> Confirmo los datos y el estado de esta terminal.
          </label>
        </fieldset>
        {conflict ? (
          <button type="button" className="button" onClick={onSaved}>
            Actualizar registros
          </button>
        ) : (
          <button className="button primary" type="submit" disabled={busy}>
            {busy ? 'Guardando...' : payload ? 'Reintentar registro' : 'Guardar terminal'}
          </button>
        )}
      </form>
    </Modal>
  )
}

function TerminalBindingEditor({
  terminal,
  action,
  onClose,
  onSaved,
}: {
  terminal: Terminal
  action: 'bind' | 'revoke'
  onClose: () => void
  onSaved: () => void
}) {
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
      await api(`pos-terminals/${terminal.id}/binding`, { method: 'POST', body: data })
      setPayload(null)
      onSaved()
    } catch (e) {
      setError(e)
      if (e instanceof ApiError && [401, 403, 404, 419, 422, 429].includes(e.status))
        setPayload(null)
    } finally {
      setBusy(false)
    }
  }
  return (
    <Modal
      title={action === 'bind' ? 'Vincular este navegador' : 'Revocar vinculacion'}
      onClose={onClose}
      locked={busy || (!!payload && !conflict)}
    >
      <p>
        <strong>{terminal.name}</strong>
      </p>
      <p>
        {action === 'bind'
          ? 'Se vinculara este perfil de navegador durante 30 dias y se invalidara la vinculacion anterior de esta terminal. No sustituye el inicio de sesion del empleado.'
          : 'La credencial anterior dejara de identificar esta terminal. No se eliminan pedidos ni se cierran sesiones de empleados.'}
      </p>
      <ErrorNotice error={error} />
      <form
        className="form-stack"
        onSubmit={(event) => {
          event.preventDefault()
          if (busy || conflict) return
          void save(
            payload ?? {
              idempotency_key: crypto.randomUUID(),
              revision: terminal.revision,
              action,
              reason: new FormData(event.currentTarget).get('reason'),
              confirmed: true,
            },
          )
        }}
      >
        <fieldset className="form-stack" disabled={busy || !!payload}>
          <Field label="Motivo de la vinculacion">
            <textarea name="reason" required minLength={3} maxLength={300} />
          </Field>
          <label>
            <input type="checkbox" required /> Confirmo el cambio de vinculacion de esta terminal.
          </label>
        </fieldset>
        {conflict ? (
          <button type="button" className="button" onClick={onSaved}>
            Actualizar terminales
          </button>
        ) : (
          <button className="button primary" disabled={busy}>
            {busy
              ? 'Procesando...'
              : payload
                ? 'Reintentar vinculacion'
                : action === 'bind'
                  ? 'Confirmar vinculacion'
                  : 'Confirmar revocacion'}
          </button>
        )}
      </form>
    </Modal>
  )
}
