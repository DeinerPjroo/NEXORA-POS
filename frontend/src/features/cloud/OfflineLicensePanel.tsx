import { useEffect, useRef, useState, type FormEvent } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { ErrorNotice, Field, Loading, Modal } from '../../components/ui'
import { ApiError } from '../../lib/api'
import { cloudApi } from './cloud-api'
import './offline-licenses.css'

export const offlineStates: Record<string, string> = {
  unissued: 'Sin emisión',
  unverified: 'Proyección no verificada',
  registered: 'Registrada',
  allocated: 'Presupuesto asignado',
  active: 'Licencia vigente',
  expired: 'Contrato vencido',
  offline_expired: 'Ventana offline agotada',
  scheduled: 'Pendiente de inicio',
  revocation_issued: 'Revocación pendiente de recepción',
  revocation_received: 'Revocación recibida',
  revoked: 'Revocada',
  released: 'Presupuesto liberado',
  quarantined: 'Cuarentena temporal',
  restricted: 'Confianza o evidencia no disponible',
  pending_or_interrupted: 'Recepción pendiente',
  web_only: 'Modalidad Web',
  permanent_not_enabled: 'Licencia permanente no habilitada',
}
export function OfflineState({ state }: { state: string }) {
  return (
    <span className={`offline-state state-${state}`} role="status">
      {offlineStates[state] ?? state}
    </span>
  )
}
export function BudgetMeter({
  label,
  assigned,
  used,
}: {
  label: string
  assigned: number
  used: number
}) {
  return (
    <div className="offline-budget">
      <strong>{label}</strong>
      <span>
        {used} / {assigned} · restantes {Math.max(0, assigned - used)}
      </span>
      <progress
        aria-label={`Consumo ${label}`}
        max={Math.max(1, assigned)}
        value={Math.min(used, Math.max(1, assigned))}
      />
    </div>
  )
}
type Installation = {
  installation_uuid: string
  branch_id: number
  branch_uuid: string
  revision: number
  manifest_revision: number
  state: string
  effective_state: string
  modality: string
  security_hold: boolean
  budgets: string
  held_budgets: string
  revocation_received_at: string | null
  last_issuance: { expires_at: number; offline_deadline: number } | null
}
type Context = {
  policy: { revision?: number; window_seconds?: number; device_limit?: number }
  held_budgets: Record<string, number>
  commercial_revision: number
  windows: number[]
  limit_kinds: string[]
  limits: Record<string, { configured: boolean; unlimited: boolean; limit: number | null }>
  branches: { id: number; name: string }[]
  installations: Installation[]
  installations_total: number
}
type Keys = {
  revision: number
  root_fingerprint: string
  root_public: string
  bundle: string
  keys: { kid: string; public_key: string; state: string }[]
}
type History = {
  history: { revision: number; kid: string; status: string; digest: string; created_at: string }[]
  history_total: number
  receipts: {
    operation_uuid: string
    created_at: string
    result: { verified_receipt?: string; receipt_sha256?: string }
  }[]
}
const actions: Record<string, { label: string; fields: string[]; factor?: boolean }> = {
  'policy.configure': {
    label: 'Configurar ventana offline',
    fields: ['window_seconds', 'device_limit'],
  },
  'installation.register': {
    label: 'Registrar instalación',
    fields: ['installation_uuid', 'branch_id', 'branch_uuid', 'receipt_public'],
  },
  'allocation.configure': { label: 'Asignar presupuestos', fields: ['budgets'] },
  'manifest.issue': { label: 'Emitir / renovar manifiesto', fields: [] },
  'manifest.revoke': { label: 'Revocar licencia', fields: [] },
  'enrollment.prepare': { label: 'Preparar enrolamiento', fields: [], factor: true },
  'enrollment.confirm': {
    label: 'Confirmar prueba de enrolamiento',
    fields: ['enrollment_uuid', 'proof'],
  },
  'revocation.receive': { label: 'Registrar acuse firmado', fields: ['receipt'] },
  'allocation.release': { label: 'Solicitar liberación segura', fields: [], factor: true },
  'key.bootstrap': { label: 'Inicializar custodia experimental', fields: [], factor: true },
  'key.rotate': { label: 'Rotar clave comercial', fields: [], factor: true },
  'key.revoke': { label: 'Revocar clave comercial', fields: ['target_kid'], factor: true },
}
const labels: Record<string, string> = {
  window_seconds: 'Ventana offline autorizada',
  device_limit: 'Cupo global de dispositivos',
  installation_uuid: 'UUID de instalación',
  branch_id: 'Sucursal autorizada',
  branch_uuid: 'UUID de sucursal confirmado',
  receipt_public: 'Clave pública de recibos (base64url)',
  enrollment_uuid: 'UUID de enrolamiento',
  proof: 'Prueba firmada de posesión',
  receipt: 'Acuse firmado de revocación',
  target_kid: 'kid de la clave a revocar',
}
function Command({
  action,
  context,
  installation,
  keys,
  companyId,
  onClose,
  onSaved,
}: {
  action: string
  context?: Context
  installation?: Installation
  keys?: Keys
  companyId: number
  onClose: () => void
  onSaved: (result: unknown) => void
}) {
  const def = actions[action]
  const payload = useRef<Record<string, unknown> | null>(null)
  const [pending, setPending] = useState(false)
  const [error, setError] = useState<unknown>(null)
  const [locked, setLocked] = useState(false)
  async function submit(e: FormEvent<HTMLFormElement>) {
    e.preventDefault()
    if (pending) return
    const fd = new FormData(e.currentTarget)
    if (!payload.current) {
      const data: Record<string, unknown> = {
        operation_id: crypto.randomUUID(),
        reason: fd.get('reason'),
        confirmed: true,
      }
      if (action.startsWith('key.')) {
        data.revision = Number(fd.get('revision'))
        data.target_kid = fd.get('target_kid') || null
      } else if (action === 'installation.register') {
        for (const f of def.fields) data[f] = f === 'branch_id' ? Number(fd.get(f)) : fd.get(f)
      } else if (action === 'policy.configure') {
        data.revision = context?.policy.revision ?? 0
        data.window_seconds = Number(fd.get('window_seconds'))
        data.device_limit = Number(fd.get('device_limit'))
      } else {
        data.installation_uuid = installation?.installation_uuid
        data.revision = installation?.revision
        for (const f of def.fields) if (f !== 'budgets') data[f] = fd.get(f)
      }
      if (action === 'manifest.issue' || action === 'allocation.configure')
        data.commercial_revision = context?.commercial_revision
      if (action === 'allocation.configure') {
        data.policy_revision = context?.policy.revision
        data.budgets = Object.fromEntries(
          (context?.limit_kinds ?? []).map((k) => [k, Number(fd.get(`budget.${k}`))]),
        )
      }
      if (def.factor) {
        data.current_password = fd.get('current_password')
        data.method = fd.get('method')
        data.credential = fd.get('credential')
      }
      payload.current = data
    }
    setPending(true)
    setLocked(true)
    setError(null)
    try {
      const result = await cloudApi<{ data: unknown }>(
        action.startsWith('key.')
          ? `offline/keys/${action.slice(4)}`
          : `companies/${companyId}/offline/actions/${action}`,
        { method: 'POST', body: payload.current },
      )
      onSaved(result.data)
      onClose()
    } catch (err) {
      setError(err)
      if (err instanceof ApiError && [401, 403, 409, 419, 422].includes(err.status)) {
        payload.current = null
        setLocked(false)
      }
    } finally {
      setPending(false)
    }
  }
  const defaults = installation ? (JSON.parse(installation.budgets) as Record<string, number>) : {}
  return (
    <Modal title={def.label} onClose={onClose} locked={pending} className="modal offline-command">
      <p>
        Acción comercial experimental. No concede autoridad financiera ni modifica operaciones del
        restaurante.
      </p>
      {installation && (
        <p className="offline-identity">
          Instalación {installation.installation_uuid} · revisión {installation.revision}
        </p>
      )}
      <ErrorNotice error={error} />
      <form onSubmit={(e) => void submit(e)}>
        <fieldset disabled={pending || locked}>
          {action.startsWith('key.') && (
            <Field label="Revisión del catálogo">
              <input
                name="revision"
                type="number"
                min="0"
                required
                defaultValue={keys?.revision ?? 0}
              />
            </Field>
          )}
          {def.fields.map((f) =>
            f === 'budgets' ? (
              <div className="offline-grid" key={f}>
                {context?.limit_kinds.map((k) => (
                  <Field key={k} label={`Presupuesto ${k}`}>
                    <input
                      name={`budget.${k}`}
                      type="number"
                      min="0"
                      max="1000000"
                      required
                      defaultValue={defaults[k] ?? 0}
                    />
                  </Field>
                ))}
              </div>
            ) : (
              <Field key={f} label={labels[f] ?? f}>
                {f === 'window_seconds' ? (
                  <select name={f} required defaultValue={context?.policy.window_seconds ?? ''}>
                    <option value="" disabled>
                      Selecciona una ventana
                    </option>
                    {context?.windows.map((v) => (
                      <option value={v} key={v}>
                        {v / 3600} horas
                      </option>
                    ))}
                  </select>
                ) : f === 'branch_id' ? (
                  <select name={f} required defaultValue="">
                    <option value="" disabled>
                      Selecciona sucursal
                    </option>
                    {context?.branches.map((b) => (
                      <option key={b.id} value={b.id}>
                        {b.name}
                      </option>
                    ))}
                  </select>
                ) : ['receipt', 'proof'].includes(f) ? (
                  <textarea name={f} required maxLength={10000} rows={4} />
                ) : (
                  <input
                    name={f}
                    type={f === 'device_limit' ? 'number' : 'text'}
                    min={f === 'device_limit' ? 1 : undefined}
                    maxLength={f === 'receipt_public' ? 64 : undefined}
                    required
                    defaultValue={f === 'device_limit' ? context?.policy.device_limit : undefined}
                  />
                )}
              </Field>
            ),
          )}
          {def.factor && (
            <>
              <Field label="Contraseña actual de Cloud">
                <input
                  name="current_password"
                  type="password"
                  autoComplete="current-password"
                  required
                  maxLength={72}
                />
              </Field>
              <Field label="Segundo factor">
                <select name="method">
                  <option value="totp">Aplicación autenticadora</option>
                  <option value="recovery">Código de recuperación</option>
                </select>
              </Field>
              <Field label="Código MFA">
                <input name="credential" autoComplete="one-time-code" required maxLength={80} />
              </Field>
            </>
          )}
          <Field label="Motivo">
            <textarea name="reason" required minLength={3} maxLength={500} />
          </Field>
          <label>
            <input type="checkbox" required /> Confirmo la acción y la instalación seleccionada.
          </label>
        </fieldset>
        <button className="button primary" disabled={pending}>
          {pending ? 'Procesando…' : locked ? 'Reintentar la misma operación' : 'Confirmar acción'}
        </button>
        {locked && !pending && (
          <p>
            La respuesta no se confirmó. El reintento conserva exactamente la operación y sus datos.
          </p>
        )}
      </form>
    </Modal>
  )
}
export function OfflineLicensePanel({
  companyId,
  userId,
  permissions,
}: {
  companyId: number
  userId: number
  permissions: string[]
}) {
  const [open, setOpen] = useState(false)
  const [page, setPage] = useState(1)
  const [branch, setBranch] = useState('')
  const [state, setState] = useState('')
  const [mode, setMode] = useState('')
  const [installationState, setInstallationState] = useState('')
  const changeFilter = (setter: (value: string) => void, value: string) => {
    setter(value)
    setPage(1)
    setSelected(undefined)
  }
  const [selected, setSelected] = useState<Installation>()
  const queryClient = useQueryClient()
  const installationId = selected?.installation_uuid
  const [action, setAction] = useState('')
  const [result, setResult] = useState<unknown>(null)
  const [readError, setReadError] = useState<unknown>(null)
  const [historyPage, setHistoryPage] = useState(1)
  const query = useQuery({
    queryKey: ['cloud', 'offline', companyId, userId, page, branch, state, mode, installationState],
    enabled: open,
    queryFn: ({ signal }) =>
      cloudApi<{ data: Context }>(
        `companies/${companyId}/offline?${new URLSearchParams({ page: String(page), ...(branch ? { branch_id: branch } : {}), ...(state ? { commercial_state: state } : {}), ...(mode ? { modality: mode } : {}), ...(installationState ? { installation_state: installationState } : {}) })}`,
        { signal },
      ),
  })
  const keyQuery = useQuery({
    queryKey: ['cloud', 'offline-keys', userId],
    enabled: open,
    queryFn: ({ signal }) => cloudApi<{ data: Keys }>('offline/keys', { signal }),
  })
  const selectedIsAvailable =
    query.isSuccess &&
    query.data.data.installations.some((i) => i.installation_uuid === installationId)
  const validInstallationId =
    selectedIsAvailable &&
    typeof installationId === 'string' &&
    /^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i.test(
      installationId,
    )
      ? installationId
      : undefined
  useEffect(() => {
    if (selected && query.isSuccess && !selectedIsAvailable) {
      setSelected(undefined)
      setHistoryPage(1)
    }
  }, [selected, query.isSuccess, selectedIsAvailable])
  const history = useQuery({
    queryKey: ['cloud', 'offline-history', companyId, userId, validInstallationId, historyPage],
    enabled: open && !!validInstallationId,
    queryFn: async ({ signal }) => {
      if (!validInstallationId) throw new Error('Selecciona una instalación válida.')
      const response = await cloudApi<{ data: History }>(
        `companies/${companyId}/offline/${validInstallationId}/history?page=${historyPage}`,
        { signal },
      )
      const data = response.data
      if (
        !Array.isArray(data?.history) ||
        !Array.isArray(data?.receipts) ||
        !Number.isSafeInteger(data?.history_total) ||
        data.history_total < 0 ||
        !data.history.every(
          (h) =>
            h &&
            Number.isSafeInteger(h.revision) &&
            ['kid', 'status', 'digest', 'created_at'].every(
              (k) => typeof h[k as keyof typeof h] === 'string',
            ),
        ) ||
        !data.receipts.every(
          (r) =>
            r &&
            typeof r.operation_uuid === 'string' &&
            typeof r.created_at === 'string' &&
            r.result &&
            [r.result.receipt_sha256, r.result.verified_receipt].every(
              (v) => v === undefined || typeof v === 'string',
            ),
        )
      )
        throw new Error('El servidor devolvió un historial comercial inválido.')
      return response
    },
  })
  const c = query.data?.data
  const keys = keyQuery.isError ? undefined : keyQuery.data?.data
  const can = (p: string) => permissions.includes(p)
  const read = async (revision: number) => {
    setReadError(null)
    try {
      if (!validInstallationId || !Number.isSafeInteger(revision) || revision < 1)
        throw new Error('Selecciona una instalación y revisión válidas.')
      setResult(
        (
          await cloudApi<{ data: unknown }>(
            `companies/${companyId}/offline/${validInstallationId}/manifests/${revision}`,
          )
        ).data,
      )
    } catch (e) {
      setReadError(e)
    }
  }
  return (
    <section className="panel offline-admin">
      <button className="cloud-action" aria-expanded={open} onClick={() => setOpen(!open)}>
        Licencias offline
      </button>
      {open && (
        <>
          <header>
            <div>
              <p className="eyebrow">NEXORA CLOUD · LICENCIAS</p>
              <h2>Instalaciones y derechos comerciales</h2>
            </div>
            <button
              onClick={() => {
                void query.refetch()
                void keyQuery.refetch()
              }}
            >
              Actualizar
            </button>
          </header>
          <p className="offline-note">
            Una licencia vigente no habilita un escritor financiero productivo. Laboratorio 6-B4; la
            recepción de una revocación no libera automáticamente presupuestos.
          </p>
          <ErrorNotice error={query.error} />
          {query.isPending ? (
            <Loading />
          ) : (
            c &&
            !query.isError && (
              <>
                <div className="offline-toolbar">
                  <Field label="Sucursal">
                    <select
                      value={branch}
                      onChange={(e) => changeFilter(setBranch, e.target.value)}
                    >
                      <option value="">Todas</option>
                      {c.branches.map((b) => (
                        <option value={b.id} key={b.id}>
                          {b.name}
                        </option>
                      ))}
                    </select>
                  </Field>
                  <Field label="Estado comercial">
                    <select value={state} onChange={(e) => changeFilter(setState, e.target.value)}>
                      <option value="">Todos</option>
                      {Object.entries(offlineStates)
                        .filter(([v]) =>
                          [
                            'active',
                            'expired',
                            'offline_expired',
                            'scheduled',
                            'revoked',
                            'restricted',
                            'web_only',
                            'permanent_not_enabled',
                            'unissued',
                            'unverified',
                          ].includes(v),
                        )
                        .map(([v, l]) => (
                          <option value={v} key={v}>
                            {l}
                          </option>
                        ))}
                    </select>
                  </Field>
                  <Field label="Estado de instalación">
                    <select
                      value={installationState}
                      onChange={(e) => changeFilter(setInstallationState, e.target.value)}
                    >
                      <option value="">Todos</option>
                      {[
                        'registered',
                        'allocated',
                        'active',
                        'revocation_issued',
                        'revocation_received',
                        'released',
                      ].map((v) => (
                        <option key={v} value={v}>
                          {offlineStates[v] ?? v}
                        </option>
                      ))}
                    </select>
                  </Field>
                  <Field label="Modalidad">
                    <select value={mode} onChange={(e) => changeFilter(setMode, e.target.value)}>
                      <option value="">Todas</option>
                      <option value="local_cloud">Local + Cloud</option>
                      <option value="web">Web</option>
                    </select>
                  </Field>
                </div>
                <p className="muted">
                  Filtros globales · {c.installations_total} instalaciones registradas. Empresa
                  seleccionada desde el directorio Cloud. Máximo 100 resultados por página.
                </p>
                {can('cloud.offline.manage') && (
                  <div className="offline-actions">
                    <button onClick={() => setAction('policy.configure')}>
                      Configurar ventana
                    </button>
                    <button onClick={() => setAction('installation.register')}>
                      Registrar instalación
                    </button>
                  </div>
                )}
                <div className="offline-table">
                  <table>
                    <thead>
                      <tr>
                        <th>Instalación / sucursal</th>
                        <th>Estado comercial</th>
                        <th>Vigencia</th>
                        <th>Revisión</th>
                        <th>Detalle</th>
                      </tr>
                    </thead>
                    <tbody>
                      {c.installations.map((i) => (
                        <tr key={i.installation_uuid}>
                          <td>
                            <strong>
                              {c.branches.find((b) => b.id === i.branch_id)?.name ?? i.branch_id}
                            </strong>
                            <small>{i.installation_uuid}</small>
                          </td>
                          <td>
                            <OfflineState state={i.effective_state} />
                            {i.security_hold && <p>Retención de seguridad</p>}
                          </td>
                          <td>
                            {i.last_issuance
                              ? new Date(i.last_issuance.expires_at * 1000).toLocaleString('es-CO')
                              : 'Sin emisión'}
                          </td>
                          <td>{i.manifest_revision}</td>
                          <td>
                            <button
                              onClick={() => {
                                setSelected(i)
                                setHistoryPage(1)
                              }}
                            >
                              Consultar
                            </button>
                          </td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
                {c.installations.length === 0 && (
                  <p>No hay instalaciones registradas en esta empresa.</p>
                )}
                <nav aria-label="Páginas de instalaciones">
                  <button
                    disabled={page === 1}
                    onClick={() => {
                      setSelected(undefined)
                      setPage(page - 1)
                    }}
                  >
                    Anterior
                  </button>
                  <span>Página {page}</span>
                  <button
                    disabled={page * 100 >= c.installations_total}
                    onClick={() => {
                      setSelected(undefined)
                      setPage(page + 1)
                    }}
                  >
                    Siguiente
                  </button>
                </nav>
                <h3>Presupuestos globales reservados</h3>
                <div className="offline-grid">
                  {Object.entries(c.held_budgets).map(([k, v]) => (
                    <article key={k}>
                      <strong>{k}</strong>
                      <p>
                        {v} reservados · límite{' '}
                        {c.limits[k]?.unlimited
                          ? 'Ilimitado contractual; asignaciones finitas'
                          : (c.limits[k]?.limit ?? 'No configurado')}
                      </p>
                    </article>
                  ))}
                </div>
                {selected && !validInstallationId && (
                  <ErrorNotice error={new Error('Selecciona una instalación válida.')} />
                )}
                {selected && validInstallationId && (
                  <section className="offline-detail">
                    <h3>Instalación seleccionada</h3>
                    <p className="offline-identity">{selected.installation_uuid}</p>
                    <OfflineState state={selected.effective_state} />
                    <p>
                      Revocación recibida: {selected.revocation_received_at ?? 'Sin acuse recibido'}
                    </p>
                    <div className="offline-grid">
                      {Object.entries(JSON.parse(selected.budgets) as Record<string, number>).map(
                        ([k, v]) => (
                          <BudgetMeter
                            key={k}
                            label={`${k} · asignado / reservado`}
                            assigned={v}
                            used={
                              (JSON.parse(selected.held_budgets) as Record<string, number>)[k] ?? 0
                            }
                          />
                        ),
                      )}
                    </div>
                    <p>Estas reservas Cloud no son una medición del consumo local.</p>
                    {can('cloud.offline.manage') && (
                      <div className="offline-actions">
                        {[
                          'allocation.configure',
                          'manifest.issue',
                          'manifest.revoke',
                          'enrollment.prepare',
                          'enrollment.confirm',
                          'revocation.receive',
                          ...(can('cloud.offline.release') ? ['allocation.release'] : []),
                        ].map((a) => (
                          <button key={a} onClick={() => setAction(a)}>
                            {actions[a].label}
                          </button>
                        ))}
                      </div>
                    )}
                    <ErrorNotice error={history.error} />
                    {history.isPending ? (
                      <Loading />
                    ) : (
                      history.data &&
                      !history.isError && (
                        <>
                          <h4>Revisiones emitidas</h4>
                          {history.data.data.history.map((h) => (
                            <article className="offline-history" key={h.revision}>
                              <strong>
                                Revisión {h.revision} · {h.status}
                              </strong>
                              <span>{h.kid}</span>
                              <code>{h.digest}</code>
                              <button onClick={() => void read(h.revision)}>
                                Consultar manifiesto público
                              </button>
                            </article>
                          ))}
                          <nav>
                            <button
                              disabled={historyPage === 1}
                              onClick={() => setHistoryPage(historyPage - 1)}
                            >
                              Revisiones anteriores
                            </button>
                            <span>{historyPage}</span>
                            <button
                              disabled={historyPage * 100 >= history.data.data.history_total}
                              onClick={() => setHistoryPage(historyPage + 1)}
                            >
                              Más revisiones
                            </button>
                          </nav>
                          <h4>Acuses verificados</h4>
                          {history.data.data.receipts.length === 0 ? (
                            <p>No hay acuses registrados.</p>
                          ) : (
                            history.data.data.receipts.map((r) => (
                              <details key={r.operation_uuid}>
                                <summary>{r.created_at} · acuse recibido</summary>
                                <p>
                                  {r.result.receipt_sha256 ??
                                    'Hash no conservado en emisión histórica'}
                                </p>
                                <textarea
                                  readOnly
                                  aria-label="Acuse firmado"
                                  value={
                                    r.result.verified_receipt ??
                                    'El acuse firmado original no fue conservado por la versión histórica.'
                                  }
                                />
                              </details>
                            ))
                          )}
                        </>
                      )
                    )}
                  </section>
                )}
              </>
            )
          )}
          <details>
            <summary>Catálogo de claves públicas y custodia</summary>
            <ErrorNotice error={keyQuery.error} />
            {keys && (
              <>
                <p>Revisión {keys.revision} · custodia experimental</p>
                <p className="offline-identity">Huella raíz: {keys.root_fingerprint}</p>
                {keys.keys.map((k) => (
                  <article key={k.kid}>
                    <strong>
                      {k.kid} · {k.state}
                    </strong>
                    <code>{k.public_key}</code>
                  </article>
                ))}
                <details>
                  <summary>Bundle público firmado</summary>
                  <textarea aria-label="Bundle público firmado" readOnly value={keys.bundle} />
                </details>
              </>
            )}
            {can('cloud.offline.keys.manage') && (
              <div className="offline-actions">
                {['key.bootstrap', 'key.rotate', 'key.revoke'].map((a) => (
                  <button onClick={() => setAction(a)} key={a}>
                    {actions[a].label}
                  </button>
                ))}
              </div>
            )}
          </details>
          <ErrorNotice error={readError} />
          {result !== null && (
            <details open>
              <summary>Resultado público de la operación</summary>
              <textarea
                aria-label="Resultado comercial"
                readOnly
                value={JSON.stringify(result, null, 2)}
              />
              <button onClick={() => setResult(null)}>Ocultar resultado</button>
            </details>
          )}
          {action && (
            <Command
              key={action}
              action={action}
              context={c}
              installation={selected}
              keys={keys}
              companyId={companyId}
              onClose={() => setAction('')}
              onSaved={(value) => {
                setResult(value)
                void query.refetch()
                void keyQuery.refetch()
                if (validInstallationId)
                  void queryClient.invalidateQueries({
                    queryKey: ['cloud', 'offline-history', companyId, userId, validInstallationId],
                    refetchType: 'none',
                  })
                setSelected(undefined)
              }}
            />
          )}
        </>
      )}
    </section>
  )
}
