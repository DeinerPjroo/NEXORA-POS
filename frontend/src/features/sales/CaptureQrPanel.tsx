import { randomUuid } from '../../lib/uuid'
import { useOperationalRealtime } from '../operations/useOperationalRealtime'
import { useEffect, useRef, useState } from 'react'
import { api, ApiError, errorText } from '../../lib/api'
import { Modal } from '../../components/ui'
import type { PaymentMethod } from './types'

type Context = {
  branch_id?: number
  order_id: number
  cash_session_id: number
  amount: string
  instrument_id?: number
  instrument_revision?: number
}
type Qr = { capture_id: number; url: string; svg: string; expires_at: string }
type Frozen = { body: Record<string, unknown>; captureId?: number; issueKey: string }

export function CaptureQrPanel({
  context,
  method,
  onReceived,
  onClose,
}: {
  context: Context
  method: PaymentMethod
  onReceived: (id: number) => void
  onClose: () => void
}) {
  useOperationalRealtime(context.branch_id ? String(context.branch_id) : '', false, 'payments')
  const [qr, setQr] = useState<Qr | null>(null)
  const [busy, setBusy] = useState(false)
  const [uncertain, setUncertain] = useState(false)
  const [error, setError] = useState('')
  const [tick, setTick] = useState(Date.now())
  const frozen = useRef<Frozen | null>(null)
  const closingKey = useRef(randomUuid())
  const [closing, setClosing] = useState(false)
  const received = useRef(onReceived)
  useEffect(() => {
    received.current = onReceived
  }, [onReceived])
  useEffect(() => {
    if (!qr) return
    let stopped = false
    let running = false
    let timer: ReturnType<typeof setTimeout>
    let pending: AbortController | null = null
    const poll = async () => {
      if (stopped || running || document.hidden) return
      running = true
      pending = new AbortController()
      try {
        const result = await api<{ data: { status: string; evidence_id: number | null } }>(
          `payment-captures/${qr.capture_id}`,
          { signal: pending.signal },
        )
        if (!stopped && result.data.status === 'received' && result.data.evidence_id) {
          received.current(result.data.evidence_id)
          return
        }
      } catch (e) {
        if (!stopped) setError(errorText(e))
      } finally {
        running = false
      }
      if (!stopped) timer = setTimeout(() => void poll(), 2000)
    }
    const wake = () => {
      if (!document.hidden) {
        clearTimeout(timer)
        void poll()
      }
    }
    window.addEventListener('nexora:payments-refresh', wake)
    document.addEventListener('visibilitychange', wake)
    void poll()
    const clock = setInterval(() => setTick(Date.now()), 1000)
    return () => {
      window.removeEventListener('nexora:payments-refresh', wake)
      document.removeEventListener('visibilitychange', wake)
      stopped = true
      clearTimeout(timer)
      clearInterval(clock)
      pending?.abort()
    }
  }, [qr])
  async function generate() {
    if (busy) return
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
            capture_channel: 'qr',
            idempotency_key: randomUuid(),
          },
          issueKey: randomUuid(),
        }
      }
      const dto = frozen.current
      if (!dto.captureId) {
        const result = await api<{ data: { id: number } }>('payment-captures', {
          method: 'POST',
          body: dto.body,
        })
        dto.captureId = result.data.id
      }
      const result = await api<{ data: Qr }>(`payment-captures/${dto.captureId}/qr`, {
        method: 'POST',
        body: { idempotency_key: dto.issueKey },
      })
      setTick(Date.now())
      setQr(result.data)
      setUncertain(false)
    } catch (e) {
      setError(errorText(e))
      setUncertain(!(e instanceof ApiError) || e.status === 0 || e.status >= 500)
    } finally {
      setBusy(false)
    }
  }
  async function close() {
    if (busy || uncertain) return
    setBusy(true)
    setClosing(true)
    setError('')
    try {
      if (frozen.current?.captureId)
        await api(`payment-captures/${frozen.current.captureId}/qr/revoke`, {
          method: 'POST',
          body: { idempotency_key: closingKey.current },
        })
      onClose()
    } catch (e) {
      setError(errorText(e))
      setUncertain(!(e instanceof ApiError) || e.status === 0 || e.status >= 500)
    } finally {
      setBusy(false)
    }
  }
  const seconds = qr ? Math.max(0, Math.ceil((new Date(qr.expires_at).getTime() - tick) / 1000)) : 0
  return (
    <Modal title="Nexora Capture" onClose={() => void close()} locked={busy || uncertain}>
      <p className="muted">
        Escanea el QR con tu telefono, toma una foto y enviala. Aparecera automaticamente en este
        pago.
      </p>
      {qr && (
        <>
          <img
            alt="QR temporal de Nexora Capture"
            src={`data:image/svg+xml;charset=utf-8,${encodeURIComponent(qr.svg)}`}
            style={{
              display: 'block',
              width: 288,
              maxWidth: '100%',
              margin: '12px auto',
              background: 'white',
              borderRadius: 12,
            }}
          />
          <p role="status" style={{ textAlign: 'center', fontWeight: 700 }}>
            {seconds
              ? `Vigente ${Math.floor(seconds / 60)}:${String(seconds % 60).padStart(2, '0')} · Esperando fotografia`
              : 'QR vencido'}
          </p>
        </>
      )}
      {error && (
        <div className="notice error" role="alert">
          {error}
        </div>
      )}
      {!qr && (
        <button
          type="button"
          className="button primary"
          disabled={busy}
          onClick={() => void generate()}
        >
          {busy
            ? 'Preparando...'
            : uncertain
              ? 'Reintentar la misma solicitud'
              : 'Generar QR temporal'}
        </button>
      )}
      {qr && uncertain && !closing && (
        <button
          type="button"
          className="button primary"
          disabled={busy}
          onClick={() => void generate()}
        >
          Reintentar la misma generacion
        </button>
      )}
      {qr && (
        <button
          type="button"
          className="button secondary"
          disabled={busy || uncertain}
          onClick={() => {
            if (frozen.current) frozen.current.issueKey = randomUuid()
            void generate()
          }}
        >
          Regenerar QR e invalidar el anterior
        </button>
      )}
      {closing && uncertain && (
        <button
          type="button"
          className="button primary"
          disabled={busy}
          onClick={() => {
            setUncertain(false)
            void (async () => {
              setBusy(true)
              try {
                await api(`payment-captures/${frozen.current!.captureId}/qr/revoke`, {
                  method: 'POST',
                  body: { idempotency_key: closingKey.current },
                })
                onClose()
              } catch (e) {
                setError(errorText(e))
                setUncertain(true)
              } finally {
                setBusy(false)
              }
            })()
          }}
        >
          Reintentar revocacion
        </button>
      )}
      <p className="small muted">
        Acceso de una sola fotografia. No permite consultar pedidos, cuentas bancarias ni registrar
        pagos.
      </p>
    </Modal>
  )
}
