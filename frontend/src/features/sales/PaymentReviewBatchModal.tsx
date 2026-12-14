import { useState, type FormEvent } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import { ErrorNotice, Field, Modal, Submit, useToast } from '../../components/ui'
import { formatMoney, moneyUnits } from '../../lib/money'
import { ApiError } from '../../lib/api'
import { useOperation } from '../operations/useOperation'
import { OperationNotice } from '../operations/OperationNotice'
import type { PaymentEntry, PaymentReview } from './payment-history-types'

export function PaymentReviewBatchModal({
  entries: initial,
  onClose,
}: {
  entries: PaymentEntry[]
  onClose: () => void
}) {
  const [entries] = useState(initial)
  const [observed, setObserved] = useState<Record<number, string>>({})
  const [reference, setReference] = useState('')
  const [confirmed, setConfirmed] = useState(false)
  const client = useQueryClient()
  const toast = useToast()
  const ready =
    confirmed &&
    !!reference.trim() &&
    entries.every((entry) => {
      const amount = (observed[entry.id] ?? '').replace(',', '.')
      return (
        /^(?:0|[1-9][0-9]{0,14})(?:\.[0-9]{1,2})?$/.test(amount) &&
        moneyUnits(amount) === moneyUnits(entry.net_paid_amount)
      )
    })
  const operation = useOperation<PaymentReview[]>('finance/payment-review-batches', async () => {
    await Promise.all(
      ['payment-history', 'payment-reviews', 'cash-settlement'].map((key) =>
        client.invalidateQueries({ queryKey: [key] }),
      ),
    )
    toast('Conciliacion agrupada registrada. Los importes financieros se conservan.')
    onClose()
  })
  function submit(event: FormEvent) {
    event.preventDefault()
    if (operation.uncertain) return operation.send({})
    if (!ready) return
    operation.send({
      reference: reference.trim(),
      review_confirmed: confirmed,
      lines: entries.map((entry) => ({
        payment_id: entry.id,
        sale_revision: entry.sale_revision,
        review_revision: entry.review_revision,
        expected_net_amount: entry.net_paid_amount.slice(0, -2),
        observed_amount: observed[entry.id].replace(',', '.'),
      })),
    })
  }
  return (
    <Modal title="Conciliar pagos seleccionados" onClose={onClose}>
      <form className="form-stack" onSubmit={submit}>
        <p>
          Compara cada pago con tu soporte e introduce el importe observado. Se guardan todos o
          ninguno. Para diferencias o liquidaciones con comisiones, usa la revision individual; no
          se reparten importes automaticamente.
        </p>
        <ErrorNotice error={operation.error} />
        <OperationNotice uncertain={operation.uncertain} />
        <fieldset className="form-stack" disabled={operation.locked}>
          {entries.map((entry) => (
            <Field
              key={entry.id}
              label={`Observado para pago ${entry.id}`}
              hint={`${entry.receipt_code} · ${entry.method_name} · Neto: ${formatMoney(entry.net_paid_amount, entry.currency)} · ${entry.reference ?? 'Sin referencia original'}`}
            >
              <input
                inputMode="decimal"
                value={observed[entry.id] ?? ''}
                onChange={(event) => {
                  setObserved({ ...observed, [entry.id]: event.target.value })
                  setConfirmed(false)
                }}
              />
            </Field>
          ))}
          <Field label="Referencia del soporte del lote">
            <input
              value={reference}
              maxLength={120}
              onChange={(event) => {
                setReference(event.target.value)
                setConfirmed(false)
              }}
            />
          </Field>
          <label className="check-line">
            <input
              type="checkbox"
              checked={confirmed}
              onChange={(event) => setConfirmed(event.target.checked)}
            />
            Confirmo que verifique cada importe en mi soporte. Esto no es una confirmacion bancaria
            automatica.
          </label>
        </fieldset>
        {operation.error instanceof ApiError && operation.error.status === 409 && (
          <p className="notice">
            Un pago o su revision cambio. Cierra y vuelve a seleccionar los pagos para revisar los
            datos actuales.
          </p>
        )}
        <div className="form-actions">
          <button
            type="button"
            className="button secondary"
            disabled={operation.locked}
            onClick={onClose}
          >
            Volver
          </button>
          <Submit pending={operation.isPending} disabled={!operation.uncertain && !ready}>
            {operation.uncertain ? 'Reintentar lote exacto' : 'Confirmar conciliacion agrupada'}
          </Submit>
        </div>
      </form>
    </Modal>
  )
}
