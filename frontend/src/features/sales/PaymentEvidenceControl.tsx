import { randomUuid } from '../../lib/uuid'
import { CaptureDevicePanel } from './CaptureDevicePanel'
import { preparePaymentPhoto } from './payment-photo'
import { CaptureQrPanel } from './CaptureQrPanel'
import { useEffect, useRef, useState } from 'react'
import { createPortal } from 'react-dom'
import { ImagePlus, CheckCircle2 } from 'lucide-react'
import { api, ApiError, errorText } from '../../lib/api'
import { Modal } from '../../components/ui'
import { useCan } from '../auth/SessionProvider'
import type { PaymentMethod } from './types'

type Context = {
  branch_id?: number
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
  const [deviceMode, setDeviceMode] = useState(false)
  const [qrMode, setQrMode] = useState(false)
  const [viewing, setViewing] = useState(false)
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
    onBusy(open || viewing)
    return () => onBusy(false)
  }, [open, viewing, onBusy])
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
            idempotency_key: randomUuid(),
          },
          file: file!,
          uploadKey: randomUuid(),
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
      {method.configuration?.evidence_upload !== false && (
        <button
          type="button"
          className={`button ${value ? 'success' : 'secondary'}`}
          onClick={() => {
            setQrMode(false)
            setDeviceMode(false)
            setOpen(true)
          }}
        >
          {value ? <CheckCircle2 size={18} /> : <ImagePlus size={18} />}{' '}
          {value ? 'Comprobante adjunto' : 'Adjuntar comprobante'}
        </button>
      )}
      {method.configuration?.evidence_qr && method.capture_qr_available !== false && (
        <button
          type="button"
          className="button secondary"
          onClick={() => {
            setQrMode(true)
            setDeviceMode(false)
            setOpen(true)
          }}
        >
          Foto desde el telefono (QR)
        </button>
      )}
      {method.configuration?.evidence_device && method.capture_devices_available !== false && (
        <button
          type="button"
          className="button secondary"
          onClick={() => {
            setDeviceMode(true)
            setQrMode(false)
            setOpen(true)
          }}
        >
          Foto con telefono vinculado
        </button>
      )}
      {open &&
        deviceMode &&
        createPortal(
          <CaptureDevicePanel
            context={context}
            method={method}
            onReceived={(id) => {
              onChange(id)
              setOpen(false)
            }}
            onClose={() => setOpen(false)}
          />,
          document.body,
        )}
      {value && (
        <button type="button" className="text-button" onClick={() => setViewing(true)}>
          <img
            src={`/api/v1/payment-evidence/${value}`}
            alt="Comprobante recibido"
            style={{ width: 54, height: 64, objectFit: 'cover', borderRadius: 8 }}
          />{' '}
          Ver fotografia recibida
        </button>
      )}
      {viewing &&
        createPortal(
          <Modal title="Comprobante recibido" onClose={() => setViewing(false)}>
            <img
              src={`/api/v1/payment-evidence/${value}`}
              alt="Fotografia recibida del comprobante"
              style={{
                maxWidth: '100%',
                maxHeight: '68vh',
                display: 'block',
                margin: 'auto',
                objectFit: 'contain',
              }}
            />
            <p className="small muted">
              Evidencia del operador. No equivale a confirmacion bancaria.
            </p>
          </Modal>,
          document.body,
        )}
      {open &&
        qrMode &&
        createPortal(
          <CaptureQrPanel
            context={context}
            method={method}
            onReceived={(id) => {
              onChange(id)
              setOpen(false)
            }}
            onClose={() => setOpen(false)}
          />,
          document.body,
        )}
      {open &&
        !deviceMode &&
        !qrMode &&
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
