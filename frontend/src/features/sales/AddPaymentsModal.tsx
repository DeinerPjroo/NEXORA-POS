import { usePaymentPresentation } from '../studio/usePaymentPresentation'
import { randomUuid } from '../../lib/uuid'
import { PaymentReservationNotice, usePaymentReservations } from './PaymentReservations'
import { PaymentVerificationPending, type PaymentVerification } from './PaymentVerifications'
import { useCan } from '../auth/SessionProvider'
import { PaymentEvidenceControl } from './PaymentEvidenceControl'
import { InstrumentSelector } from './PaymentInstrumentsPage'
import type { PaymentInstrument } from './PaymentInstrumentsPage'
import { MethodVisual, methodColors } from './MethodVisual'
import { useEffect, useState } from 'react'
import type { FormEvent } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { Plus, Trash2 } from 'lucide-react'
import { api, ApiError } from '../../lib/api'
import { formatMoney, moneyUnits, unitsToMoney } from '../../lib/money'
import { ErrorNotice, Field, Modal, Submit, useToast } from '../../components/ui'
import { OperationNotice } from '../operations/OperationNotice'
import { useOperation } from '../operations/useOperation'
import { PaymentMethodField, useDefaultPaymentMethod } from './PaymentMethodPicker'
import type { PaymentMethod, Sale } from './types'
import { useSalesCash } from './useSalesCash'
import { CashTenderKeypad } from '../pos/CashTenderKeypad'
import { ChangeDueDisplay } from '../pos/ChangeDueDisplay'

type DraftPayment = {
  account_id?: number
  key: string
  method: PaymentMethod
  amount: string
  received_amount: string
  tip_allocation_amount?: string
  reference: string
  evidence_id?: number
  instrument?: PaymentInstrument | null
}
const validMoney = (value: string) => /^(?:0|[1-9][0-9]{0,14})(?:\.[0-9]{1,2})?$/.test(value)

export function AddPaymentsModal({
  sale,
  onClose,
  embedded = false,
  initialAccountId,
  onPaid,
  onLockChange,
}: {
  sale: Sale
  onClose: () => void
  embedded?: boolean
  initialAccountId?: number
  onPaid?: (sale: Sale) => void
  onLockChange?: (locked: boolean) => void
}) {
  const [snapshot] = useState(sale)
  const reservations = usePaymentReservations(snapshot.order_id, snapshot.branch_id)
  const reservationsReady = !!reservations.data && !reservations.error
  const held = reservations.data?.data
  const accountHeld = (id: number) =>
    moneyUnits(held?.accounts.find((a) => a.account_id === id)?.amount ?? '0')
  const [lines, setLines] = useState<DraftPayment[]>([])
  const [captureBusy, setCaptureBusy] = useState(false)
  const [proof, setProof] = useState<{ key: string; id: number } | null>(null)
  const [instrument, setInstrument] = useState<PaymentInstrument | null>(null)
  const [chosen, setChosen] = useState<PaymentMethod | null>(null)
  const [cashId, setCashId] = useState('')
  const [amount, setAmount] = useState<string | null>(null)
  const [received, setReceived] = useState('')
  const [paymentTip, setPaymentTip] = useState('0')
  const [reference, setReference] = useState('')
  const [accountId, setAccountId] = useState<number | null>(initialAccountId ?? null)
  const methods = useDefaultPaymentMethod(snapshot.branch_id, snapshot.channel, snapshot.order_id)
  const method = chosen ?? methods.data?.data[0]
  const cash = useSalesCash(snapshot.branch_id)
  const selected =
    cash.data?.data.find((item) => String(item.id) === cashId) ??
    (cashId === '' ? cash.data?.data[0] : undefined)
  const total = lines.reduce((sum, line) => sum + moneyUnits(line.amount), 0n)
  const tipAvailable =
    moneyUnits(snapshot.tip_amount) -
    snapshot.payments.reduce(
      (sum, payment) => sum + moneyUnits(payment.tip_allocation_amount ?? '0'),
      0n,
    ) -
    lines.reduce((sum, line) => sum + moneyUnits(line.tip_allocation_amount ?? '0'), 0n) -
    moneyUnits(held?.reserved_tip_amount ?? '0')
  const availableTotal = moneyUnits(snapshot.balance_due) - moneyUnits(held?.reserved_amount ?? '0')
  const remaining = availableTotal > total ? availableTotal - total : 0n
  const accountLimits = snapshot.accounts.map((account) => ({
    ...account,
    remaining:
      moneyUnits(account.balance_due) -
      accountHeld(account.id) -
      lines
        .filter((line) => line.account_id === account.id)
        .reduce((sum, line) => sum + moneyUnits(line.amount), 0n),
  }))
  const accounts = accountLimits.filter((account) => account.remaining > 0n)
  const batchFits =
    total <= availableTotal &&
    accountLimits.every((a) => a.remaining >= 0n) &&
    (!snapshot.tip_allocation_enabled || (tipAvailable >= 0n && tipAvailable <= remaining))
  const account = accountId !== null ? accounts.find((item) => item.id === accountId) : accounts[0]
  const limit = account?.remaining ?? remaining
  const normalized = (amount ?? unitsToMoney(limit).slice(0, -2)).replace(',', '.')
  const tendered = received.replace(',', '.')
  const isCash = method?.kind === 'cash'
  const amountValid =
    validMoney(normalized) && moneyUnits(normalized) > 0n && moneyUnits(normalized) <= limit
  const proofContext = {
    branch_id: snapshot.branch_id,
    order_id: snapshot.order_id,
    cash_session_id: selected?.id ?? 0,
    amount: normalized,
    ...(instrument
      ? { instrument_id: instrument.id, instrument_revision: instrument.revision }
      : {}),
  }
  const proofKey = JSON.stringify([proofContext, method?.id, method?.revision, lines.length])
  const evidenceId = proof?.key === proofKey ? proof.id : null
  const ready =
    reservationsReady &&
    batchFits &&
    !!method &&
    !captureBusy &&
    (method.configuration?.evidence_requirement !== 'required' || !!evidenceId) &&
    (method.configuration?.instrument_requirement !== 'required' || !!instrument) &&
    (!snapshot.accounts.length || !!account) &&
    amountValid &&
    (!snapshot.tip_allocation_enabled ||
      (validMoney(paymentTip.replace(',', '.')) &&
        moneyUnits(paymentTip.replace(',', '.')) <= moneyUnits(normalized) &&
        moneyUnits(paymentTip.replace(',', '.')) <= tipAvailable &&
        moneyUnits(normalized) - moneyUnits(paymentTip.replace(',', '.')) <=
          remaining - tipAvailable)) &&
    (method.partial_mixed_available !== false ||
      (moneyUnits(normalized) === moneyUnits(snapshot.balance_due) && lines.length === 0)) &&
    (isCash
      ? validMoney(tendered) && moneyUnits(tendered) >= moneyUnits(normalized)
      : (!(method?.configuration?.require_reference ?? true) || !!reference.trim()) &&
        reference.length <= 120)
  const cashLines = lines.filter((line) => line.method.kind === 'cash')
  const preparedChange = cashLines.reduce(
    (sum, line) => sum + moneyUnits(line.received_amount) - moneyUnits(line.amount),
    0n,
  )
  const currentChange =
    isCash && received.trim()
      ? amountValid && validMoney(tendered) && moneyUnits(tendered) >= moneyUnits(normalized)
        ? moneyUnits(tendered) - moneyUnits(normalized)
        : null
      : 0n
  const changeDue =
    currentChange === null || (!received.trim() && !cashLines.length)
      ? null
      : unitsToMoney(preparedChange + currentChange)
  const client = useQueryClient()
  const toast = useToast()
  const can = useCan()
  const [pendingVerification, setPendingVerification] = useState<PaymentVerification | null>(null)
  const [requestReview, setRequestReview] = useState(false)
  const verify =
    lines.some((l) => l.method.configuration?.verification_requirement === 'required') ||
    (requestReview &&
      lines.some(
        (l) =>
          l.method.configuration?.verification_requirement === 'optional' &&
          l.method.verification_available !== false,
      ))
  const existingRequests = useQuery({
    queryKey: ['payment-verifications', 'order', snapshot.order_id],
    queryFn: ({ signal }) =>
      api<{ data: PaymentVerification[] }>(
        `payment-verifications?order_id=${snapshot.order_id}&status=pending`,
        { signal },
      ),
    enabled: can('payments.verification.request'),
    refetchOnWindowFocus: false,
  })
  const activeVerification = pendingVerification ?? existingRequests.data?.data[0]
  const finishSale = async (updated: Sale) => {
    await Promise.all(
      [
        'sale',
        'sales',
        'order',
        'orders',
        'cash-registers',
        'cash-sessions',
        'cash-session',
        'cash-movements',
        'payment-history',
        'table-active-order',
        'table-orders',
        'dining-occupancy',
        'pos-cash',
      ].map((key) => client.invalidateQueries({ queryKey: [key] })),
    )
    toast('Pagos registrados. El saldo se actualizó.')
    if (onPaid) onPaid(updated)
    else onClose()
  }
  const operation = useOperation<Sale | PaymentVerification>(
    `sales/${snapshot.id}/${verify ? 'payment-verifications' : 'payments'}`,
    async (result) => {
      if ('public_id' in result) {
        setPendingVerification(result)
        return
      }
      await finishSale(result)
    },
  )
  useEffect(() => {
    onLockChange?.(operation.locked || captureBusy)
  }, [operation.locked, onLockChange, captureBusy])
  function add() {
    if (!ready || !method || lines.length >= 20) return
    setLines([
      ...lines,
      {
        key: randomUuid(),
        ...(account ? { account_id: account.id } : {}),
        method,
        instrument,
        ...(evidenceId ? { evidence_id: evidenceId } : {}),
        amount: normalized,
        ...(snapshot.tip_allocation_enabled
          ? { tip_allocation_amount: paymentTip.replace(',', '.') }
          : {}),
        received_amount: isCash ? tendered : normalized,
        reference,
      },
    ])
    setAmount(null)
    setReceived('')
    setPaymentTip('0')
    setReference('')
    setInstrument(null)
  }
  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    if (operation.uncertain) {
      operation.send({})
      return
    }
    if (!selected || !lines.length || !reservationsReady || !batchFits) return
    operation.send({
      sale_revision: snapshot.revision,
      expected_balance: snapshot.balance_due.slice(0, -2),
      cash_session_id: selected.id,
      cash_revision: selected.revision,
      payments: lines.map((line) => ({
        ...(line.account_id ? { account_id: line.account_id } : {}),
        ...(line.instrument
          ? { instrument_id: line.instrument.id, instrument_revision: line.instrument.revision }
          : {}),
        ...(line.evidence_id ? { evidence_id: line.evidence_id } : {}),
        payment_method_id: line.method.id,
        method_revision: line.method.revision,
        amount: line.amount,
        ...(line.tip_allocation_amount !== undefined
          ? { tip_allocation_amount: line.tip_allocation_amount }
          : {}),
        received_amount: line.received_amount,
        reference: line.reference || null,
      })),
    })
  }
  const presentation = usePaymentPresentation(
    embedded,
    operation.locked ||
      captureBusy ||
      !!activeVerification ||
      !!received ||
      amount !== null ||
      lines.length > 0,
  )
  if (activeVerification && !operation.locked && !captureBusy)
    return (
      <PaymentContainer embedded={embedded} title="Verificacion de pago" onClose={onClose}>
        <PaymentVerificationPending
          request={activeVerification}
          onPaid={finishSale}
          onReleased={() => {
            setPendingVerification(null)
            void existingRequests.refetch()
            onClose()
          }}
        />
      </PaymentContainer>
    )
  return (
    <PaymentContainer
      embedded={embedded}
      title={`Agregar pagos · ${snapshot.receipt_code}`}
      onClose={() => {
        if (!operation.locked) onClose()
      }}
    >
      <form
        className={`form-stack ${presentation.className}`}
        style={presentation.style}
        onSubmit={submit}
      >
        <div className={embedded ? 'digital-pay-total' : 'notice'}>
          {embedded ? (
            <>
              <span>
                {lines.length
                  ? 'PAGOS PREPARADOS'
                  : `A COBRAR · ${account?.label ?? 'Saldo pendiente'}`}
              </span>
              <strong>
                {formatMoney(lines.length ? unitsToMoney(total) : normalized, snapshot.currency)}
              </strong>
              <small>
                {selected?.name ?? 'Selecciona una caja abierta'} · Recibo {snapshot.receipt_code}
              </small>
              {isCash && (
                <div className="digital-tender-status" aria-live="polite">
                  <div>
                    <span>Recibido</span>
                    <strong>
                      {formatMoney(validMoney(tendered) ? tendered : '0', snapshot.currency)}
                    </strong>
                  </div>
                </div>
              )}
            </>
          ) : (
            <span>
              Saldo pendiente:{' '}
              <strong>{formatMoney(snapshot.balance_due, snapshot.currency)}</strong>. Puedes
              registrar un abono o combinar métodos en un solo envío.
            </span>
          )}
        </div>
        <ErrorNotice error={operation.error || cash.error || methods.error} />
        <PaymentReservationNotice state={reservations} balance={snapshot} />
        <OperationNotice uncertain={operation.uncertain} />
        {lines.some(
          (l) =>
            l.method.configuration?.verification_requirement === 'optional' &&
            l.method.verification_available !== false,
        ) &&
          can('payments.verification.request') && (
            <label>
              <input
                type="checkbox"
                checked={requestReview}
                disabled={operation.locked}
                onChange={(e) => setRequestReview(e.target.checked)}
              />{' '}
              Enviar el lote a verificacion
            </label>
          )}
        {verify && (
          <p className="small muted">
            Todo el lote, incluido el efectivo si lo hay, quedara pendiente sin registrar ingresos
            hasta la aprobacion.
          </p>
        )}
        <fieldset
          disabled={operation.locked || captureBusy}
          className={`form-stack${embedded ? ' payment-controls-grid' : ''}`}
        >
          <div className={embedded ? 'payment-secondary-scroll' : 'form-stack'}>
            {embedded && (
              <div
                className="digital-payment-methods"
                role="group"
                aria-label="Métodos para el saldo"
              >
                {methods.data?.data.map((item) => (
                  <button
                    type="button"
                    style={{ borderColor: methodColors[item.configuration?.color ?? 'ocean'] }}
                    key={item.id}
                    aria-pressed={method?.id === item.id}
                    onClick={() => {
                      setChosen(item)
                      setInstrument(null)
                    }}
                  >
                    <MethodVisual method={item} />
                    <strong>{item.name}</strong>
                    <small>{item.kind === 'cash' ? 'Efectivo' : 'Registro manual'}</small>
                  </button>
                ))}
                {(methods.data?.meta.last_page ?? 1) > 1 && (
                  <PaymentMethodField
                    branchId={snapshot.branch_id}
                    channel={snapshot.channel}
                    orderId={snapshot.order_id}
                    method={method}
                    onPick={(value) => {
                      setChosen(value)
                      setInstrument(null)
                    }}
                  />
                )}
              </div>
            )}
            <PaymentOptions embedded={embedded} title="Cambiar caja">
              <Field label="Caja de la operación">
                <select
                  value={selected?.id ?? ''}
                  onChange={(event) => setCashId(event.target.value)}
                  required
                >
                  <option value="" disabled>
                    Selecciona una caja abierta
                  </option>
                  {cash.data?.data.map((item) => (
                    <option key={item.id} value={item.id}>
                      {item.name} · Sesión #{item.id}
                    </option>
                  ))}
                </select>
              </Field>
            </PaymentOptions>
            {!cash.isPending && !cash.data?.data.length && (
              <p className="notice">Necesitas una sesión abierta en esta sucursal.</p>
            )}
            <div className="payment-draft-lines">
              {lines.map((line) => (
                <div className="payment-draft-line" key={line.key}>
                  <div>
                    <strong>{line.method.name}</strong>
                    {line.tip_allocation_amount !== undefined && (
                      <small>
                        Propina incluida:{' '}
                        {formatMoney(line.tip_allocation_amount, snapshot.currency)}
                      </small>
                    )}
                    {line.account_id && (
                      <small>
                        {snapshot.accounts.find((item) => item.id === line.account_id)?.label}
                      </small>
                    )}
                    <small>
                      {line.method.kind === 'cash'
                        ? `Recibido ${formatMoney(line.received_amount, snapshot.currency)} · Cambio ${formatMoney(unitsToMoney(moneyUnits(line.received_amount) - moneyUnits(line.amount)), snapshot.currency)}`
                        : `Manual · ${line.reference}`}
                    </small>
                  </div>
                  <b>{formatMoney(line.amount, snapshot.currency)}</b>
                  <button
                    type="button"
                    className="icon-button"
                    aria-label={`Retirar pago ${line.method.name}`}
                    onClick={() => setLines(lines.filter((item) => item.key !== line.key))}
                  >
                    <Trash2 size={16} />
                  </button>
                </div>
              ))}
            </div>
            {remaining > 0n && (
              <>
                <PaymentOptions embedded={embedded} title="Abono o cambiar cuenta">
                  {snapshot.tip_allocation_enabled && (
                    <Field
                      label="Propina incluida en el pago a preparar"
                      hint={`Propina disponible sin asignar: ${formatMoney(unitsToMoney(tipAvailable), snapshot.currency)}. Ya incluida en el importe; no se suma otra vez.`}
                    >
                      <input
                        inputMode="decimal"
                        value={paymentTip}
                        onChange={(event) => setPaymentTip(event.target.value)}
                      />
                    </Field>
                  )}
                  {!!snapshot.accounts.length && (
                    <Field label="Cuenta de este pago">
                      <select
                        value={account?.id ?? ''}
                        onChange={(event) => {
                          setAccountId(Number(event.target.value))
                          setAmount(null)
                          setReceived('')
                          setReference('')
                        }}
                      >
                        {accounts.map((item) => (
                          <option key={item.id} value={item.id}>
                            {item.label} · Saldo{' '}
                            {formatMoney(unitsToMoney(item.remaining), snapshot.currency)}
                          </option>
                        ))}
                      </select>
                    </Field>
                  )}
                  {!embedded && (
                    <PaymentMethodField
                      branchId={snapshot.branch_id}
                      channel={snapshot.channel}
                      orderId={snapshot.order_id}
                      method={method}
                      onPick={(value) => {
                        setChosen(value)
                        setInstrument(null)
                      }}
                    />
                  )}
                  {(!embedded || isCash) && (
                    <Field label="Importe a agregar">
                      <input
                        value={amount ?? unitsToMoney(limit).slice(0, -2)}
                        onChange={(event) => setAmount(event.target.value)}
                        inputMode="decimal"
                      />
                    </Field>
                  )}
                </PaymentOptions>
                {method && selected && (
                  <PaymentEvidenceControl
                    key={proofKey}
                    context={proofContext}
                    method={method}
                    value={evidenceId}
                    onChange={(id) => setProof({ key: proofKey, id })}
                    onBusy={setCaptureBusy}
                  />
                )}
                {method?.instrument_available !== false &&
                  method?.configuration?.instrument_kind &&
                  method.configuration.instrument_requirement !== 'off' && (
                    <InstrumentSelector
                      branchId={snapshot.branch_id}
                      currency={snapshot.currency}
                      kind={method.configuration.instrument_kind}
                      value={instrument}
                      onPick={setInstrument}
                    />
                  )}
                {isCash ? (
                  !embedded && (
                    <Field label="Efectivo recibido para este pago">
                      <input
                        value={received}
                        onChange={(event) => setReceived(event.target.value)}
                        inputMode="decimal"
                      />
                    </Field>
                  )
                ) : (
                  <Field label="Referencia del pago a agregar">
                    <input
                      value={reference}
                      onChange={(event) => setReference(event.target.value)}
                      maxLength={120}
                    />
                  </Field>
                )}
                {!embedded && (
                  <button
                    type="button"
                    className="button secondary prepare-account-payment"
                    disabled={!ready || lines.length >= 20}
                    onClick={add}
                  >
                    <Plus size={16} />
                    {embedded ? 'Preparar pago de esta cuenta' : 'Agregar pago al lote'}
                  </button>
                )}
              </>
            )}
            {embedded && (isCash || cashLines.length > 0) ? (
              <ChangeDueDisplay
                amount={changeDue}
                currency={snapshot.currency}
                prepared={cashLines.length > 0}
              />
            ) : (
              <div className="checkout-change">
                <span>Pagos preparados</span>
                <strong>{formatMoney(unitsToMoney(total), snapshot.currency)}</strong>
              </div>
            )}
            <p className="muted small">
              Disponible para preparar otros pagos:{' '}
              {formatMoney(unitsToMoney(remaining), snapshot.currency)}. Solo los importes de
              efectivo cambian el saldo de caja.
            </p>
          </div>
          {embedded && (
            <fieldset
              className="payment-tender-dock"
              disabled={remaining <= 0n || operation.locked || captureBusy}
            >
              {isCash && (
                <Field label="Efectivo recibido para este pago">
                  <input
                    data-cash-received="true"
                    value={received}
                    onChange={(event) => setReceived(event.target.value)}
                    inputMode="decimal"
                  />
                </Field>
              )}
              {isCash && (
                <>
                  <div
                    className="digital-cash-shortcuts"
                    role="group"
                    aria-label="Importes rápidos"
                  >
                    <button
                      type="button"
                      disabled={!amountValid}
                      onClick={() => setReceived(normalized)}
                    >
                      Exacto
                    </button>
                    {snapshot.currency === 'COP' &&
                      ['20000', '50000', '100000'].map((value) => (
                        <button type="button" key={value} onClick={() => setReceived(value)}>
                          {formatMoney(value, snapshot.currency)}
                        </button>
                      ))}
                  </div>
                  <CashTenderKeypad value={received} onChange={setReceived} />
                  <div className="checkout-change">
                    <span>Cambio a entregar</span>
                    <strong>
                      {validMoney(tendered) &&
                      amountValid &&
                      moneyUnits(tendered) >= moneyUnits(normalized)
                        ? formatMoney(
                            unitsToMoney(moneyUnits(tendered) - moneyUnits(normalized)),
                            snapshot.currency,
                          )
                        : '—'}
                    </strong>
                  </div>
                </>
              )}

              {!isCash && (
                <>
                  <Field label="Importe a agregar">
                    <input
                      value={amount ?? unitsToMoney(limit).slice(0, -2)}
                      onChange={(event) => setAmount(event.target.value)}
                      inputMode="decimal"
                    />
                  </Field>
                  <CashTenderKeypad
                    label="Importe"
                    value={amount ?? unitsToMoney(limit).slice(0, -2)}
                    onChange={setAmount}
                  />
                </>
              )}
            </fieldset>
          )}
        </fieldset>
        {operation.error instanceof ApiError && operation.error.status === 409 && (
          <button
            type="button"
            className="button secondary"
            onClick={() => {
              void client.invalidateQueries({ queryKey: ['sale', snapshot.id] })
              onClose()
            }}
          >
            Revisar saldo actual y descartar este lote
          </button>
        )}
        <div className="form-actions">
          {embedded && remaining > 0n && (
            <button
              type="button"
              className="button secondary prepare-account-payment"
              disabled={!ready || lines.length >= 20 || operation.locked}
              onClick={add}
            >
              Preparar pago de esta cuenta
            </button>
          )}
          <button
            type="button"
            className="button secondary"
            disabled={operation.locked || captureBusy}
            onClick={onClose}
          >
            Volver
          </button>
          <Submit
            pending={operation.isPending}
            disabled={
              captureBusy ||
              (!operation.uncertain &&
                (!lines.length || !selected || !reservationsReady || !batchFits))
            }
          >
            {operation.uncertain
              ? embedded
                ? 'Reintentar pagos'
                : 'Reintentar lote de pagos'
              : verify
                ? 'Enviar a verificacion'
                : embedded
                  ? 'Confirmar pagos preparados'
                  : 'Confirmar lote de pagos'}
          </Submit>
        </div>
      </form>
    </PaymentContainer>
  )
}

function PaymentContainer({
  embedded,
  children,
  title,
  onClose,
}: {
  embedded: boolean
  children: import('react').ReactNode
  title: string
  onClose: () => void
}) {
  return embedded ? (
    <section className="panel pending-payment-panel" aria-label="Cobrar saldo pendiente">
      <h3>{title}</h3>
      {children}
    </section>
  ) : (
    <Modal title={title} onClose={onClose}>
      {children}
    </Modal>
  )
}

function PaymentOptions({
  embedded,
  children,
  title,
}: {
  embedded: boolean
  children: import('react').ReactNode
  title: string
}) {
  return embedded ? (
    <details className="digital-payment-options">
      <summary>{title}</summary>
      {children}
    </details>
  ) : (
    <>{children}</>
  )
}
