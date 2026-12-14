import { randomUuid } from '../../lib/uuid'
import { useOperationalRealtime } from '../operations/useOperationalRealtime'
import { useEffect, useRef, useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { Smartphone, Plus, XCircle } from 'lucide-react'
import { api, ApiError, errorText } from '../../lib/api'
import { formatMoney } from '../../lib/money'
import { Modal, Field, ErrorNotice } from '../../components/ui'
import { Pagination } from '../catalog/catalog-ui'
import type { CatalogPage } from '../catalog/types'
import { useOperation } from '../operations/useOperation'
import type { PaymentMethod } from './types'

type Device = {
  id: number
  name: string
  active: boolean
  cash_session_id: number
  expires_at: string
  revoked_at: string | null
}
type Context = {
  branch_id?: number
  order_id: number
  cash_session_id: number
  amount: string
  instrument_id?: number
  instrument_revision?: number
}
type Capture = {
  id: number
  status: string
  revision: number
  evidence_id: number | null
  amount: string
  currency: string
  expires_at: string
}
type PairQr = { pairing_id: number; url: string; svg: string; expires_at: string }

export function CaptureDevicePanel({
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
  const client = useQueryClient()
  const [page, setPage] = useState(1)
  const [revoking, setRevoking] = useState<Device | null>(null)
  const [selected, setSelected] = useState<number | null>(null)
  const [pairing, setPairing] = useState(false)
  const [capture, setCapture] = useState<Capture | null>(null)
  const [busy, setBusy] = useState(false)
  const [uncertain, setUncertain] = useState(false)
  const [closing, setClosing] = useState(false)
  const [error, setError] = useState('')
  const frozen = useRef<Record<string, unknown> | null>(null)
  const cancelKey = useRef(randomUuid())
  const received = useRef(onReceived)
  received.current = onReceived
  const devices = useQuery({
    queryKey: ['capture-devices', context.cash_session_id, page],
    queryFn: ({ signal }) =>
      api<CatalogPage<Device>>(
        `capture-devices?cash_session_id=${context.cash_session_id}&page=${page}`,
        { signal },
      ),
    refetchInterval: 5000,
    refetchOnWindowFocus: false,
  })
  const phone = devices.data?.data.find((d) => d.id === selected)
  useEffect(() => {
    if (!capture || closing) return
    let stopped = false
    let running = false
    let timer: ReturnType<typeof setTimeout>
    let controller: AbortController | null = null
    async function poll() {
      if (stopped || running || document.hidden) return
      running = true
      controller = new AbortController()
      try {
        const result = await api<{ data: Capture }>(`payment-captures/${capture!.id}`, {
          signal: controller.signal,
        })
        if (!stopped) {
          setCapture(result.data)
          if (result.data.status === 'received' && result.data.evidence_id) {
            received.current(result.data.evidence_id)
            return
          }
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
    return () => {
      window.removeEventListener('nexora:payments-refresh', wake)
      document.removeEventListener('visibilitychange', wake)
      stopped = true
      clearTimeout(timer)
      controller?.abort()
    }
  }, [capture?.id, closing])
  async function request() {
    if (busy || (!uncertain && !phone?.active)) return
    setBusy(true)
    setError('')
    try {
      if (!frozen.current) {
        if (!phone?.active) {
          setError('Selecciona un telefono vigente.')
          setUncertain(false)
          return
        }
        const order = await api<{ data: { revision: number } }>(`orders/${context.order_id}`)
        frozen.current = {
          ...context,
          order_revision: order.data.revision,
          payment_method_id: method.id,
          method_revision: method.revision,
          capture_channel: 'device',
          capture_device_id: phone.id,
          idempotency_key: randomUuid(),
        }
      }
      const result = await api<{ data: Capture }>('payment-captures', {
        method: 'POST',
        body: frozen.current,
      })
      setCapture(result.data)
      setUncertain(false)
    } catch (e) {
      setError(errorText(e))
      const unknown = !(e instanceof ApiError) || e.status === 0 || e.status >= 500
      setUncertain(unknown)
      if (!unknown) frozen.current = null
    } finally {
      setBusy(false)
    }
  }
  async function close() {
    if (busy || (uncertain && !closing)) return
    setBusy(true)
    setClosing(true)
    setError('')
    try {
      if (capture) {
        const current = await api<{ data: Capture }>(`payment-captures/${capture.id}`)
        if (current.data.status === 'received' && current.data.evidence_id) {
          received.current(current.data.evidence_id)
          return
        }
        if (current.data.status === 'awaiting')
          await api(`payment-captures/${capture.id}/cancel`, {
            method: 'POST',
            body: {
              idempotency_key: cancelKey.current,
              revision: current.data.revision,
              reason: 'Solicitud de fotografia cerrada desde caja',
            },
          })
      }
      onClose()
    } catch (e) {
      setError(errorText(e))
      setUncertain(!(e instanceof ApiError) || e.status === 0 || e.status >= 500)
    } finally {
      setBusy(false)
    }
  }
  return (
    <>
      <Modal
        title="Foto con telefono vinculado"
        onClose={() => void close()}
        locked={busy || uncertain || pairing || !!revoking}
      >
        <p className="muted">
          Elige el telefono que recibira esta solicitud. Su cola conserva las otras solicitudes
          pendientes.
        </p>
        <ErrorNotice error={devices.error} />
        {error && (
          <div className="notice error" role="alert">
            {error}
          </div>
        )}
        <fieldset disabled={busy || uncertain || !!capture || pairing}>
          <button type="button" className="button secondary" onClick={() => setPairing(true)}>
            <Plus size={18} />
            Vincular telefono a la caja
          </button>
          <div className="capture-device-list">
            {devices.data?.data.map((device) => (
              <div
                key={device.id}
                className={`capture-device-row ${selected === device.id ? 'selected' : ''}`}
              >
                <button
                  type="button"
                  disabled={!device.active}
                  onClick={() => setSelected(device.id)}
                >
                  <Smartphone size={20} />
                  <span>
                    <strong>{device.name}</strong>
                    <small>{device.active ? 'Vinculado y vigente' : 'Vinculo finalizado'}</small>
                  </span>
                </button>
                {device.active && (
                  <button
                    type="button"
                    className="icon-button danger"
                    aria-label={`Revocar ${device.name}`}
                    onClick={() => setRevoking(device)}
                  >
                    <XCircle size={20} />
                  </button>
                )}
              </div>
            ))}
          </div>
          {devices.data && (
            <Pagination meta={devices.data.meta} onPage={setPage} pending={devices.isFetching} />
          )}
        </fieldset>
        {capture ? (
          <div className="notice" role="status">
            <strong>{formatMoney(capture.amount, capture.currency)}</strong>
            <p>
              Solicitud enviada a {phone?.name ?? 'el telefono elegido'}. Esperando fotografia...
            </p>
            <small>Solo se adjuntara a este pago. No se registra dinero.</small>
          </div>
        ) : (
          <button
            type="button"
            className="button primary"
            disabled={busy || (!uncertain && !phone?.active)}
            onClick={() => void request()}
          >
            {busy
              ? 'Preparando...'
              : uncertain
                ? 'Reintentar la misma solicitud'
                : 'Solicitar fotografia a este telefono'}
          </button>
        )}
        {closing && uncertain && (
          <button
            type="button"
            className="button primary"
            disabled={busy}
            onClick={() => void close()}
          >
            Reintentar cierre de solicitud
          </button>
        )}
        <p className="small muted">
          Cerrar cancela una solicitud pendiente; no elimina imagenes ya recibidas ni otros pedidos.
        </p>
      </Modal>
      {revoking && (
        <RevokePhoneModal
          device={revoking}
          onClose={() => setRevoking(null)}
          onRevoked={() => {
            setRevoking(null)
            void client.invalidateQueries({
              queryKey: ['capture-devices', context.cash_session_id],
            })
          }}
        />
      )}
      {pairing && (
        <PairPhoneModal
          cashSessionId={context.cash_session_id}
          onClose={() => setPairing(false)}
          onPaired={(device) => {
            setSelected(device.id)
            setPairing(false)
            void client.invalidateQueries({
              queryKey: ['capture-devices', context.cash_session_id],
            })
          }}
        />
      )}
    </>
  )
}

function PairPhoneModal({
  cashSessionId,
  onClose,
  onPaired,
}: {
  cashSessionId: number
  onClose: () => void
  onPaired: (device: Device) => void
}) {
  const [lease, setLease] = useState(240)
  const [qr, setQr] = useState<PairQr | null>(null)
  const [closing, setClosing] = useState(false)
  const [uncertain, setUncertain] = useState(false)
  const [error, setError] = useState('')
  const cancelKey = useRef(randomUuid())
  const paired = useRef(onPaired)
  paired.current = onPaired
  const operation = useOperation<PairQr>('capture-devices/pairing', (result) => setQr(result))
  useEffect(() => {
    if (!qr || closing) return
    let stopped = false
    let timer: ReturnType<typeof setTimeout>
    let controller: AbortController | null = null
    async function poll() {
      controller = new AbortController()
      try {
        const result = await api<{ data: { paired: boolean; device: Device | null } }>(
          `capture-devices/pairings/${qr!.pairing_id}`,
          { signal: controller.signal },
        )
        if (!stopped && result.data.paired && result.data.device) {
          paired.current(result.data.device)
          return
        }
      } catch (e) {
        if (!stopped) setError(errorText(e))
      }
      if (!stopped) timer = setTimeout(() => void poll(), 2000)
    }
    void poll()
    return () => {
      stopped = true
      clearTimeout(timer)
      controller?.abort()
    }
  }, [qr?.pairing_id, closing])
  async function close() {
    if (closing) return
    setClosing(true)
    setError('')
    try {
      if (qr) {
        const result = await api<{ data: { paired: boolean; device: Device | null } }>(
          `capture-devices/pairings/${qr.pairing_id}/revoke`,
          { method: 'POST', body: { idempotency_key: cancelKey.current } },
        )
        if (result.data.paired && result.data.device) {
          onPaired(result.data.device)
          return
        }
      }
      onClose()
    } catch (e) {
      setError(errorText(e))
      setUncertain(!(e instanceof ApiError) || e.status === 0 || e.status >= 500)
    } finally {
      setClosing(false)
    }
  }
  return (
    <Modal
      title="Vincular telefono a caja"
      onClose={() => void close()}
      locked={operation.locked || closing || uncertain}
    >
      <p>
        Escanea este QR desde el telefono. El vinculo permite recibir solicitudes de fotos; no
        permite cobrar ni aprobar transferencias.
      </p>
      <fieldset disabled={operation.locked || closing || !!qr}>
        <Field label="Vigencia maxima del vinculo">
          <select value={lease} onChange={(e) => setLease(Number(e.target.value))}>
            {[60, 120, 240, 480, 720].map((minutes) => (
              <option key={minutes} value={minutes}>
                {minutes / 60} horas
              </option>
            ))}
          </select>
        </Field>
      </fieldset>
      <ErrorNotice error={operation.error} />
      {error && (
        <div className="notice error" role="alert">
          {error}
        </div>
      )}
      {qr ? (
        <>
          <img
            alt="QR para vincular telefono"
            src={`data:image/svg+xml;charset=utf-8,${encodeURIComponent(qr.svg)}`}
            style={{
              display: 'block',
              width: 288,
              maxWidth: '100%',
              margin: '12px auto',
              background: 'white',
            }}
          />
          <p className="small muted">QR temporal de un solo uso. Si vence, cierra y genera otro.</p>
        </>
      ) : (
        <button
          type="button"
          className="button primary"
          disabled={operation.isPending}
          onClick={() => operation.send({ cash_session_id: cashSessionId, lease_minutes: lease })}
        >
          {operation.uncertain ? 'Reintentar la misma vinculacion' : 'Generar QR para vincular'}
        </button>
      )}
      {uncertain && (
        <button
          type="button"
          className="button primary"
          disabled={closing}
          onClick={() => void close()}
        >
          Reintentar revocacion del QR
        </button>
      )}
      <p className="small muted">
        Tambien vence al cerrar caja o finalizar la autorizacion original. No consume una plaza de
        Terminal POS.
      </p>
    </Modal>
  )
}

function RevokePhoneModal({
  device,
  onClose,
  onRevoked,
}: {
  device: Device
  onClose: () => void
  onRevoked: () => void
}) {
  const operation = useOperation(`capture-devices/${device.id}/revoke`, onRevoked)
  return (
    <Modal title="Revocar telefono" onClose={onClose} locked={operation.locked}>
      <p>
        Se quitara el acceso de <strong>{device.name}</strong> a las solicitudes de caja. Sus
        comprobantes se conservan.
      </p>
      <ErrorNotice error={operation.error} />
      <button
        type="button"
        className="button danger"
        disabled={operation.isPending}
        onClick={() => operation.send({})}
      >
        {operation.uncertain ? 'Reintentar la misma revocacion' : 'Revocar acceso de este telefono'}
      </button>
    </Modal>
  )
}
