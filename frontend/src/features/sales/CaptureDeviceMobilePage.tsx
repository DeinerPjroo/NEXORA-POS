import { randomUuid } from '../../lib/uuid'
import { useCaptureDeviceRealtime } from './useCaptureDeviceRealtime'
import { useEffect, useRef, useState } from 'react'
import { Camera, CheckCircle2, Smartphone } from 'lucide-react'
import { ApiError, errorText } from '../../lib/api'
import { formatMoney } from '../../lib/money'
import { captureDeviceApi } from './capture-device-api'
import { preparePaymentPhoto } from './payment-photo'

type Job = {
  public_id: string
  amount: string
  currency: string
  created_at: string
  expires_at: string
}
type Queue = {
  device: { name: string; expires_at: string }
  requests: Job[]
  next_cursor: number | null
}

export function CaptureDevicePairPage() {
  const [secret] = useState(() => location.hash.slice(1))
  const selector = location.pathname.split('/')[2] ?? ''
  const [name, setName] = useState('Telefono de caja')
  const [busy, setBusy] = useState(false)
  const [uncertain, setUncertain] = useState(false)
  const [error, setError] = useState('')
  const frozen = useRef<Record<string, unknown> | null>(null)
  useEffect(() => {
    history.replaceState(null, '', location.pathname)
  }, [])
  async function pair() {
    if (busy) return
    setBusy(true)
    setError('')
    try {
      frozen.current ??= { secret, name: name.trim(), idempotency_key: randomUuid() }
      await captureDeviceApi(`pair/${encodeURIComponent(selector)}`, frozen.current)
      location.replace('/captura-vinculada')
    } catch (e) {
      setError(errorText(e))
      setUncertain(!(e instanceof ApiError) || e.status === 0 || e.status >= 500)
      if (e instanceof ApiError && e.status > 0 && e.status < 500) frozen.current = null
    } finally {
      setBusy(false)
    }
  }
  return (
    <main className="capture-mobile-page">
      <section className="capture-mobile-card">
        <header>
          <span className="capture-brand">
            NEXORA <strong>CAPTURE</strong>
          </span>
          <Smartphone size={24} />
        </header>
        <h1>Vincular este telefono</h1>
        <p>
          Recibe solicitudes de fotografias durante la jornada de caja. Este acceso no permite
          cobrar ni aprobar transferencias.
        </p>
        <fieldset disabled={busy || uncertain}>
          <label>
            Nombre para reconocer este telefono
            <input
              aria-label="Nombre del telefono"
              maxLength={60}
              value={name}
              onChange={(e) => setName(e.target.value)}
            />
          </label>
        </fieldset>
        {error && (
          <div className="notice error" role="alert">
            {error}
          </div>
        )}
        <button
          className="button primary"
          disabled={busy || name.trim().length < 2 || !/^[a-f0-9]{64}$/.test(secret)}
          onClick={() => void pair()}
        >
          {busy
            ? 'Vinculando...'
            : uncertain
              ? 'Reintentar la misma vinculacion'
              : 'Vincular a la caja'}
        </button>
        <p className="small muted">
          El vinculo vence por plazo, revocacion o al cerrar la caja. Mantiene una sesion auxiliar
          independiente.
        </p>
      </section>
    </main>
  )
}

export function CaptureDeviceMobilePage() {
  const [queue, setQueue] = useState<Queue | null>(null)
  const [connectionError, setConnectionError] = useState('')
  const [cursor, setCursor] = useState(0)
  const [refresh, setRefresh] = useState(0)
  const [error, setError] = useState('')
  const [closed, setClosed] = useState(false)
  const realtimeConnected = useCaptureDeviceRealtime(!closed, () =>
    setRefresh((value) => value + 1),
  )
  const [selected, setSelected] = useState<Job | null>(null)
  const [file, setFile] = useState<File | null>(null)
  const [preview, setPreview] = useState('')
  const [busy, setBusy] = useState(false)
  const [uncertain, setUncertain] = useState(false)
  const [received, setReceived] = useState(false)
  const frozen = useRef<FormData | null>(null)
  useEffect(() => {
    if (!file) {
      setPreview('')
      return
    }
    const url = URL.createObjectURL(file)
    setPreview(url)
    return () => URL.revokeObjectURL(url)
  }, [file])
  useEffect(() => {
    if (closed) return
    let stopped = false
    let running = false
    let timer: ReturnType<typeof setTimeout> | undefined
    let controller: AbortController | null = null
    async function poll() {
      if (stopped || running || document.hidden) return
      running = true
      controller = new AbortController()
      try {
        const result = await captureDeviceApi<{ data: Queue }>(
          `device/queue?after=${cursor}`,
          undefined,
          controller.signal,
        )
        if (!stopped) {
          setQueue(result.data)
          setConnectionError('')
        }
      } catch (e) {
        if (!stopped) {
          setConnectionError(errorText(e))
          if (e instanceof ApiError && [401, 403, 404, 409].includes(e.status)) setClosed(true)
        }
      } finally {
        running = false
        if (!stopped) timer = setTimeout(() => void poll(), 5000)
      }
    }
    const visible = () => {
      if (!document.hidden) {
        clearTimeout(timer)
        void poll()
      }
    }
    document.addEventListener('visibilitychange', visible)
    void poll()
    return () => {
      stopped = true
      clearTimeout(timer)
      controller?.abort()
      document.removeEventListener('visibilitychange', visible)
    }
  }, [cursor, refresh, closed])
  async function choose(input: File | null) {
    if (!input || busy || uncertain) return
    setBusy(true)
    setError('')
    try {
      setFile(await preparePaymentPhoto(input))
    } catch (e) {
      setError(errorText(e))
    } finally {
      setBusy(false)
    }
  }
  async function send() {
    if (!selected || busy || (!file && !frozen.current)) return
    setBusy(true)
    setError('')
    try {
      if (!frozen.current) {
        const form = new FormData()
        form.set('idempotency_key', randomUuid())
        form.set('image', file!)
        frozen.current = form
      }
      await captureDeviceApi(`device/requests/${selected.public_id}/evidence`, frozen.current)
      frozen.current = null
      setFile(null)
      setSelected(null)
      setUncertain(false)
      setReceived(true)
      setCursor(0)
      setRefresh((v) => v + 1)
    } catch (e) {
      setError(errorText(e))
      const unknown = !(e instanceof ApiError) || e.status === 0 || e.status >= 500
      setUncertain(unknown)
      if (!unknown) frozen.current = null
    } finally {
      setBusy(false)
    }
  }
  const pending =
    !!selected && !!queue?.requests.some((job) => job.public_id === selected.public_id)
  return (
    <main className="capture-mobile-page">
      <section className="capture-mobile-card">
        <header>
          <span className="capture-brand">
            NEXORA <strong>CAPTURE</strong>
          </span>
          <Smartphone size={24} />
        </header>
        <h1>{queue?.device.name ?? 'Solicitudes de caja'}</h1>
        {received && (
          <p className="notice success" role="status">
            <CheckCircle2 size={20} /> Fotografia recibida en caja.
          </p>
        )}
        {(error || connectionError) && (
          <div className="notice error" role="alert">
            {error || connectionError}
          </div>
        )}
        {!closed && (
          <p className="small muted" role="status" aria-label="Conexion Capture">
            {realtimeConnected
              ? 'Conectado en tiempo real'
              : 'Actualizacion automatica cada 5 segundos'}
          </p>
        )}
        {closed ? (
          <p>La vinculacion termino. Solicita un nuevo QR en la caja.</p>
        ) : selected ? (
          <>
            <h2>{formatMoney(selected.amount, selected.currency)}</h2>
            <p>Fotografia para esta solicitud. No registra un pago.</p>
            {!pending && !uncertain && (
              <p className="notice">
                Esta solicitud ya no esta pendiente. Vuelve a la lista para actualizar.
              </p>
            )}
            <fieldset disabled={busy || uncertain || !pending}>
              <label className="capture-camera">
                <Camera size={32} />
                <strong>Tomar foto del comprobante</strong>
                <input
                  aria-label="Foto para la solicitud"
                  type="file"
                  accept="image/jpeg,image/png,image/webp"
                  capture="environment"
                  onChange={(e) => void choose(e.target.files?.[0] ?? null)}
                />
              </label>
              <label className="capture-gallery">
                Elegir de la galeria
                <input
                  type="file"
                  accept="image/jpeg,image/png,image/webp"
                  onChange={(e) => void choose(e.target.files?.[0] ?? null)}
                />
              </label>
              {preview && (
                <img
                  className="capture-photo-preview"
                  src={preview}
                  alt="Vista previa de esta solicitud"
                />
              )}
            </fieldset>
            <button
              className="button primary"
              disabled={busy || (!uncertain && (!file || !pending))}
              onClick={() => void send()}
            >
              {busy
                ? 'Enviando...'
                : uncertain
                  ? 'Reintentar el mismo envio'
                  : 'Enviar esta fotografia'}
            </button>
            <button
              className="button secondary"
              disabled={busy || uncertain}
              onClick={() => {
                setSelected(null)
                setFile(null)
                setError('')
              }}
            >
              Volver a solicitudes{file ? ' y descartar foto local' : ''}
            </button>
          </>
        ) : (
          <>
            <p className="muted">
              Selecciona la solicitud correspondiente. Las nuevas solicitudes se agregan a la cola.
            </p>
            <div className="capture-request-list">
              {queue?.requests.map((job, index) => (
                <button
                  key={job.public_id}
                  className="capture-request"
                  onClick={() => {
                    setSelected(job)
                    setReceived(false)
                    setError('')
                  }}
                >
                  <span>Solicitud {index + 1}</span>
                  <strong>{formatMoney(job.amount, job.currency)}</strong>
                  <small>Fotografiar comprobante</small>
                </button>
              ))}
            </div>
            {queue && queue.requests.length === 0 && (
              <p className="notice" role="status">
                Esperando solicitudes de la caja...
              </p>
            )}
            {cursor > 0 && (
              <button className="button secondary" onClick={() => setCursor(0)}>
                Primeras solicitudes
              </button>
            )}
            {queue?.next_cursor && (
              <button className="button secondary" onClick={() => setCursor(queue.next_cursor!)}>
                Siguientes solicitudes
              </button>
            )}
          </>
        )}
        <p className="small muted">
          Mantener esta pantalla abierta. Se actualiza al volver a ella; no recibe avisos con el
          navegador cerrado.
        </p>
      </section>
    </main>
  )
}
