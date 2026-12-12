import { useState } from 'react'
import type { FormEvent } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { Link } from 'react-router-dom'
import { PageTitle, Modal, Field, ErrorNotice, Submit, Loading } from '../../components/ui'
import { api } from '../../lib/api'
import { useCan, useSession } from '../auth/SessionProvider'
import { useOperationContext } from '../operations/OperationalBranchPicker'
import { useOperation } from '../operations/useOperation'
import { OperationNotice } from '../operations/OperationNotice'
import { Pagination, CatalogError } from '../catalog/catalog-ui'
import type { CatalogPage } from '../catalog/types'
export type PaymentInstrument = {
  has_bank_qr?: boolean
  id: number
  kind: 'receiver' | 'card_terminal'
  code: string
  name: string
  currency: string
  is_active: boolean
  revision: number
  branch_ids?: number[] | null
  details?: Record<string, string>
  settlement_receiver_id?: number | null
  identifier_hint?: string | null
  institution?: string | null
  device_identifier?: string | null
  provider?: string | null
}
export function PaymentInstrumentsPage() {
  const [kind, setKind] = useState<'receiver' | 'card_terminal'>('receiver')
  const [page, setPage] = useState(1)
  const [editing, setEditing] = useState<PaymentInstrument | 'new' | null>(null)
  const [qr, setQr] = useState<PaymentInstrument | null>(null)
  const can = useCan()
  const query = useQuery({
    queryKey: ['payment-instruments', kind, page],
    queryFn: ({ signal }) =>
      api<CatalogPage<PaymentInstrument>>(`payment-instruments?kind=${kind}&page=${page}`, {
        signal,
      }),
  })
  return (
    <>
      <Link className="text-button" to="/ventas/metodos">
        Metodos de pago
      </Link>
      <PageTitle
        eyebrow="NEXORA PAYMENTS"
        title="Cuentas y datafonos"
        description="Instrumentos registrados manualmente. Sin conexion bancaria ni cobros automaticos."
        action={
          can('payments.instruments.manage') && (
            <button className="button primary" onClick={() => setEditing('new')}>
              Nuevo instrumento
            </button>
          )
        }
      />
      <div className="operation-toolbar">
        <button
          className={`button ${kind === 'receiver' ? 'primary' : 'secondary'}`}
          onClick={() => {
            setKind('receiver')
            setPage(1)
          }}
        >
          Cuentas receptoras
        </button>
        <button
          className={`button ${kind === 'card_terminal' ? 'primary' : 'secondary'}`}
          onClick={() => {
            setKind('card_terminal')
            setPage(1)
          }}
        >
          Datafonos
        </button>
      </div>
      {query.error ? (
        <CatalogError error={query.error} onRetry={() => void query.refetch()} />
      ) : query.isPending ? (
        <Loading />
      ) : (
        <section className="panel">
          <div className="table-scroll">
            <table>
              <thead>
                <tr>
                  <th>Nombre</th>
                  <th>Identificacion</th>
                  <th>Moneda</th>
                  <th>Estado</th>
                  <th>Acciones</th>
                </tr>
              </thead>
              <tbody>
                {query.data.data.map((item) => (
                  <tr key={item.id}>
                    <td>
                      <strong>{item.name}</strong>
                      <small className="table-secondary">{item.code}</small>
                    </td>
                    <td>
                      {item.institution ?? item.provider}{' '}
                      {item.identifier_hint ?? item.device_identifier}
                    </td>
                    <td>{item.currency}</td>
                    <td>{item.is_active ? 'Activo' : 'Inactivo'}</td>
                    <td>
                      {can('payments.instruments.manage') && (
                        <button className="text-button" onClick={() => setEditing(item)}>
                          Editar {item.name}
                        </button>
                      )}
                      {item.kind === 'receiver' &&
                        can('payments.evidence.upload') &&
                        can('payments.instruments.manage') && (
                          <button className="text-button" onClick={() => setQr(item)}>
                            {item.has_bank_qr
                              ? 'Ver / cambiar QR bancario'
                              : 'Adjuntar QR bancario'}
                          </button>
                        )}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          <Pagination meta={query.data.meta} onPage={setPage} pending={query.isFetching} />
        </section>
      )}
      {qr && <BankQrEditor instrument={qr} onClose={() => setQr(null)} />}
      {editing && (
        <InstrumentEditor
          kind={kind}
          initial={editing === 'new' ? null : editing}
          onClose={() => setEditing(null)}
        />
      )}
    </>
  )
}
function InstrumentEditor({
  kind,
  initial,
  onClose,
}: {
  kind: 'receiver' | 'card_terminal'
  initial: PaymentInstrument | null
  onClose: () => void
}) {
  const { session } = useSession()
  const context = useOperationContext()
  const client = useQueryClient()
  const [all, setAll] = useState(initial ? initial.branch_ids === null : kind === 'receiver')
  const [ids, setIds] = useState<number[]>(initial?.branch_ids ?? [])
  const [currency, setCurrency] = useState(initial?.currency ?? session!.company.currency)
  const [receiver, setReceiver] = useState<PaymentInstrument | null>(null)
  const [settlementId, setSettlementId] = useState<number | null>(
    initial?.settlement_receiver_id ?? null,
  )
  const operation = useOperation<PaymentInstrument>(
    initial ? `payment-instruments/${initial.id}` : 'payment-instruments',
    async () => {
      await client.invalidateQueries({ queryKey: ['payment-instruments'] })
      onClose()
    },
    initial ? 'PUT' : 'POST',
  )
  function submit(e: FormEvent<HTMLFormElement>) {
    e.preventDefault()
    if (operation.uncertain) {
      operation.send({})
      return
    }
    const f = new FormData(e.currentTarget)
    const details: Record<string, string> = {}
    for (const key of kind === 'receiver'
      ? ['institution', 'holder', 'identifier', 'account_type', 'instructions']
      : ['provider', 'device_identifier', 'instructions']) {
      const value = f.get(key)
      if (typeof value === 'string') details[key] = value
    }
    operation.send({
      name: f.get('name'),
      currency,
      is_active: f.get('is_active') === 'on',
      branch_ids: all ? null : ids,
      details,
      settlement_receiver_id: settlementId,
      ...(initial ? { revision: initial.revision } : { code: f.get('code'), kind }),
    })
  }
  return (
    <Modal
      title={
        initial
          ? `Editar ${initial.name}`
          : kind === 'receiver'
            ? 'Nueva cuenta receptora'
            : 'Nuevo datafono'
      }
      onClose={onClose}
      locked={operation.locked}
    >
      <form className="form-stack" onSubmit={submit}>
        <ErrorNotice error={operation.error ?? context.error} />
        <OperationNotice uncertain={operation.uncertain} />
        <fieldset className="form-stack" disabled={operation.locked}>
          <div className="form-grid">
            <Field label="Nombre">
              <input name="name" defaultValue={initial?.name} required maxLength={80} />
            </Field>
            {!initial && (
              <Field label="Codigo interno">
                <input name="code" required maxLength={24} pattern="[A-Za-z0-9_-]+" />
              </Field>
            )}
            <Field label="Moneda">
              <select value={currency} onChange={(e) => setCurrency(e.target.value)}>
                {['COP', 'USD', 'EUR'].map((c) => (
                  <option key={c}>{c}</option>
                ))}
              </select>
            </Field>
          </div>
          {kind === 'receiver' ? (
            <>
              <div className="form-grid">
                <Field label="Entidad financiera">
                  <input
                    name="institution"
                    defaultValue={initial?.details?.institution}
                    required
                    maxLength={80}
                  />
                </Field>
                <Field label="Titular">
                  <input
                    name="holder"
                    defaultValue={initial?.details?.holder}
                    required
                    maxLength={120}
                  />
                </Field>
                <Field label="Tipo de cuenta">
                  <select
                    name="account_type"
                    defaultValue={initial?.details?.account_type ?? 'savings'}
                  >
                    <option value="savings">Ahorros</option>
                    <option value="current">Corriente</option>
                    <option value="wallet">Billetera</option>
                    <option value="other">Otra</option>
                  </select>
                </Field>
                <Field label="Numero de cuenta o billetera">
                  <input
                    name="identifier"
                    defaultValue={initial?.details?.identifier}
                    required
                    maxLength={80}
                  />
                </Field>
              </div>
              <label className="check-line">
                <input type="checkbox" checked={all} onChange={(e) => setAll(e.target.checked)} />
                Todas las sucursales
              </label>
            </>
          ) : (
            <>
              <Field label="Proveedor">
                <input
                  name="provider"
                  defaultValue={initial?.details?.provider}
                  required
                  maxLength={80}
                />
              </Field>
              <Field label="Identificador comercial del dispositivo">
                <input
                  name="device_identifier"
                  defaultValue={initial?.details?.device_identifier}
                  required
                  maxLength={80}
                />
              </Field>
            </>
          )}
          {!all &&
            context.data?.branches.map((b) => (
              <label className="check-line" key={b.id}>
                <input
                  type={kind === 'receiver' ? 'checkbox' : 'radio'}
                  name="branch_selection"
                  checked={ids.includes(b.id)}
                  onChange={(e) =>
                    setIds(
                      kind === 'card_terminal'
                        ? [b.id]
                        : e.target.checked
                          ? [...ids, b.id]
                          : ids.filter((id) => id !== b.id),
                    )
                  }
                />
                {b.name}
              </label>
            ))}
          {kind === 'card_terminal' && ids[0] && (
            <InstrumentSelector
              branchId={ids[0]}
              currency={currency}
              kind="receiver"
              value={receiver}
              onPick={(value) => {
                setReceiver(value)
                setSettlementId(value?.id ?? null)
              }}
              management
            />
          )}
          {kind === 'card_terminal' && settlementId && !receiver && (
            <p className="muted">
              Cuenta vinculada #{settlementId}{' '}
              <button type="button" className="text-button" onClick={() => setSettlementId(null)}>
                Desvincular cuenta
              </button>
            </p>
          )}
          <Field label="Instrucciones">
            <textarea
              name="instructions"
              defaultValue={initial?.details?.instructions}
              maxLength={500}
              rows={2}
            />
          </Field>
          <label className="check-line">
            <input type="checkbox" name="is_active" defaultChecked={initial?.is_active ?? true} />
            Activo
          </label>
        </fieldset>
        <div className="form-actions">
          <button
            type="button"
            className="button secondary"
            onClick={onClose}
            disabled={operation.locked}
          >
            Volver
          </button>
          <Submit pending={operation.isPending}>
            {operation.uncertain ? 'Reintentar envio' : 'Guardar instrumento'}
          </Submit>
        </div>
      </form>
    </Modal>
  )
}
export function InstrumentSelector({
  branchId,
  currency,
  kind,
  value,
  onPick,
  management = false,
}: {
  branchId: number
  currency: string
  kind: 'receiver' | 'card_terminal'
  value: PaymentInstrument | null
  onPick: (value: PaymentInstrument | null) => void
  management?: boolean
}) {
  const [open, setOpen] = useState(false)
  const [page, setPage] = useState(1)
  const query = useQuery({
    queryKey: ['payment-instruments', 'selector', branchId, currency, kind, page, management],
    queryFn: ({ signal }) =>
      api<CatalogPage<PaymentInstrument>>(
        `payment-instruments?${management ? '' : 'for_payment=1&'}branch_id=${branchId}&currency=${currency}&kind=${kind}&page=${page}`,
        { signal },
      ),
    enabled: open,
  })
  return (
    <>
      <button type="button" className="button secondary" onClick={() => setOpen(true)}>
        {value?.name ?? (kind === 'receiver' ? 'Elegir cuenta receptora' : 'Elegir datafono')}
      </button>
      {value && (
        <button type="button" className="text-button" onClick={() => onPick(null)}>
          Quitar seleccion
        </button>
      )}
      {open && (
        <Modal
          title={kind === 'receiver' ? 'Cuenta receptora' : 'Datafono'}
          onClose={() => setOpen(false)}
        >
          {query.error ? (
            <CatalogError error={query.error} onRetry={() => void query.refetch()} />
          ) : query.isPending ? (
            <Loading />
          ) : (
            <>
              <div className="order-variant-options">
                {query.data.data
                  .filter((item) => item.is_active)
                  .map((item) => (
                    <button
                      key={item.id}
                      type="button"
                      className="order-variant-option"
                      onClick={() => {
                        onPick(item)
                        setOpen(false)
                      }}
                    >
                      <strong>{item.name}</strong>
                      <span>
                        {item.identifier_hint ?? item.device_identifier} {item.currency}
                      </span>
                    </button>
                  ))}
              </div>
              <Pagination meta={query.data.meta} onPage={setPage} pending={query.isFetching} />
            </>
          )}
        </Modal>
      )}
    </>
  )
}

function BankQrEditor({
  instrument,
  onClose,
}: {
  instrument: PaymentInstrument
  onClose: () => void
}) {
  const context = useOperationContext()
  const client = useQueryClient()
  const [branch, setBranch] = useState('')
  const [file, setFile] = useState<File | null>(null)
  const branches =
    context.data?.branches.filter(
      (b) => !instrument.branch_ids || instrument.branch_ids.includes(b.id),
    ) ?? []
  const branchId = branch || String(branches[0]?.id ?? '')
  const operation = useOperation(`payment-instruments/${instrument.id}/qr`, async () => {
    await client.invalidateQueries({ queryKey: ['payment-instruments'] })
    onClose()
  })
  return (
    <Modal title="QR bancario de la cuenta" onClose={onClose} locked={operation.locked}>
      <p className="muted">
        Imagen proporcionada por el restaurante para recibir transferencias. Este QR no es Nexora
        Capture ni verifica pagos.
      </p>
      <fieldset disabled={operation.locked}>
        <Field label="Sucursal autorizada">
          <select value={branchId} onChange={(e) => setBranch(e.target.value)}>
            {branches.map((b) => (
              <option key={b.id} value={b.id}>
                {b.name}
              </option>
            ))}
          </select>
        </Field>
        {instrument.has_bank_qr && branchId && (
          <img
            alt="QR bancario registrado"
            src={`/api/v1/payment-instruments/${instrument.id}/qr?branch_id=${branchId}`}
            style={{ maxWidth: '100%', maxHeight: '40vh', objectFit: 'contain' }}
          />
        )}
        <Field label="Imagen JPEG, PNG o WebP (maximo 2 MiB)">
          <input
            type="file"
            accept="image/jpeg,image/png,image/webp"
            onChange={(e) => setFile(e.target.files?.[0] ?? null)}
          />
        </Field>
      </fieldset>
      {operation.error && <ErrorNotice error={operation.error} />}
      <button
        type="button"
        className="button primary"
        disabled={operation.isPending || (!operation.uncertain && (!file || !branchId))}
        onClick={() => {
          const form = new FormData()
          if (file) form.set('image', file)
          form.set('branch_id', branchId)
          form.set('revision', String(instrument.revision))
          operation.send(form)
        }}
      >
        {operation.uncertain ? 'Reintentar el mismo envio' : 'Guardar QR bancario'}
      </button>
    </Modal>
  )
}
