import { useEffect, useState, type FormEvent } from 'react'
import { CheckCircle2, Send } from 'lucide-react'
import { ApiError } from '../../lib/api'
import { randomUuid } from '../../lib/uuid'
import { businessTypes, publicApi, type PublicPlan } from './types'

export function DemoForm({
  plans,
  planId,
  policy,
  preview,
}: {
  plans: PublicPlan[]
  planId: string
  policy: string | null
  preview: boolean
}) {
  const [interest, setInterest] = useState(planId)
  const [token, setToken] = useState('')
  const [ready, setReady] = useState(false)
  const [pending, setPending] = useState(false)
  const [payload, setPayload] = useState<Record<string, unknown> | null>(null)
  const [error, setError] = useState('')
  const [success, setSuccess] = useState(false)
  useEffect(() => {
    if (!policy || preview) return
    const controller = new AbortController()
    void publicApi<{ token: string; policy_hash: string }>(
      'inquiry-challenge',
      undefined,
      controller.signal,
    )
      .then((r) => {
        if (r.policy_hash !== policy) {
          setToken('')
          setError('Las políticas cambiaron. Recarga la página antes de enviar.')
        } else setToken(r.token)
      })
      .catch((e) => {
        if (!controller.signal.aborted) setError(String(e.message))
      })
    return () => controller.abort()
  }, [policy, preview])
  useEffect(() => {
    if (!payload && !pending) setInterest(planId)
  }, [planId, payload, pending])
  useEffect(() => {
    setReady(false)
    if (!token) return
    const timer = setTimeout(() => setReady(true), 2100)
    return () => clearTimeout(timer)
  }, [token])
  async function submit(e: FormEvent<HTMLFormElement>) {
    e.preventDefault()
    const f = new FormData(e.currentTarget)
    const dto = payload ?? {
      ...Object.fromEntries(f.entries()),
      request_key: randomUuid(),
      token,
      policy_hash: policy,
      branches: Number(f.get('branches')),
      consent: f.get('consent') === 'on',
      plan_id: f.get('plan_id') || null,
    }
    setPayload(dto)
    setPending(true)
    setError('')
    try {
      await publicApi('inquiries', dto)
      setSuccess(true)
      setPayload(null)
    } catch (err) {
      setError(
        err instanceof Error ? err.message : 'No se pudo enviar. Conserva tus datos y reintenta.',
      )
      if (err instanceof ApiError && [409, 422, 429].includes(err.status)) {
        setPayload(null)
        void publicApi<{ token: string; policy_hash: string }>('inquiry-challenge')
          .then((r) => {
            if (r.policy_hash !== policy) {
              setToken('')
              setError('Las políticas cambiaron. Recarga la página antes de enviar.')
            } else setToken(r.token)
          })
          .catch(() => setToken(''))
      }
    } finally {
      setPending(false)
    }
  }
  if (success)
    return (
      <div className="commercial-success" role="status">
        <CheckCircle2 size={38} />
        <h3>Ya tenemos tu solicitud.</h3>
        <p>
          Quedó registrada para seguimiento comercial. No se ha creado una cuenta ni contratado un
          plan.
        </p>
      </div>
    )
  return (
    <form className="commercial-form" onSubmit={submit} aria-label="Solicitud de demostración">
      <h3>Cuéntanos sobre tu restaurante</h3>
      {!policy && (
        <p className="commercial-notice">
          La recepción de solicitudes estará disponible cuando se publiquen las políticas de
          privacidad y tratamiento de datos aprobadas.
        </p>
      )}
      {preview && (
        <p className="commercial-notice">Vista previa: este formulario no envía solicitudes.</p>
      )}
      {error && (
        <p role="alert" className="commercial-error">
          {error}
        </p>
      )}
      <fieldset disabled={pending || !!payload || !policy || preview}>
        <div className="commercial-form-grid">
          <label>
            Nombre completo
            <input name="name" autoComplete="name" required minLength={2} maxLength={120} />
          </label>
          <label>
            Nombre del establecimiento
            <input
              name="establishment"
              autoComplete="organization"
              required
              minLength={2}
              maxLength={160}
            />
          </label>
          <label>
            Tipo de negocio
            <select name="business_type">
              {Object.entries(businessTypes).map(([id, label]) => (
                <option key={id} value={id}>
                  {label}
                </option>
              ))}
            </select>
          </label>
          <label>
            Sucursales aproximadas
            <input name="branches" type="number" min="1" max="10000" defaultValue="1" required />
          </label>
          <label>
            Ciudad
            <input name="city" autoComplete="address-level2" required maxLength={100} />
          </label>
          <label>
            Departamento
            <input name="department" autoComplete="address-level1" required maxLength={100} />
          </label>
          <label>
            Correo electrónico
            <input name="email" type="email" autoComplete="email" required maxLength={150} />
          </label>
          <label>
            Teléfono o WhatsApp
            <input
              name="phone"
              type="tel"
              autoComplete="tel"
              required
              pattern="[+0-9 ()-]{7,24}"
              maxLength={24}
            />
          </label>
        </div>
        <label>
          Plan de interés, opcional
          <select
            name="plan_id"
            value={plans.some((p) => p.id === interest) ? interest : ''}
            onChange={(e) => setInterest(e.target.value)}
          >
            <option value="">Quiero asesoría para elegir</option>
            {plans.map((p) => (
              <option key={p.id} value={p.id}>
                {p.name}
              </option>
            ))}
          </select>
        </label>
        <label>
          Mensaje adicional
          <textarea name="message" rows={3} maxLength={2000} />
        </label>
        <label className="commercial-honeypot" aria-hidden="true">
          Sitio web
          <input name="website" tabIndex={-1} autoComplete="off" />
        </label>
        <label className="commercial-consent">
          <input name="consent" type="checkbox" required />
          <span>
            Autorizo el tratamiento de mis datos para atender esta solicitud, según la{' '}
            <a href="/legal/privacidad" target="_blank" rel="noopener">
              política de privacidad
            </a>{' '}
            y el{' '}
            <a href="/legal/tratamiento" target="_blank" rel="noopener">
              tratamiento de datos personales
            </a>
            .
          </span>
        </label>
      </fieldset>
      {payload && (
        <p role="status">
          La respuesta aún no está confirmada. Reintenta la misma solicitud para evitar duplicados.
        </p>
      )}
      <button
        className="commercial-button"
        disabled={pending || !token || !ready || !policy || preview}
      >
        <Send size={17} />
        {pending ? 'Enviando…' : payload ? 'Reintentar solicitud' : 'Solicitar demostración'}
      </button>
    </form>
  )
}
