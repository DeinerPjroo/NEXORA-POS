import { randomUuid } from '../../lib/uuid'
import { useEffect, useRef, useState } from 'react'
import { Camera, CheckCircle2, ShieldCheck } from 'lucide-react'
import { preparePaymentPhoto } from './payment-photo'

export function CaptureMobilePage() {
  const [secret] = useState(() => window.location.hash.slice(1))
  const selector = window.location.pathname.split('/')[2] ?? ''
  const [state, setState] = useState<'loading' | 'awaiting' | 'received' | 'unavailable'>('loading')
  const [error, setError] = useState('')
  const [file, setFile] = useState<File | null>(null)
  const [preview, setPreview] = useState('')
  const [busy, setBusy] = useState(false)
  const [uncertain, setUncertain] = useState(false)
  const key = useRef(randomUuid())
  const frozen = useRef<FormData | null>(null)
  useEffect(() => {
    window.history.replaceState(null, '', window.location.pathname)
  }, [])
  useEffect(() => {
    if (!file) return
    const url = URL.createObjectURL(file)
    setPreview(url)
    return () => URL.revokeObjectURL(url)
  }, [file])
  async function publicCall(
    path: string,
    body: FormData | Record<string, unknown>,
    signal?: AbortSignal,
  ) {
    const response = await fetch(`/api/v1/capture-public/${encodeURIComponent(selector)}/${path}`, {
      method: 'POST',
      credentials: 'omit',
      signal,
      headers: {
        Accept: 'application/json',
        ...(body instanceof FormData ? {} : { 'Content-Type': 'application/json' }),
      },
      body: body instanceof FormData ? body : JSON.stringify(body),
    })
    const result = await response.json().catch(() => ({}))
    if (!response.ok)
      throw Object.assign(new Error(result.message ?? 'No se pudo enviar la foto.'), {
        status: response.status,
      })
    return result as { data: { status: 'awaiting' | 'received' } }
  }
  useEffect(() => {
    if (!/^[a-f0-9]{64}$/.test(secret)) {
      setState('unavailable')
      setError('Vuelve a escanear el QR de la caja.')
      return
    }
    const abort = new AbortController()
    void publicCall('status', { secret }, abort.signal)
      .then((result) => setState(result.data.status))
      .catch((e) => {
        if (!abort.signal.aborted) {
          setState('unavailable')
          setError(e.message)
        }
      })
    return () => abort.abort()
  }, [secret, selector]) // The fragment stays in memory only; no employee session is created.
  async function choose(input: File | null) {
    if (!input || busy || uncertain) return
    setBusy(true)
    setError('')
    try {
      setFile(await preparePaymentPhoto(input))
    } catch (e) {
      setError(e instanceof Error ? e.message : 'No se pudo preparar la foto.')
    } finally {
      setBusy(false)
    }
  }
  async function send() {
    if (busy || (!file && !frozen.current)) return
    setBusy(true)
    setError('')
    try {
      if (!frozen.current) {
        const data = new FormData()
        data.set('secret', secret)
        data.set('idempotency_key', key.current)
        data.set('image', file!)
        frozen.current = data
      }
      await publicCall('evidence', frozen.current)
      setState('received')
      setUncertain(false)
      setFile(null)
      frozen.current = null
    } catch (e) {
      const problem = e as Error & { status?: number }
      setError(problem.message || 'No hay conexion. Reintenta el mismo envio.')
      const unknown = !problem.status || problem.status >= 500
      setUncertain(unknown)
      if (!unknown) {
        frozen.current = null
        if ([403, 404, 409, 423].includes(problem.status!)) setState('unavailable')
      }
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
          <ShieldCheck size={24} />
        </header>
        {state === 'received' ? (
          <div className="capture-success">
            <CheckCircle2 size={64} />
            <h1>Foto recibida</h1>
            <p>La caja ya puede verla. Puedes cerrar esta pantalla.</p>
            <small>Enviar una foto no confirma una transferencia ni registra un pago.</small>
          </div>
        ) : (
          <>
            <h1>Fotografia del comprobante</h1>
            <p>Comprueba que el importe y la referencia se lean con claridad.</p>
            {state === 'loading' && <p role="status">Comprobando acceso...</p>}
            {state === 'awaiting' && (
              <>
                <fieldset disabled={busy || uncertain}>
                  <label className="capture-camera">
                    <Camera size={34} />
                    <strong>{file ? 'Tomar otra foto' : 'Tomar foto del comprobante'}</strong>
                    <input
                      aria-label="Foto del comprobante"
                      type="file"
                      accept="image/jpeg,image/png,image/webp"
                      capture="environment"
                      onChange={(e) => void choose(e.target.files?.[0] ?? null)}
                    />
                  </label>
                  <label className="capture-gallery">
                    Elegir desde la galeria
                    <input
                      aria-label="Elegir desde la galeria"
                      type="file"
                      accept="image/jpeg,image/png,image/webp"
                      onChange={(e) => void choose(e.target.files?.[0] ?? null)}
                    />
                  </label>
                  {preview && (
                    <img
                      className="capture-photo-preview"
                      src={preview}
                      alt="Vista previa del comprobante"
                    />
                  )}
                </fieldset>
                <button
                  className="button primary"
                  type="button"
                  disabled={busy || (!file && !uncertain)}
                  onClick={() => void send()}
                >
                  {busy
                    ? 'Preparando / enviando...'
                    : uncertain
                      ? 'Reintentar el mismo envio'
                      : 'Enviar fotografia a caja'}
                </button>
              </>
            )}
            {error && (
              <div role="alert" className="notice error">
                {error}
              </div>
            )}
            <p className="small muted">
              Acceso temporal solo para esta foto. No necesitas iniciar sesion ni instalar una
              aplicacion.
            </p>
          </>
        )}
      </section>
    </main>
  )
}
