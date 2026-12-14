import { PaymentEvidenceExport } from './PaymentEvidenceExport'
import { useOperationalRealtime } from '../operations/useOperationalRealtime'
import { PaymentOperationsReportPanel } from './PaymentOperationsReportPanel'
import { useEffect, useRef, useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { CheckCircle2, Clock3, RefreshCw, ShieldCheck, XCircle } from 'lucide-react'
import { api } from '../../lib/api'
import { formatMoney } from '../../lib/money'
import { ErrorNotice, Field, Loading, Modal, PageTitle, Submit } from '../../components/ui'
import { useCan, useSession } from '../auth/SessionProvider'
import { Pagination } from '../catalog/catalog-ui'
import type { CatalogPage } from '../catalog/types'
import { useOperation } from '../operations/useOperation'
import { OperationNotice } from '../operations/OperationNotice'
import { useOperationContext } from '../operations/OperationalBranchPicker'
import type { Sale } from './types'
import './payment-verifications.css'

export type PaymentVerification = {
  id: number
  public_id: string
  branch_id: number
  order_id: number
  sale_id: number | null
  resolved_sale_id: number | null
  cash_session_id: number
  created_by: number
  resolved_by: number | null
  source_mode: 'collect' | 'add'
  status: 'pending' | 'approved' | 'rejected' | 'cancelled'
  revision: number
  amount: string
  currency: string
  created_at: string
  summary: {
    separate_approver: boolean
    lines: {
      amount: string
      method_name: string
      method_kind: string
      reference?: string | null
      evidence_id?: number
      account_id?: number
      instrument?: { name: string } | null
    }[]
  }
  events?: {
    action: string
    revision: number
    actor_id: number
    reason: string | null
    created_at: string
  }[]
}
const states = {
  pending: 'Pendiente',
  approved: 'Aprobado',
  rejected: 'Rechazado',
  cancelled: 'Cancelado',
}

export function PaymentVerificationPending({
  request,
  onPaid,
  onReleased,
}: {
  request: PaymentVerification
  onPaid: (sale: Sale) => void
  onReleased: () => void
}) {
  const { screenBlocked } = useSession()
  const finished = useRef(false)
  const query = useQuery({
    queryKey: ['payment-verification', request.id],
    queryFn: ({ signal }) =>
      api<{ data: PaymentVerification; sale: Sale | null }>(`payment-verifications/${request.id}`, {
        signal,
      }),
    refetchInterval: screenBlocked ? false : 3000,
    enabled: !screenBlocked,
  })
  useEffect(() => {
    if (query.data?.data.status === 'approved' && query.data.sale && !finished.current) {
      finished.current = true
      onPaid(query.data.sale)
    }
  }, [query.data, onPaid])
  const current = query.data?.data ?? request
  return (
    <section className="verification-wait panel" aria-label="Pago pendiente de verificacion">
      <ShieldCheck size={36} />
      <h2>{states[current.status]}</h2>
      <strong className="verification-amount">
        {formatMoney(current.amount, current.currency)}
      </strong>
      <p>
        Pedido #{current.order_id} | Solicitud #{current.id}
      </p>
      <p>
        {current.status === 'pending'
          ? 'En espera de una persona autorizada. Este importe todavia no esta cobrado.'
          : 'La solicitud se resolvio. Puedes revisar el pedido.'}
      </p>
      <ErrorNotice error={query.error} />
      <button
        type="button"
        className="button secondary"
        onClick={() => void query.refetch()}
        disabled={query.isFetching || screenBlocked}
      >
        <RefreshCw size={16} />
        Actualizar
      </button>
      <VerificationActions request={current} onResolved={() => void query.refetch()} />
      {['rejected', 'cancelled'].includes(current.status) && (
        <button type="button" className="button primary" onClick={onReleased}>
          Volver al cobro
        </button>
      )}
    </section>
  )
}

export function VerificationActions({
  request,
  onResolved,
}: {
  request: PaymentVerification
  onResolved: () => void
}) {
  const can = useCan()
  const { session, screenBlocked } = useSession()
  const [action, setAction] = useState<'approve' | 'reject' | 'cancel' | null>(null)
  if (request.status !== 'pending') return null
  const own = session?.user.id === request.created_by
  return (
    <div className="verification-actions" data-screen-blocked={screenBlocked} inert={screenBlocked}>
      {can('payments.verification.view') &&
        can('payments.verification.approve') &&
        can('sales.collect') &&
        (!own || !request.summary.separate_approver) && (
          <button type="button" className="button primary" onClick={() => setAction('approve')}>
            <CheckCircle2 size={18} />
            Aprobar pago
          </button>
        )}
      {can('payments.verification.view') && can('payments.verification.reject') && (
        <button type="button" className="button danger" onClick={() => setAction('reject')}>
          <XCircle size={18} />
          Rechazar
        </button>
      )}
      {((own && can('payments.verification.request')) ||
        (can('payments.verification.view') && can('payments.verification.cancel'))) && (
        <button type="button" className="button secondary" onClick={() => setAction('cancel')}>
          Cancelar solicitud
        </button>
      )}
      {own && request.summary.separate_approver && <small>Requiere otra persona autorizada.</small>}
      {action && (
        <Decision
          key={`${request.id}-${action}`}
          request={request}
          action={action}
          onClose={() => setAction(null)}
          onResolved={() => {
            setAction(null)
            onResolved()
          }}
        />
      )}
    </div>
  )
}
function Decision({
  request,
  action,
  onClose,
  onResolved,
}: {
  request: PaymentVerification
  action: 'approve' | 'reject' | 'cancel'
  onClose: () => void
  onResolved: () => void
}) {
  const [reason, setReason] = useState('')
  const [confirmed, setConfirmed] = useState(false)
  const [snapshot] = useState(request)
  const operation = useOperation<PaymentVerification>(
    `payment-verifications/${request.id}/resolve`,
    onResolved,
  )
  const labels = {
    approve: 'Aprobar pago',
    reject: 'Rechazar solicitud',
    cancel: 'Cancelar solicitud',
  }
  return (
    <Modal
      title={labels[action]}
      onClose={() => {
        if (!operation.locked) onClose()
      }}
    >
      <form
        className="form-stack"
        onSubmit={(e) => {
          e.preventDefault()
          operation.send({
            revision: snapshot.revision,
            action,
            reason: action === 'approve' ? null : reason,
          })
        }}
      >
        <strong className="verification-amount">
          {formatMoney(snapshot.amount, snapshot.currency)}
        </strong>
        <p>
          {action === 'approve'
            ? 'Confirma que verificaste el pago por un medio confiable. La fotografia por si sola no confirma el ingreso bancario.'
            : 'No se registrara ningun pago. El importe quedara disponible para un nuevo cobro.'}
        </p>
        <OperationNotice uncertain={operation.uncertain} />
        <ErrorNotice error={operation.error} />
        <fieldset disabled={operation.locked} className="form-stack">
          {action !== 'approve' && (
            <Field label="Motivo">
              <input
                required
                minLength={3}
                maxLength={300}
                value={reason}
                onChange={(e) => setReason(e.target.value)}
              />
            </Field>
          )}
          {action === 'approve' && (
            <label>
              <input
                type="checkbox"
                required
                checked={confirmed}
                onChange={(e) => setConfirmed(e.target.checked)}
              />{' '}
              Verifique el pago y deseo registrarlo.
            </label>
          )}
        </fieldset>
        <div className="form-actions">
          <button
            type="button"
            className="button secondary"
            disabled={operation.locked}
            onClick={onClose}
          >
            Volver
          </button>
          <Submit
            pending={operation.isPending}
            disabled={
              !operation.uncertain && (action === 'approve' ? !confirmed : reason.trim().length < 3)
            }
          >
            {operation.uncertain ? 'Reintentar la misma operacion' : labels[action]}
          </Submit>
        </div>
      </form>
    </Modal>
  )
}

export function PaymentVerificationsPage() {
  const [status, setStatus] = useState('pending')
  const [page, setPage] = useState(1)
  const [branch, setBranch] = useState('')
  const [viewing, setViewing] = useState<PaymentVerification | null>(null)
  const [proof, setProof] = useState<number | null>(null)
  const [mobile, setMobile] = useState(false)
  const context = useOperationContext()
  const can = useCan()
  const { screenBlocked } = useSession()
  const client = useQueryClient()
  useEffect(() => {
    if (screenBlocked) {
      setViewing(null)
      setProof(null)
      setMobile(false)
    }
  }, [screenBlocked])
  const params = new URLSearchParams({ status, page: String(page) })
  if (branch) params.set('branch_id', branch)
  const connected = useOperationalRealtime(branch, !!viewing, 'payments')
  const query = useQuery({
    queryKey: ['payment-verifications', params.toString()],
    queryFn: ({ signal }) =>
      api<CatalogPage<PaymentVerification>>(`payment-verifications?${params}`, { signal }),
    refetchInterval: screenBlocked || !!viewing ? false : 5000,
    enabled: !screenBlocked,
  })
  const detail = useQuery({
    queryKey: ['payment-verification', viewing?.id],
    queryFn: ({ signal }) =>
      api<{ data: PaymentVerification }>(`payment-verifications/${viewing!.id}`, { signal }),
    enabled: !!viewing && !screenBlocked,
    refetchOnWindowFocus: false,
  })
  const mobileEntry = useQuery({
    queryKey: ['payment-verification-mobile-entry'],
    queryFn: ({ signal }) =>
      api<{ data: { url: string; svg: string } }>('payment-verifications/mobile-entry', { signal }),
    enabled: mobile && !screenBlocked,
  })
  const current = detail.data?.data ?? viewing
  return (
    <>
      <PageTitle
        eyebrow="NEXORA PAYMENTS"
        title="Verificacion de pagos"
        description="Solicitudes previas al cobro. Aprobar registra el pago; una fotografia no confirma movimientos bancarios."
        action={
          <button className="button secondary" onClick={() => setMobile(true)}>
            Abrir en telefono
          </button>
        }
      />
      <p className="small muted" role="status" aria-label="Conexion de pagos">
        {connected ? 'Conectado en tiempo real' : 'Actualizacion automatica cada 5 segundos'}
      </p>
      <div className="verification-filters">
        <select
          aria-label="Sucursal de verificaciones"
          value={branch}
          onChange={(e) => {
            setBranch(e.target.value)
            setPage(1)
          }}
        >
          <option value="">Sucursales autorizadas</option>
          {context.data?.branches.map((b) => (
            <option key={b.id} value={b.id}>
              {b.name}
            </option>
          ))}
        </select>
        {Object.entries({
          pending: 'Pendientes',
          approved: 'Aprobados',
          rejected: 'Rechazados',
          cancelled: 'Cancelados',
          all: 'Todos',
        }).map(([key, label]) => (
          <button
            key={key}
            className={`button ${status === key ? 'primary' : 'secondary'}`}
            onClick={() => {
              setStatus(key)
              setPage(1)
            }}
          >
            {label}
          </button>
        ))}
        <button
          className="button secondary"
          aria-label="Actualizar verificaciones"
          onClick={() => void query.refetch()}
        >
          <RefreshCw size={18} />
        </button>
      </div>
      <ErrorNotice error={query.error} />
      {query.isPending && <Loading />}
      {can('payments.reports.view') && can('payments.verification.view') && (
        <PaymentOperationsReportPanel branch={branch} />
      )}
      <div className="verification-grid">
        {!query.error &&
          query.data?.data.map((r) => (
            <button
              type="button"
              className={`verification-card verification-${r.status}`}
              key={r.id}
              onClick={() => setViewing(r)}
            >
              <span>
                <Clock3 size={16} />
                {states[r.status]} | #{r.id}
              </span>
              <h2>Pedido #{r.order_id}</h2>
              <strong>{formatMoney(r.amount, r.currency)}</strong>
              <small>
                Caja #{r.cash_session_id} | Usuario #{r.created_by}
              </small>
              <small>{r.summary.lines.map((l) => l.method_name).join(' + ')}</small>
            </button>
          ))}
      </div>
      {query.data && !query.error && (
        <>
          <p className="small muted">
            {query.data.meta.total === 0
              ? 'No hay solicitudes en este filtro.'
              : 'Los pendientes no forman parte de los ingresos registrados.'}
          </p>
          <Pagination meta={query.data.meta} pending={query.isFetching} onPage={setPage} />
        </>
      )}
      {current && !screenBlocked && (
        <Modal
          title={`Solicitud #${current.id} ? ${states[current.status]}`}
          onClose={() => {
            setViewing(null)
            setProof(null)
          }}
        >
          <ErrorNotice error={detail.error} />
          {!detail.error && (
            <div className="form-stack">
              <strong className="verification-amount">
                {formatMoney(current.amount, current.currency)}
              </strong>
              <p>
                Pedido #{current.order_id} | Registrado por usuario #{current.created_by}
              </p>
              {current.summary.lines.map((line, i) => (
                <div key={i} className="verification-line">
                  <strong>
                    {line.method_name} | {formatMoney(line.amount, current.currency)}
                  </strong>
                  {line.account_id && <span>Cuenta #{line.account_id}</span>}
                  {line.reference && <span>Referencia: {line.reference}</span>}
                  {line.instrument && <span>{line.instrument.name}</span>}
                  {line.evidence_id && can('payments.evidence.view') && (
                    <button
                      className="button secondary"
                      onClick={() => setProof(line.evidence_id!)}
                    >
                      Ver comprobante
                    </button>
                  )}
                </div>
              ))}
              <VerificationActions
                request={current}
                onResolved={() => {
                  setViewing(null)
                  void client.invalidateQueries({ queryKey: ['payment-verifications'] })
                  void client.invalidateQueries({ queryKey: ['payment-verification'] })
                }}
              />
              {current.events?.map((e) => (
                <small key={e.revision}>
                  #{e.revision} | {e.action} | Usuario #{e.actor_id}
                  {e.reason ? ` | ${e.reason}` : ''}
                </small>
              ))}
            </div>
          )}
        </Modal>
      )}
      {mobile && !screenBlocked && (
        <Modal title="Verificar desde el telefono" onClose={() => setMobile(false)}>
          <ErrorNotice error={mobileEntry.error} />
          {mobileEntry.isPending && <Loading />}
          {mobileEntry.data && !mobileEntry.error && (
            <div className="verification-wait">
              <img
                width={280}
                height={280}
                alt="QR de acceso a verificacion"
                src={`data:image/svg+xml;charset=utf-8,${encodeURIComponent(mobileEntry.data.data.svg)}`}
              />
              <a href={mobileEntry.data.data.url} target="_blank" rel="noreferrer">
                {mobileEntry.data.data.url}
              </a>
              <p>
                Escanea e inicia sesion con tu cuenta autorizada. Este QR solo abre la pagina: no
                concede permisos ni vincula una caja.
              </p>
            </div>
          )}
        </Modal>
      )}
      {proof && !screenBlocked && can('payments.evidence.view') && (
        <Modal title="Comprobante privado" onClose={() => setProof(null)}>
          <img
            src={`/api/v1/payment-evidence/${proof}`}
            alt="Comprobante de la solicitud"
            style={{ width: '100%', maxHeight: '65vh', objectFit: 'contain' }}
          />
          <PaymentEvidenceExport evidenceId={proof} />
        </Modal>
      )}
    </>
  )
}
