import { useEffect, useRef, useState } from 'react'
import { createPortal } from 'react-dom'
import { ImagePlus, CheckCircle2 } from 'lucide-react'
import { api, ApiError, errorText } from '../../lib/api'
import { Modal } from '../../components/ui'
import { useCan } from '../auth/SessionProvider'
import type { PaymentMethod } from './types'

type Context = {
  order_id: number
  cash_session_id: number
  amount: string
  instrument_id?: number
  instrument_revision?: number
}
type Frozen = { body: Record<string, unknown>; captureId?: number; file: File; uploadKey: string }
export function PaymentEvidenceControl({
  context,
  method,
  value,
  onChange,
  onBusy,
}: {
  context: Context
  method: PaymentMethod
  value: number | null
  onChange: (id: number) => void
  onBusy: (busy: boolean) => void
}) {
  const can = useCan()
  const [open, setOpen] = useState(false)
  const [file, setFile] = useState<File | null>(null)
  const [preview, setPreview] = useState('')
  const [busy, setBusy] = useState(false)
  const [uncertain, setUncertain] = useState(false)
  const [error, setError] = useState('')
  const frozen = useRef<Frozen | null>(null)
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
    onBusy(open)
    return () => onBusy(false)
  }, [open, onBusy])
  if (
    !can('payments.evidence.upload') ||
    method.kind === 'cash' ||
    method.evidence_available === false ||
    !method.configuration?.evidence_requirement ||
    method.configuration.evidence_requirement === 'off'
  )
    return null
  async function choose(input: File | null) {
    if (!input) return
    setError('')
    setBusy(true)
    try {
      setFile(await preparePaymentPhoto(input))
    } catch (e) {
      setError(errorText(e))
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
        const order = await api<{ data: { revision: number } }>(`orders/${context.order_id}`)
        frozen.current = {
          body: {
            ...context,
            order_revision: order.data.revision,
            payment_method_id: method.id,
            method_revision: method.revision,
            idempotency_key: crypto.randomUUID(),
          },
          file: file!,
          uploadKey: crypto.randomUUID(),
        }
      }
      const dto = frozen.current
      if (!dto.captureId) {
        const created = await api<{ data: { id: number } }>('payment-captures', {
          method: 'POST',
          body: dto.body,
        })
        dto.captureId = created.data.id
      }
      const form = new FormData()
      form.set('idempotency_key', dto.uploadKey)
      form.set('image', dto.file)
      const uploaded = await api<{ data: { id: number } }>(
        `payment-captures/${dto.captureId}/evidence`,
        { method: 'POST', body: form },
      )
      onChange(uploaded.data.id)
      setUncertain(false)
      setOpen(false)
      frozen.current = null
      setFile(null)
    } catch (e) {
      setError(errorText(e))
      const unknown = !(e instanceof ApiError) || e.status === 0 || e.status >= 500
      setUncertain(unknown)
      if (!unknown) frozen.current = null
    } finally {
      setBusy(false)
    }
  }
  return (
    <>
      <button
        type="button"
        className={`button ${value ? 'success' : 'secondary'}`}
        onClick={() => setOpen(true)}
      >
        {value ? <CheckCircle2 size={18} /> : <ImagePlus size={18} />}{' '}
        {value ? 'Comprobante adjunto' : 'Adjuntar comprobante'}
      </button>
      {open &&
        createPortal(
          <Modal
            title="Comprobante del pago"
            onClose={() => setOpen(false)}
            locked={busy || uncertain}
          >
            <p className="muted">
              Adjunta una foto clara. Cargarla no registra el pago ni confirma una transferencia
              bancaria.
            </p>
            <fieldset
              disabled={busy || uncertain}
              onDragOver={(e) => e.preventDefault()}
              onDrop={(e) => {
                e.preventDefault()
                if (!busy && !uncertain) void choose(e.dataTransfer.files[0] ?? null)
              }}
            >
              <label className="button secondary">
                Seleccionar foto o tomar una foto
                <input
                  type="file"
                  accept="image/jpeg,image/png,image/webp"
                  capture="environment"
                  onChange={(e) => void choose(e.target.files?.[0] ?? null)}
                />
              </label>
              <p className="small muted">
                JPEG, PNG o WebP, hasta 2 MiB. Tambien puedes arrastrar la imagen aqui.
              </p>
              {preview && (
                <img
                  src={preview}
                  alt="Vista previa del comprobante"
                  style={{
                    display: 'block',
                    maxWidth: '100%',
                    maxHeight: '42vh',
                    objectFit: 'contain',
                    margin: '12px auto',
                  }}
                />
              )}
            </fieldset>
            {error && (
              <div className="notice error" role="alert">
                {error}
              </div>
            )}
            <button
              type="button"
              className="button primary"
              disabled={busy || (!file && !uncertain)}
              onClick={() => void send()}
            >
              {busy
                ? 'Enviando...'
                : uncertain
                  ? 'Reintentar el mismo envio'
                  : 'Adjuntar a este pago'}
            </button>
          </Modal>,
          document.body,
        )}
    </>
  )
}

export async function preparePaymentPhoto(file: File): Promise<File> {
  if (
    !['image/jpeg', 'image/png', 'image/webp'].includes(file.type) ||
    file.size > 20 * 1024 * 1024
  )
    throw new Error('Selecciona una imagen JPEG, PNG o WebP de hasta 20 MiB.')
  const url = URL.createObjectURL(file)
  try {
    const image = new Image()
    image.src = url
    await image.decode()
    if (image.naturalWidth * image.naturalHeight > 64000000)
      throw new Error('La fotografia es demasiado grande.')
    const scale = Math.min(1, 2400 / Math.max(image.naturalWidth, image.naturalHeight))
    const canvas = document.createElement('canvas')
    canvas.width = Math.max(1, Math.round(image.naturalWidth * scale))
    canvas.height = Math.max(1, Math.round(image.naturalHeight * scale))
    const ctx = canvas.getContext('2d')
    if (!ctx) throw new Error('No se pudo preparar la foto.')
    ctx.fillStyle = '#ffffff'
    ctx.fillRect(0, 0, canvas.width, canvas.height)
    ctx.drawImage(image, 0, 0, canvas.width, canvas.height)
    for (const quality of [0.88, 0.72, 0.55]) {
      const blob = await new Promise<Blob | null>((resolve) =>
        canvas.toBlob(resolve, 'image/jpeg', quality),
      )
      if (blob && blob.size <= 2 * 1024 * 1024)
        return new File([blob], 'comprobante.jpg', { type: 'image/jpeg' })
    }
    throw new Error(
      'La imagen sigue siendo muy pesada. Toma una fotografia mas cercana del comprobante.',
    )
  } finally {
    URL.revokeObjectURL(url)
  }
}
