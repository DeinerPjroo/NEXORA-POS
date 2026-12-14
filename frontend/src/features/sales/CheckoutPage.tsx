import { usePaymentPresentation } from '../studio/usePaymentPresentation'
import { PaymentReservationNotice, usePaymentReservations } from './PaymentReservations'
import { PaymentVerificationPending, type PaymentVerification } from './PaymentVerifications'
import { PaymentEvidenceControl } from './PaymentEvidenceControl'
import { InstrumentSelector } from './PaymentInstrumentsPage'
import type { PaymentInstrument } from './PaymentInstrumentsPage'
import { MethodVisual, methodColors } from './MethodVisual'
import { useEffect, useState } from 'react'
import { ModifierDetails } from '../orders/ModifierDetails'
import { PriceDetails } from '../orders/PriceDetails'
import { AvailabilityDetails } from '../orders/AvailabilityDetails'
import { SavedCombos } from '../orders/SavedCombos'
import type { FormEvent } from 'react'
import { Link, useNavigate, useParams } from 'react-router-dom'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { ArrowLeft, Banknote, RefreshCw, SlidersHorizontal } from 'lucide-react'
import { api, ApiError } from '../../lib/api'
import { formatMoney, moneyUnits, unitsToMoney } from '../../lib/money'
import { ErrorNotice, Field, Loading, PageTitle, Submit } from '../../components/ui'
import { useCan } from '../auth/SessionProvider'
import { CatalogError } from '../catalog/catalog-ui'
import type { Order } from '../operations/types'
import { OperationNotice } from '../operations/OperationNotice'
import { useOperation } from '../operations/useOperation'
import { SaleAmounts } from './SaleAmounts'
import { SaleReceipt } from './SaleReceipt'
import { SalePrintButton } from './SalePrintButton'
import { PaymentMethodField, useDefaultPaymentMethod } from './PaymentMethodPicker'
import { SaleAdjustments, useSaleAdjustments } from './SaleAdjustments'
import { LoyaltyRedemptionControl, type RedemptionSelection } from './LoyaltyRedemptionControl'
import type { PaymentMethod, Sale, SaleQuote, SalesSettings } from './types'
import { useSalesCash } from './useSalesCash'
import { TaxBreakdownDetails } from './TaxBreakdownDetails'
import { CashTenderKeypad } from '../pos/CashTenderKeypad'
import { ChangeDueDisplay } from '../pos/ChangeDueDisplay'
import { PosSplitAccounts } from '../pos/PosSplitAccounts'

type EmbeddedCheckout = {
  orderId?: number
  onCollected?: (sale: Sale) => void
  onLockChange?: (locked: boolean) => void
}

export function CheckoutPage({
  terminal = false,
  orderId: embeddedOrderId,
  onCollected,
  onLockChange,
}: { terminal?: boolean } & EmbeddedCheckout) {
  const { orderId: routeOrderId = '' } = useParams()
  const orderId = embeddedOrderId ? String(embeddedOrderId) : routeOrderId
  const can = useCan()
  const query = useQuery({
    queryKey: ['order', Number(orderId)],
    refetchOnWindowFocus: !embeddedOrderId,
    refetchOnReconnect: !embeddedOrderId,
    queryFn: ({ signal }) =>
      api<{ data: Order }>(`orders/${encodeURIComponent(orderId)}`, { signal }),
  })
  const settings = useQuery({
    queryKey: ['sales-settings'],
    queryFn: () => api<{ data: SalesSettings }>('sales/settings'),
  })
  if (query.error || settings.error)
    return (
      <CatalogError
        error={query.error || settings.error}
        onRetry={() => {
          void query.refetch()
          void settings.refetch()
        }}
      />
    )
  if (query.isPending || settings.isPending) return <Loading />
  const order = query.data.data
  return (
    <>
      {!embeddedOrderId && (
        <Link className="text-button product-back" to={`/pedidos/${order.id}`}>
          <ArrowLeft size={16} />
          Volver al pedido
        </Link>
      )}
      <PageTitle
        eyebrow="DEL PEDIDO A LA VENTA"
        title={`Cobrar pedido #${order.id}`}
        description={`${order.branch_name} · Registro de pago · ${order.currency}`}
      />
      {order.sale_id && onCollected && can('sales.view') ? (
        <ResumeSale saleId={order.sale_id} onResume={onCollected} />
      ) : order.sale_id ? (
        <div className="panel empty-state">
          <h2>Este pedido ya tiene una venta.</h2>
          {can('sales.view') && (
            <Link
              className="button primary"
              to={`${terminal ? '/pos' : ''}/ventas/${order.sale_id}`}
            >
              Ver recibo
            </Link>
          )}
        </div>
      ) : order.status === 'cancelled' ? (
        <div className="notice">Este pedido está cancelado y no puede cobrarse.</div>
      ) : !settings.data.data.configured ? (
        <div className="panel empty-state">
          <h2>Confirma el cálculo antes de cobrar.</h2>
          <p>La empresa debe elegir el tratamiento de impuestos y confirmar el redondeo.</p>
          {can('sales.configure') ? (
            <Link className="button primary" to="/ventas/configuracion">
              Configurar ventas
            </Link>
          ) : (
            <p>Solicita la configuración a una persona con permiso para administrar ventas.</p>
          )}
        </div>
      ) : (
        <CheckoutForm
          order={order}
          settings={settings.data.data}
          terminal={terminal}
          onCollected={onCollected}
          onLockChange={onLockChange}
        />
      )}
    </>
  )
}

function ResumeSale({ saleId, onResume }: { saleId: number; onResume: (sale: Sale) => void }) {
  const query = useQuery({
    queryKey: ['sale', saleId],
    queryFn: () => api<{ data: Sale }>(`sales/${saleId}`),
    refetchOnMount: 'always',
  })
  useEffect(() => {
    if (query.data && !query.isFetching && !query.error) onResume(query.data.data)
  }, [query.data, query.isFetching, query.error, onResume])
  return query.error ? (
    <CatalogError error={query.error} onRetry={() => void query.refetch()} />
  ) : (
    <Loading />
  )
}

function CheckoutForm({
  order,
  settings,
  terminal,
  onCollected,
  onLockChange,
}: {
  order: Order
  settings: SalesSettings
  terminal: boolean
} & EmbeddedCheckout) {
  const can = useCan()
  const reservations = usePaymentReservations(order.id, order.branch_id)
  const reservationsReady = !!reservations.data && !reservations.error
  const initialHeld = (reservations.data?.data.pending_count ?? 0) > 0
  const client = useQueryClient()
  const digital = !!onCollected
  const OptionsPanel = digital ? 'details' : 'div'
  const navigate = useNavigate()
  const adjustments = useSaleAdjustments()
  const [couponCode, setCouponCode] = useState<string | null>(null)
  const [couponInput, setCouponInput] = useState('')
  const [redemption, setRedemption] = useState<RedemptionSelection | null>(null)
  const [cashId, setCashId] = useState('')
  const [received, setReceived] = useState('')
  const [paymentAmount, setPaymentAmount] = useState<string | null>(null)
  const [allocateTip, setAllocateTip] = useState(false)
  const [paymentTip, setPaymentTip] = useState('0')
  const [splitCount, setSplitCount] = useState('')
  const [accountNumber, setAccountNumber] = useState('1')
  const [result, setResult] = useState<Sale | null>(null)
  const [captureBusy, setCaptureBusy] = useState(false)
  const [proof, setProof] = useState<{ key: string; id: number } | null>(null)
  const [instrument, setInstrument] = useState<PaymentInstrument | null>(null)
  const [chosenMethod, setChosenMethod] = useState<PaymentMethod | null>(null)
  const methods = useDefaultPaymentMethod(order.branch_id, order.channel, order.id)
  const method = chosenMethod ?? methods.data?.data[0]
  const isCash = method?.kind === 'cash'
  const quoteParams = new URLSearchParams(adjustments.params)
  if (redemption) {
    quoteParams.set('discount_type', 'fixed')
    quoteParams.set('discount_amount', '0')
    quoteParams.delete('discount_value')
    Object.entries(redemption).forEach(([key, value]) => quoteParams.set(key, String(value)))
  }
  if (couponCode) {
    quoteParams.set('coupon_code', couponCode)
    quoteParams.set('discount_type', 'fixed')
    quoteParams.set('discount_amount', '0')
    quoteParams.delete('discount_value')
  }
  if (splitCount) quoteParams.set('split_count', splitCount)
  const quote = useQuery({
    queryKey: ['sale-quote', order.id, quoteParams.toString()],
    queryFn: ({ signal }) =>
      api<{ data: SaleQuote }>(`orders/${order.id}/quote?${quoteParams}`, { signal }),
    refetchOnWindowFocus: false,
    refetchOnReconnect: false,
    staleTime: Infinity,
  })
  const cash = useSalesCash(order.branch_id)
  const selected =
    cash.data?.data.find((item) => String(item.id) === cashId) ??
    (cashId === '' ? cash.data?.data[0] : undefined)
  const [pendingVerification, setPendingVerification] = useState<PaymentVerification | null>(null)
  const [requestReview, setRequestReview] = useState(false)
  const verify =
    method?.configuration?.verification_requirement === 'required' ||
    (method?.configuration?.verification_requirement === 'optional' &&
      requestReview &&
      method.verification_available !== false)
  const existingRequests = useQuery({
    queryKey: ['payment-verifications', 'order', order.id],
    queryFn: ({ signal }) =>
      api<{ data: PaymentVerification[] }>(
        `payment-verifications?order_id=${order.id}&status=pending`,
        { signal },
      ),
    enabled: can('payments.verification.request'),
    refetchOnWindowFocus: false,
  })
  const activeVerification = pendingVerification ?? existingRequests.data?.data[0]
  const finishSale = async (sale: Sale) => {
    if (onCollected) onCollected(sale)
    else if (!can('sales.view')) setResult(sale)
    await Promise.all(
      [
        'sales',
        ...(can('sales.view') ? ['order'] : []),
        'orders',
        'cash-registers',
        'cash-sessions',
        'cash-session',
        'cash-movements',
        'payment-history',
        'checkout-cash',
        'pos-cash',
        'operation-context',
        'table-active-order',
        'table-orders',
        'dining-occupancy',
        'customer-points',
        'loyalty-redemption-context',
      ].map((key) => client.invalidateQueries({ queryKey: [key] })),
    )
    if (!onCollected && can('sales.view')) navigate(`${terminal ? '/pos' : ''}/ventas/${sale.id}`)
  }
  const operation = useOperation<Sale | PaymentVerification>(
    `orders/${order.id}/${verify ? 'payment-verifications' : 'collect'}`,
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
  }, [onLockChange, operation.locked, captureBusy])
  const normalizedReceived = received.replace(',', '.')
  const account = quote.data?.data.accounts_preview.find(
    (part) => String(part.number) === accountNumber,
  )
  const paymentLimit = account?.amount ?? quote.data?.data.total
  const normalizedPayment = (paymentAmount ?? paymentLimit?.replace(/00$/, '') ?? '0').replace(
    ',',
    '.',
  )
  const proofContext = {
    branch_id: order.branch_id,
    order_id: order.id,
    cash_session_id: selected?.id ?? 0,
    amount: normalizedPayment,
    ...(instrument
      ? { instrument_id: instrument.id, instrument_revision: instrument.revision }
      : {}),
  }
  const proofKey = JSON.stringify([
    proofContext,
    method?.id,
    method?.revision,
    quote.data?.data.order_revision,
  ])
  const evidenceId = proof?.key === proofKey ? proof.id : null
  const paymentValid =
    /^(?:0|[1-9][0-9]{0,14})(?:\.[0-9]{1,2})?$/.test(normalizedPayment) &&
    moneyUnits(normalizedPayment) > 0n &&
    !!quote.data &&
    moneyUnits(normalizedPayment) <= moneyUnits(paymentLimit ?? '0')
  let change: string | null = null
  if (paymentValid && /^(?:0|[1-9][0-9]{0,14})(?:\.[0-9]{1,2})?$/.test(normalizedReceived)) {
    const difference = moneyUnits(normalizedReceived) - moneyUnits(normalizedPayment)
    if (difference >= 0n) change = unitsToMoney(difference)
  }
  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    if (operation.uncertain) {
      operation.send({})
      return
    }
    if (!reservationsReady || initialHeld || !quote.data || !selected || !method) return
    operation.send({
      order_revision: quote.data.data.order_revision,
      settings_revision: quote.data.data.settings_revision,
      cash_session_id: selected.id,
      cash_revision: selected.revision,
      ...adjustments.payload,
      ...(couponCode && quote.data.data.coupon_redemption
        ? {
            discount_type: 'fixed',
            discount_amount: '0',
            coupon_code: couponCode,
            coupon_revision: quote.data.data.coupon_redemption.revision,
            expected_coupon_uses: quote.data.data.coupon_redemption.expected_uses,
          }
        : {}),
      ...(redemption ? { discount_type: 'fixed', discount_amount: '0', ...redemption } : {}),
      discount_reason: new FormData(event.currentTarget).get('discount_reason') || null,
      payment_method_id: method.id,
      method_revision: method.revision,
      ...(evidenceId ? { evidence_id: evidenceId } : {}),
      ...(instrument
        ? { instrument_id: instrument.id, instrument_revision: instrument.revision }
        : {}),
      payment_reference: new FormData(event.currentTarget).get('payment_reference') || null,
      payment_amount: normalizedPayment,
      ...(allocateTip && moneyUnits(quote.data.data.tip_amount) > 0n
        ? { tip_allocation_enabled: true, tip_allocation_amount: paymentTip.replace(',', '.') }
        : {}),
      ...(splitCount
        ? { split_count: Number(splitCount), account_number: Number(accountNumber) }
        : {}),
      received_amount: isCash ? normalizedReceived : normalizedPayment,
      expected_total: quote.data.data.total.replace(/00$/, ''),
    })
  }
  const presentation = usePaymentPresentation(
    digital,
    operation.locked || captureBusy || !!activeVerification || !!received || paymentAmount !== null,
  )
  if (activeVerification && !operation.locked && !captureBusy)
    return (
      <PaymentVerificationPending
        request={activeVerification}
        onPaid={finishSale}
        onReleased={() => {
          setPendingVerification(null)
          void existingRequests.refetch()
          void quote.refetch()
        }}
      />
    )
  if (result)
    return (
      <>
        <SalePrintButton sale={result} />
        <SaleReceipt sale={result} />
        {terminal && (
          <Link className="button primary" to="/pos">
            Nueva operación POS
          </Link>
        )}
      </>
    )
  return (
    <div
      className={`checkout-layout${digital ? ' digital-checkout' : ''} ${presentation.className}`}
      style={presentation.style}
    >
      <form className="panel form-stack checkout-form" onSubmit={submit}>
        <div className="panel-heading">
          <h2>
            <Banknote size={19} />
            Registrar cobro
          </h2>
        </div>
        <PaymentReservationNotice state={reservations} />
        {digital && (
          <div className="digital-pay-total">
            <span>TOTAL A COBRAR</span>
            <strong>
              {quote.data && !quote.error
                ? formatMoney(quote.data.data.total, order.currency)
                : '—'}
            </strong>
            <small>
              {selected ? `${selected.name} · Caja abierta` : 'Selecciona una caja abierta'}
            </small>
            {isCash && (
              <div className="digital-tender-status" aria-live="polite">
                <div>
                  <span>Recibido</span>
                  <strong>
                    {formatMoney(normalizedReceived.replace(/\.$/, '.0') || '0', order.currency)}
                  </strong>
                </div>
              </div>
            )}
            {quote.data &&
              paymentValid &&
              moneyUnits(normalizedPayment) < moneyUnits(quote.data.data.total) && (
                <b>
                  {account ? `Cobrar ${account.label}` : 'Este abono'}:{' '}
                  {formatMoney(normalizedPayment, order.currency)}
                </b>
              )}
          </div>
        )}
        <fieldset
          disabled={operation.locked || captureBusy}
          className={`form-stack${digital ? ' payment-controls-grid' : ''}`}
        >
          <div className={digital ? 'payment-secondary-scroll' : 'form-stack'}>
            <ErrorNotice error={operation.error || cash.error || quote.error || methods.error} />
            <OperationNotice uncertain={operation.uncertain} />
            {method?.configuration?.verification_requirement === 'optional' &&
              method.verification_available !== false &&
              can('payments.verification.request') && (
                <label>
                  <input
                    type="checkbox"
                    checked={requestReview}
                    onChange={(e) => setRequestReview(e.target.checked)}
                  />{' '}
                  Enviar a verificacion antes de cobrar
                </label>
              )}
            {verify && (
              <p className="small muted">
                Se enviara una solicitud. El pago se registrara cuando una persona autorizada lo
                apruebe.
              </p>
            )}
            {digital ? (
              <div className="digital-payment-methods" role="group" aria-label="Métodos de pago">
                {methods.data?.data.map((item) => (
                  <button
                    style={{ borderColor: methodColors[item.configuration?.color ?? 'ocean'] }}
                    key={item.id}
                    type="button"
                    aria-label={`Pagar con ${item.name}`}
                    aria-pressed={item.id === method?.id}
                    onClick={() => {
                      setChosenMethod(item)
                      setInstrument(null)
                    }}
                  >
                    <MethodVisual method={item} />
                    <span>{item.name}</span>
                    <small>{item.kind === 'cash' ? 'Efectivo' : 'Registro manual'}</small>
                  </button>
                ))}
                {(methods.data?.meta.last_page ?? 1) > 1 && (
                  <PaymentMethodField
                    branchId={order.branch_id}
                    channel={order.channel}
                    orderId={order.id}
                    method={method}
                    onPick={(value) => {
                      setChosenMethod(value)
                      setInstrument(null)
                    }}
                  />
                )}
              </div>
            ) : (
              <PaymentMethodField
                branchId={order.branch_id}
                channel={order.channel}
                orderId={order.id}
                method={method}
                onPick={(value) => {
                  setChosenMethod(value)
                  setInstrument(null)
                }}
              />
            )}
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
                  branchId={order.branch_id}
                  currency={order.currency}
                  kind={method.configuration.instrument_kind}
                  value={instrument}
                  onPick={setInstrument}
                />
              )}
            {!isCash && method && (
              <>
                <p className="notice">
                  Registro manual no efectivo. No se verifica con una pasarela ni modifica el
                  efectivo de caja.
                </p>
                <Field label="Referencia del pago">
                  <input
                    name="payment_reference"
                    required={method.configuration?.require_reference ?? true}
                    maxLength={120}
                  />
                </Field>
              </>
            )}
            {digital && isCash && <ChangeDueDisplay amount={change} currency={order.currency} />}
            <OptionsPanel className={digital ? 'digital-payment-options' : 'form-stack'}>
              {digital && (
                <summary>
                  <SlidersHorizontal size={16} /> Ajustes · abono · caja
                </summary>
              )}
              {!digital && can('sales.view') && (
                <>
                  <Field
                    label="Dividir cuenta"
                    hint="Elige las partes antes del primer pago. Se conserva una venta y un recibo."
                  >
                    <select
                      value={splitCount}
                      onChange={(event) => {
                        setSplitCount(event.target.value)
                        setAccountNumber('1')
                        setPaymentAmount(null)
                        setReceived('')
                      }}
                    >
                      <option value="">Sin división</option>
                      {Array.from({ length: 19 }, (_, index) => index + 2).map((count) => (
                        <option key={count} value={count}>
                          {count} partes iguales
                        </option>
                      ))}
                    </select>
                  </Field>
                  {!!quote.data?.data.accounts_preview.length && (
                    <Field label="Cuenta del primer pago">
                      <select
                        value={accountNumber}
                        onChange={(event) => {
                          setAccountNumber(event.target.value)
                          setPaymentAmount(null)
                          setReceived('')
                        }}
                      >
                        {quote.data.data.accounts_preview.map((part) => (
                          <option key={part.number} value={part.number}>
                            {part.label} · {formatMoney(part.amount, order.currency)}
                          </option>
                        ))}
                      </select>
                    </Field>
                  )}
                </>
              )}
              {can('sales.view') && (!digital || isCash) && (
                <Field
                  label="Importe de este pago"
                  hint="Puedes registrar el total o un abono. El resto quedará como saldo pendiente."
                >
                  <input
                    value={paymentAmount ?? paymentLimit?.replace(/00$/, '') ?? ''}
                    onChange={(event) => setPaymentAmount(event.target.value)}
                    inputMode="decimal"
                    required
                    pattern="[0-9]+([.,][0-9]{1,2})?"
                  />
                </Field>
              )}
              <SaleAdjustments
                state={adjustments}
                canDiscount={can('sales.discount') && !redemption}
                canTip={settings.tip_enabled && can('sales.tips')}
                fetching={quote.isFetching}
              />
              {quote.data && moneyUnits(quote.data.data.tip_amount) > 0n && (
                <div className="form-stack">
                  <label className="check-line">
                    <input
                      type="checkbox"
                      checked={allocateTip}
                      onChange={(event) => setAllocateTip(event.target.checked)}
                    />{' '}
                    Desglosar propina en cada pago de esta cuenta
                  </label>
                  {allocateTip && (
                    <Field
                      label="Propina incluida en este pago"
                      hint="Forma parte del importe del pago; no se suma de nuevo. Esta cuenta conservara el desglose en abonos y devoluciones."
                    >
                      <input
                        value={paymentTip}
                        onChange={(event) => setPaymentTip(event.target.value)}
                        inputMode="decimal"
                        required
                        pattern="[0-9]+([.,][0-9]{1,2})?"
                      />
                    </Field>
                  )}
                </div>
              )}
              {['orders.view', 'customers.view', 'loyalty.redeem', 'sales.discount'].every(can) && (
                <LoyaltyRedemptionControl
                  orderId={order.id}
                  currency={order.currency}
                  locked={operation.locked}
                  applied={redemption}
                  quoted={
                    !quote.error && !quote.isFetching ? quote.data?.data.loyalty_redemption : null
                  }
                  onApply={(selection) => {
                    adjustments.clearDiscount()
                    setRedemption(selection)
                    setCouponCode(null)
                    setPaymentAmount(null)
                    setReceived('')
                    setAccountNumber('1')
                  }}
                />
              )}
              {['orders.view', 'sales.discount', 'coupons.redeem'].every(can) && (
                <section aria-label="Cupón de descuento">
                  <Field label="Código de cupón">
                    <input
                      disabled={operation.locked || captureBusy}
                      maxLength={30}
                      value={couponInput}
                      onChange={(e) => setCouponInput(e.target.value.toUpperCase())}
                    />
                  </Field>
                  <button
                    type="button"
                    disabled={operation.locked || !/^[A-Z0-9_-]{1,30}$/.test(couponInput.trim())}
                    onClick={() => {
                      adjustments.clearDiscount()
                      setRedemption(null)
                      setCouponCode(couponInput.trim())
                      setPaymentAmount(null)
                      setReceived('')
                      setAccountNumber('1')
                    }}
                  >
                    Aplicar cupón al total
                  </button>
                  {couponCode && (
                    <>
                      <p>
                        {!quote.error && !quote.isFetching && quote.data?.data.coupon_redemption
                          ? `Cupón ${quote.data.data.coupon_redemption.code} · descuento ${formatMoney(quote.data.data.coupon_redemption.discount_amount, order.currency)}`
                          : 'Cupón seleccionado · requiere cotización válida'}
                      </p>
                      <button
                        type="button"
                        disabled={operation.locked || captureBusy}
                        onClick={() => {
                          setCouponCode(null)
                          setPaymentAmount(null)
                          setReceived('')
                        }}
                      >
                        Quitar cupón
                      </button>
                    </>
                  )}
                  <small>
                    No se combina con puntos ni otros descuentos. El uso se registra al crear la
                    venta, incluso con abono. Las devoluciones no reponen el cupo.
                  </small>
                </section>
              )}
              <Field label="Caja para recibir el cobro">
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
            </OptionsPanel>
            {!cash.isPending && !cash.data?.data.length && (
              <p className="notice">
                No hay cajas abiertas en esta sucursal.
                {can('cash.view') && <Link to="/caja"> Ir a caja</Link>}
              </p>
            )}
          </div>
          <div className={digital ? 'payment-tender-dock' : 'form-stack'}>
            {isCash && (
              <>
                <Field
                  label="Efectivo recibido"
                  hint="Registra el dinero entregado por el cliente. El servidor confirma el cambio."
                >
                  <input
                    data-cash-received="true"
                    value={received}
                    onChange={(event) => setReceived(event.target.value)}
                    inputMode="decimal"
                    required
                    pattern="[0-9]+([.,][0-9]{1,2})?"
                    autoComplete="off"
                  />
                </Field>
                {digital && (
                  <>
                    <div
                      className="digital-cash-shortcuts"
                      role="group"
                      aria-label="Importes rápidos"
                    >
                      <button
                        type="button"
                        disabled={!paymentValid}
                        onClick={() => setReceived(normalizedPayment)}
                      >
                        Exacto
                      </button>
                      {order.currency === 'COP' &&
                        ['20000', '50000', '100000'].map((amount) => (
                          <button type="button" key={amount} onClick={() => setReceived(amount)}>
                            {formatMoney(amount, order.currency)}
                          </button>
                        ))}
                    </div>
                    <CashTenderKeypad value={received} onChange={setReceived} />
                  </>
                )}
                <div className="checkout-change">
                  <span>Cambio a entregar</span>
                  <strong>{change === null ? '—' : formatMoney(change, order.currency)}</strong>
                </div>
              </>
            )}
            {digital && !isCash && (
              <>
                <Field label="Importe de este pago">
                  <input
                    value={paymentAmount ?? paymentLimit?.replace(/00$/, '') ?? ''}
                    onChange={(event) => setPaymentAmount(event.target.value)}
                    inputMode="decimal"
                    required
                    pattern="[0-9]+([.,][0-9]{1,2})?"
                  />
                </Field>
                <CashTenderKeypad
                  label="Importe"
                  value={paymentAmount ?? paymentLimit?.replace(/00$/, '') ?? ''}
                  onChange={setPaymentAmount}
                />
              </>
            )}
          </div>
        </fieldset>
        {operation.error instanceof ApiError && operation.error.status === 409 && (
          <button
            type="button"
            className="button secondary checkout-review-data"
            onClick={() => {
              operation.reset()
              adjustments.reset()
              setRedemption(null)
              setCouponCode(null)
              setCouponInput('')
              void client.invalidateQueries({ queryKey: ['loyalty-redemption-context', order.id] })
              void client.invalidateQueries({ queryKey: ['sales-settings'] })
              void quote.refetch()
              void cash.refetch()
              setChosenMethod(null)
              void methods.refetch()
              void client.invalidateQueries({ queryKey: ['order', order.id] })
            }}
          >
            <RefreshCw size={16} />
            Revisar datos actuales
          </button>
        )}
        <p className="muted small checkout-confirmation-note">
          {isCash
            ? 'Al confirmar registras una venta y el ingreso neto de efectivo en caja.'
            : 'Al confirmar registras una venta con pago manual no efectivo, sin movimiento de efectivo.'}{' '}
          El recibo es interno; no es una factura electrónica.
        </p>
        <Submit
          pending={operation.isPending}
          disabled={
            !operation.uncertain &&
            (!reservationsReady ||
              initialHeld ||
              !quote.data ||
              quote.isError ||
              quote.isFetching ||
              !selected ||
              !adjustments.ready ||
              !method ||
              captureBusy ||
              (method.configuration?.evidence_requirement === 'required' && !evidenceId) ||
              (method.configuration?.instrument_requirement === 'required' && !instrument) ||
              !paymentValid ||
              (method.partial_mixed_available === false &&
                ((paymentAmount !== null &&
                  moneyUnits(paymentAmount.replace(',', '.')) !==
                    moneyUnits(paymentLimit ?? '0')) ||
                  !!splitCount)) ||
              methods.isError ||
              (isCash && change === null))
          }
        >
          {operation.uncertain
            ? 'Reintentar cobro'
            : verify
              ? 'Enviar a verificacion'
              : isCash
                ? 'Confirmar cobro en efectivo'
                : 'Confirmar pago manual'}
        </Submit>
      </form>
      <section className="panel checkout-summary pos-payment-account">
        <div className="panel-heading">
          <h2>
            {digital
              ? order.dining_session_id
                ? 'Cuenta de la mesa'
                : 'Cuenta del pedido'
              : 'Resumen del cobro'}
          </h2>
          <span className="pill neutral">Pedido #{order.id}</span>
          {digital && order.customer_name && (
            <strong className="payment-customer-name">{order.customer_name}</strong>
          )}
        </div>
        {digital && can('sales.view') && (
          <fieldset disabled={operation.locked || captureBusy} className="pos-split-fieldset">
            <PosSplitAccounts
              count={splitCount}
              selected={accountNumber}
              parts={quote.data?.data.accounts_preview ?? []}
              currency={order.currency}
              pending={quote.isPending || quote.isFetching}
              error={quote.isError}
              onCount={(count) => {
                setSplitCount(count)
                setAccountNumber('1')
                setPaymentAmount(null)
                setReceived('')
              }}
              onSelect={(number) => {
                setAccountNumber(number)
                setPaymentAmount(null)
                setReceived('')
              }}
            />
          </fieldset>
        )}
        {!digital && !!quote.data?.data.accounts_preview.length && (
          <div className="notice">
            <span>
              {quote.data.data.accounts_preview
                .map((part) => `${part.label}: ${formatMoney(part.amount, order.currency)}`)
                .join(' · ')}
              . Los centavos sobrantes se asignan a las primeras cuentas.
            </span>
          </div>
        )}
        {digital ? (
          <div className="digital-checkout-lines">
            <table aria-label="Detalle de la cuenta">
              <thead>
                <tr>
                  <th>Cant.</th>
                  <th>Producto</th>
                  <th>Importe</th>
                </tr>
              </thead>
              <tbody>
                {order.items?.map((item) => (
                  <tr key={item.id}>
                    <td>
                      <span className="digital-checkout-quantity">{item.quantity}</span>
                    </td>
                    <td>
                      <strong>{item.product_name}</strong>
                      {item.variant_name && <small>{item.variant_name}</small>}
                      {item.notes && <small>{item.notes}</small>}
                      <ModifierDetails
                        groups={item.modifiers_snapshot}
                        basePrice={item.base_unit_price}
                        currency={order.currency}
                      />
                    </td>
                    <td>{formatMoney(item.line_subtotal, order.currency)}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        ) : (
          <>
            <SavedCombos combos={order.combos} items={order.items} currency={order.currency} />
            {order.items
              ?.filter((item) => !item.order_combo_id)
              .map((item) => (
                <div className="checkout-order-line" key={item.id}>
                  <div>
                    {item.quantity}× {item.product_name}
                    {item.variant_name && ` · ${item.variant_name}`}
                    {item.notes && <p className="muted small">{item.notes}</p>}
                    <PriceDetails context={item.price_snapshot} currency={order.currency} />
                    <AvailabilityDetails context={item.availability_snapshot} />
                    <ModifierDetails
                      groups={item.modifiers_snapshot}
                      basePrice={item.base_unit_price}
                      currency={order.currency}
                    />
                  </div>
                  <strong>{formatMoney(item.line_subtotal, order.currency)}</strong>
                </div>
              ))}
          </>
        )}
        <OptionsPanel className={digital ? 'digital-account-breakdown' : undefined}>
          {digital && <summary>Desglose de importes e impuestos</summary>}
          {quote.isPending ? (
            <Loading />
          ) : quote.data && !quote.error ? (
            <>
              <SaleAmounts amounts={quote.data.data} />
              <TaxBreakdownDetails
                breakdown={quote.data.data.tax_breakdown}
                delivery={quote.data.data.delivery_charge}
                currency={order.currency}
              />
            </>
          ) : (
            <p className="muted">Revisa los datos para calcular el total.</p>
          )}
        </OptionsPanel>
        <p className="muted small">
          Subtotal y cálculo confirmados por el servidor. Redondeo a dos decimales, mitades hacia
          arriba.
        </p>
      </section>
    </div>
  )
}
