import { useState, type FormEvent } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { ErrorNotice, Field, Loading } from '../../components/ui'
import { cloudApi } from './cloud-api'

type State = { enabled: boolean; revision: number; recovery_remaining: number }
type Result = State & {
  qr_image?: string
  secret?: string
  pending_id?: string
  recovery_codes?: string[]
}
export function CloudSecurity({ userId }: { userId: number }) {
  const client = useQueryClient()
  const key = ['cloud', 'mfa', userId]
  const query = useQuery({ queryKey: key, queryFn: () => cloudApi<State>('mfa') })
  const [setup, setSetup] = useState<Result | null>(null)
  const [codes, setCodes] = useState<string[]>([])
  const [pending, setPending] = useState(false)
  const [error, setError] = useState<unknown>(null)
  async function submit(e: FormEvent<HTMLFormElement>) {
    e.preventDefault()
    if (pending || !query.data) return
    const form = e.currentTarget,
      data = new FormData(form),
      action = String(data.get('action') ?? (setup ? 'enable' : 'begin'))
    if (action === 'disable' && !confirm('¿Desactivar MFA de tu cuenta de plataforma?')) return
    setPending(true)
    setError(null)
    setCodes([])
    try {
      const r = await cloudApi<Result>('mfa/' + action, {
        method: 'POST',
        body: {
          revision: query.data.revision,
          current_password: data.get('password'),
          ...(action !== 'begin'
            ? { credential: data.get('credential'), method: data.get('method') ?? 'totp' }
            : {}),
          ...(setup ? { pending_id: setup.pending_id } : {}),
        },
      })
      client.setQueryData(key, {
        enabled: r.enabled,
        revision: r.revision,
        recovery_remaining: r.recovery_remaining,
      })
      setSetup(action === 'begin' ? r : null)
      setCodes(r.recovery_codes ?? [])
      form.reset()
    } catch (e) {
      setError(e)
    } finally {
      setPending(false)
    }
  }
  if (query.isPending) return <Loading />
  return (
    <section className="panel">
      <h1>Seguridad de Nexora Cloud</h1>
      <p>MFA protege tu cuenta de plataforma y conserva separados los accesos del restaurante.</p>
      <ErrorNotice error={error ?? query.error} />
      <button
        type="button"
        disabled={pending || query.isFetching}
        onClick={() => {
          setSetup(null)
          setCodes([])
          setError(null)
          void query.refetch()
        }}
      >
        Actualizar estado
      </button>
      {query.data && (
        <>
          <p>
            <strong>{query.data.enabled ? 'MFA activo' : 'MFA sin activar'}</strong> ·
            Recuperaciones disponibles: {query.data.recovery_remaining}
          </p>
          {setup && (
            <div>
              <img
                src={setup.qr_image}
                alt="QR para tu aplicación autenticadora"
                width={240}
                style={{ maxWidth: '100%' }}
              />
              <p>Escanea el QR con tu autenticador. También puedes introducir esta clave:</p>
              <code style={{ overflowWrap: 'anywhere' }}>{setup.secret}</code>
              <p>Confirma con un código nuevo antes de 10 minutos.</p>
            </div>
          )}
          <form onSubmit={(e) => void submit(e)}>
            <Field label="Contraseña actual de plataforma">
              <input
                name="password"
                type="password"
                autoComplete="current-password"
                required
                disabled={pending}
              />
            </Field>
            {(setup || query.data.enabled) && (
              <>
                <Field label="Código de verificación">
                  <input
                    name="credential"
                    autoComplete="one-time-code"
                    required
                    maxLength={80}
                    disabled={pending}
                  />
                </Field>
                {query.data.enabled && (
                  <>
                    <Field label="Método">
                      <select name="method">
                        <option value="totp">Aplicación autenticadora</option>
                        <option value="recovery">Código de recuperación</option>
                      </select>
                    </Field>
                    <Field label="Acción">
                      <select name="action">
                        <option value="renew">Renovar códigos de recuperación</option>
                        <option value="disable">Desactivar MFA</option>
                      </select>
                    </Field>
                  </>
                )}
              </>
            )}
            <button className="button primary" disabled={pending}>
              {pending
                ? 'Verificando...'
                : setup
                  ? 'Confirmar activación'
                  : query.data.enabled
                    ? 'Confirmar cambio'
                    : 'Configurar MFA'}
            </button>
          </form>
        </>
      )}
      {codes.length > 0 && (
        <div role="status">
          <h2>Guarda tus códigos de recuperación</h2>
          <p>
            Se muestran una sola vez. Cada código sirve para un acceso; guárdalos fuera de este
            equipo.
          </p>
          <pre style={{ overflowWrap: 'anywhere', whiteSpace: 'pre-wrap' }}>{codes.join('\n')}</pre>
          <button type="button" onClick={() => setCodes([])}>
            Ya los guardé
          </button>
        </div>
      )}
    </section>
  )
}
