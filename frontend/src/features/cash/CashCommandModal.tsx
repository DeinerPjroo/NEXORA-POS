import { useState } from 'react'
import type { FormEvent } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useNavigate } from 'react-router-dom'
import { api } from '../../lib/api'
import { formatMoney } from '../../lib/money'
import { ErrorNotice, Field, Modal, Submit, useToast } from '../../components/ui'
import { useCan, useSession } from '../auth/SessionProvider'
import { useOperation } from '../operations/useOperation'
import { OperationNotice } from '../operations/OperationNotice'
import type { CashRegister, CashSession } from '../operations/types'

type Props = {
  mode: 'register' | 'open' | 'income' | 'expense' | 'close'
  register?: CashRegister
  session?: CashSession
  completion?: boolean
  branchId?: number
  onClose: () => void
}
export function CashCommandModal({
  mode,
  register,
  session,
  branchId,
  completion = false,
  onClose,
}: Props) {
  const { session: identity } = useSession()
  const can = useCan()
  const [completionKind, setCompletionKind] = useState<
    'order' | 'supplier' | 'recovery' | 'courier_return' | 'courier_settle'
  >(
    can('sales.collect') || can('sales.refund')
      ? 'order'
      : can('payables.pay')
        ? 'supplier'
        : can('payables.recover')
          ? 'recovery'
          : 'courier_return',
  )
  const [orderNumber, setOrderNumber] = useState('')
  const [lookup, setLookup] = useState<number | null>(null)
  const [revision] = useState(session?.revision)
  const [currency] = useState(session?.currency ?? identity!.company.currency)
  const client = useQueryClient()
  const navigate = useNavigate()
  const toast = useToast()
  const path =
    mode === 'register'
      ? 'cash/registers'
      : mode === 'open'
        ? `cash/registers/${register!.id}/open`
        : `cash/sessions/${session!.id}/${mode === 'close' ? 'close' : 'movements'}`
  const operation = useOperation<{ id: number }>(path, async (result) => {
    await Promise.all(
      ['cash-registers', 'cash-sessions', 'cash-session', 'cash-movements', 'overview'].map((key) =>
        client.invalidateQueries({ queryKey: [key] }),
      ),
    )
    toast(
      mode === 'close'
        ? 'Cierre de caja registrado.'
        : mode === 'open'
          ? 'Caja abierta.'
          : mode === 'register'
            ? 'Nueva caja creada.'
            : 'Movimiento de caja registrado.',
    )
    onClose()
    if (mode === 'open') navigate(`/caja/sesiones/${result.id}`)
  })
  const order = useQuery({
    queryKey: ['cash-completion-order', lookup],
    queryFn: ({ signal }) =>
      api<{
        data: {
          id: number
          branch_id: number
          currency: string
          revision: number
          sale_id: number | null
          customer_name: string | null
        }
      }>(`orders/${lookup}`, { signal }),
    enabled: completion && completionKind === 'order' && lookup !== null && !operation.locked,
    retry: false,
    refetchOnWindowFocus: false,
  })
  const sale = useQuery({
    queryKey: ['cash-completion-sale', order.data?.data.sale_id],
    queryFn: ({ signal }) =>
      api<{ data: { revision: number } }>(`sales/${order.data!.data.sale_id}`, { signal }),
    enabled:
      completion && completionKind === 'order' && !!order.data?.data.sale_id && !operation.locked,
    retry: false,
    refetchOnWindowFocus: false,
  })
  const payable = useQuery({
    queryKey: ['cash-completion-payable', lookup],
    queryFn: ({ signal }) =>
      api<{
        data: {
          payable: { id: number; branch_id: number; currency: string; document_number: string }
          balance: { revision: number; due: string }
        }
      }>(`supplier-payables/${lookup}/payment-context`, { signal }),
    enabled: completion && completionKind === 'supplier' && lookup !== null && !operation.locked,
    retry: false,
    refetchOnWindowFocus: false,
  })
  const isCustody = completionKind === 'courier_return' || completionKind === 'courier_settle'
  const custody = useQuery({
    queryKey: ['cash-completion-custody', completionKind, lookup, register?.branch_id],
    queryFn: ({ signal }) =>
      api<{
        data: {
          resource_id: number
          revision: number
          pending: string
          currency: string
          label: string
        }
      }>(
        `cash/completion-custody?kind=${completionKind}&resource_id=${lookup}&branch_id=${register!.branch_id}`,
        { signal },
      ),
    enabled: completion && isCustody && lookup !== null && !operation.locked,
    retry: false,
    refetchOnWindowFocus: false,
  })
  const recovery = useQuery({
    queryKey: ['cash-completion-recovery', lookup],
    queryFn: ({ signal }) =>
      api<{
        data: {
          payment: { id: number; branch_id: number; currency: string; method_kind: string }
          balance: { revision: number }
          remaining: { recoverable: string }
        }
      }>(`supplier-payments/${lookup}/recovery-context`, { signal }),
    enabled: completion && completionKind === 'recovery' && lookup !== null && !operation.locked,
    retry: false,
    refetchOnWindowFocus: false,
  })
  const ready =
    completion && completionKind === 'recovery'
      ? !!recovery.data &&
        !recovery.error &&
        !recovery.isFetching &&
        recovery.data.data.payment.branch_id === register?.branch_id &&
        recovery.data.data.payment.currency === currency &&
        recovery.data.data.payment.method_kind === 'cash' &&
        Number(recovery.data.data.remaining.recoverable) > 0
      : completion && isCustody
        ? !!custody.data &&
          !custody.error &&
          !custody.isFetching &&
          custody.data.data.currency === currency &&
          Number(custody.data.data.pending) > 0
        : completion && completionKind === 'supplier'
          ? !!payable.data &&
            !payable.error &&
            !payable.isFetching &&
            payable.data.data.payable.branch_id === register?.branch_id &&
            payable.data.data.payable.currency === currency &&
            Number(payable.data.data.balance.due) > 0
          : !completion ||
            (!!order.data &&
              !order.error &&
              !order.isFetching &&
              order.data.data.branch_id === register?.branch_id &&
              order.data.data.currency === currency &&
              (!order.data.data.sale_id || (!!sale.data && !sale.error && !sale.isFetching)))
  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    const values = Object.fromEntries(new FormData(event.currentTarget))
    for (const field of ['amount', 'opening_amount', 'counted_amount'])
      if (typeof values[field] === 'string') values[field] = values[field].replace(',', '.')
    if (!operation.locked && !ready) return
    operation.send({
      ...values,
      ...(mode === 'register'
        ? { branch_id: branchId }
        : mode === 'open'
          ? { currency }
          : { revision }),
      ...(mode === 'income' || mode === 'expense' ? { type: mode } : {}),
    })
  }
  const titles = {
    register: 'Una caja para tu sucursal',
    open: 'Abrir caja',
    income: 'Registrar ingreso manual',
    expense: 'Registrar egreso manual',
    close: 'Cerrar caja y registrar arqueo',
  }
  return (
    <Modal
      title={completion ? 'Atender una cuenta previa' : titles[mode]}
      onClose={onClose}
      locked={operation.locked}
    >
      <form className="form-stack" onSubmit={submit}>
        <ErrorNotice error={operation.error} />
        <OperationNotice uncertain={operation.uncertain} />
        <fieldset disabled={operation.locked} className="form-stack">
          {completion && (
            <>
              <Field label="Tipo de obligacion">
                <select
                  value={completionKind}
                  onChange={(event) => {
                    setCompletionKind(
                      event.target.value as
                        'order' | 'supplier' | 'recovery' | 'courier_return' | 'courier_settle',
                    )
                    setLookup(null)
                    setOrderNumber('')
                  }}
                >
                  {(can('sales.collect') || can('sales.refund')) && (
                    <option value="order">Cuenta de pedido</option>
                  )}
                  {can('payables.pay') && can('cash.movements') && (
                    <option value="supplier">Documento de proveedor</option>
                  )}
                  {can('payables.recover') && can('cash.movements') && (
                    <option value="recovery">Recuperacion de pago a proveedor</option>
                  )}
                  {can('orders.view') &&
                    can('orders.manage') &&
                    can('cash.view') &&
                    can('cash.movements') && (
                      <>
                        <option value="courier_return">Devolucion de fondos de repartidor</option>
                        <option value="courier_settle">Rendicion de cobro de repartidor</option>
                      </>
                    )}
                </select>
              </Field>
              <p className="operation-note">
                Esta sesión solo permite atender la obligación elegida. No admite otras cuentas ni
                movimientos manuales.
              </p>
              <Field
                label={
                  completionKind === 'recovery'
                    ? 'ID del pago al proveedor'
                    : completionKind === 'courier_return'
                      ? 'ID del repartidor'
                      : completionKind === 'courier_settle'
                        ? 'ID del cobro en reparto'
                        : completionKind === 'supplier'
                          ? 'ID del documento por pagar'
                          : 'Número del pedido'
                }
              >
                <input
                  inputMode="numeric"
                  value={orderNumber}
                  onChange={(event) => {
                    setOrderNumber(event.target.value)
                    setLookup(null)
                  }}
                  pattern="[0-9]+"
                />
              </Field>
              <button
                type="button"
                className="button secondary"
                disabled={!/^[1-9][0-9]*$/.test(orderNumber)}
                onClick={() => setLookup(Number(orderNumber))}
              >
                Consultar cuenta
              </button>
              <ErrorNotice
                error={
                  completionKind === 'recovery'
                    ? recovery.error
                    : isCustody
                      ? custody.error
                      : completionKind === 'supplier'
                        ? payable.error
                        : (order.error ?? sale.error)
                }
              />
              {completionKind === 'recovery' && recovery.data && (
                <p>
                  Pago #{recovery.data.data.payment.id} - Recuperable{' '}
                  {formatMoney(recovery.data.data.remaining.recoverable, currency)}
                </p>
              )}
              {completionKind === 'recovery' && ready && recovery.data && (
                <>
                  <input
                    type="hidden"
                    name="completion_payment_id"
                    value={recovery.data.data.payment.id}
                  />
                  <input
                    type="hidden"
                    name="completion_payment_revision"
                    value={recovery.data.data.balance.revision}
                  />
                  <input
                    type="hidden"
                    name="completion_expected_recoverable"
                    value={recovery.data.data.remaining.recoverable}
                  />
                </>
              )}
              {isCustody && custody.data && (
                <p>
                  {custody.data.data.label} · Pendiente{' '}
                  {formatMoney(custody.data.data.pending, currency)}
                </p>
              )}
              {isCustody && ready && custody.data && (
                <>
                  <input
                    type="hidden"
                    name="completion_custody_id"
                    value={custody.data.data.resource_id}
                  />
                  <input type="hidden" name="completion_custody_kind" value={completionKind} />
                  <input
                    type="hidden"
                    name="completion_custody_revision"
                    value={custody.data.data.revision}
                  />
                  <input
                    type="hidden"
                    name="completion_expected_pending"
                    value={custody.data.data.pending}
                  />
                </>
              )}
              {completionKind === 'supplier' && payable.data && (
                <p className="muted">
                  Documento {payable.data.data.payable.document_number} · Saldo{' '}
                  {formatMoney(payable.data.data.balance.due, currency)}
                </p>
              )}
              {completionKind === 'supplier' && ready && payable.data && (
                <>
                  <input
                    type="hidden"
                    name="completion_payable_id"
                    value={payable.data.data.payable.id}
                  />
                  <input
                    type="hidden"
                    name="completion_payable_revision"
                    value={payable.data.data.balance.revision}
                  />
                  <input
                    type="hidden"
                    name="completion_expected_due"
                    value={payable.data.data.balance.due}
                  />
                </>
              )}
              {completionKind === 'order' && order.data && (
                <p className="muted">
                  Pedido #{order.data.data.id} ·{' '}
                  {order.data.data.customer_name ?? 'Cuenta del restaurante'}
                </p>
              )}
              {completionKind === 'order' &&
                order.data &&
                !ready &&
                !order.isFetching &&
                !sale.isFetching && (
                  <p role="alert">Revisa que la cuenta pertenezca a esta sucursal y moneda.</p>
                )}
              {completionKind === 'order' && ready && order.data && (
                <>
                  <input type="hidden" name="completion_order_id" value={order.data.data.id} />
                  <input
                    type="hidden"
                    name="completion_order_revision"
                    value={order.data.data.revision}
                  />
                  {sale.data && (
                    <input
                      type="hidden"
                      name="completion_sale_revision"
                      value={sale.data.data.revision}
                    />
                  )}
                </>
              )}
              <Field label="Operación autorizada">
                <select name="completion_mode" key={completionKind}>
                  {completionKind === 'recovery' && (
                    <option value="supplier_recover">Recibir dinero devuelto por proveedor</option>
                  )}
                  {isCustody && (
                    <option value={completionKind}>
                      {completionKind === 'courier_return'
                        ? 'Recibir fondo devuelto'
                        : 'Recibir cobro rendido'}
                    </option>
                  )}
                  {completionKind === 'supplier' && (
                    <option value="supplier_pay">Pagar documento al proveedor</option>
                  )}
                  {completionKind === 'order' && can('sales.collect') && (
                    <option value="settle">Cobrar saldo pendiente</option>
                  )}
                  {completionKind === 'order' && can('sales.refund') && (
                    <option value="refund">Devolver o cancelar cuenta</option>
                  )}
                </select>
              </Field>
              <Field label="Motivo">
                <textarea
                  name="completion_reason"
                  required
                  minLength={3}
                  maxLength={300}
                  rows={2}
                />
              </Field>
              <label>
                <input type="checkbox" name="completion_confirmed" value="1" required /> Confirmo el
                uso exclusivo para esta cuenta.
              </label>
            </>
          )}
          {mode === 'register' ? (
            <>
              <Field label="Nombre de la caja">
                <input
                  name="name"
                  required
                  maxLength={80}
                  placeholder="Ej. Caja terraza"
                  autoFocus
                />
              </Field>
              <Field label="Código de la caja">
                <input
                  name="code"
                  required
                  pattern="[A-Za-z0-9_-]+"
                  maxLength={20}
                  placeholder="TERRAZA"
                />
              </Field>
            </>
          ) : (
            <>
              <p className="muted">
                {register?.name ?? session?.register_name} · {currency}
              </p>
              <Field
                label={
                  mode === 'open'
                    ? 'Base inicial de caja'
                    : mode === 'close'
                      ? 'Efectivo contado al cierre'
                      : 'Importe del movimiento'
                }
                hint="Sin separadores de miles. Hasta 4 decimales."
              >
                <input
                  name={
                    mode === 'open'
                      ? 'opening_amount'
                      : mode === 'close'
                        ? 'counted_amount'
                        : 'amount'
                  }
                  inputMode="decimal"
                  required
                  pattern="[0-9]+([.,][0-9]{1,4})?"
                  maxLength={20}
                  placeholder="0"
                  autoFocus
                />
              </Field>
              {mode === 'close' ? (
                <Field label="Observación del cierre">
                  <textarea name="closing_note" rows={3} maxLength={500} />
                </Field>
              ) : (
                mode !== 'open' && (
                  <Field label="Motivo del movimiento">
                    <textarea
                      name="reason"
                      required
                      minLength={3}
                      maxLength={300}
                      rows={3}
                      placeholder="Explica el origen del ingreso o el motivo del egreso."
                    />
                  </Field>
                )
              )}
            </>
          )}
        </fieldset>
        <div className="form-actions">
          <button
            type="button"
            className="button secondary"
            onClick={onClose}
            disabled={operation.locked}
          >
            Cerrar
          </button>
          <Submit pending={operation.isPending} disabled={!operation.locked && !ready}>
            {operation.uncertain
              ? 'Reintentar envío'
              : mode === 'close'
                ? 'Confirmar cierre'
                : mode === 'open'
                  ? 'Confirmar apertura'
                  : 'Guardar operación'}
          </Submit>
        </div>
      </form>
    </Modal>
  )
}
