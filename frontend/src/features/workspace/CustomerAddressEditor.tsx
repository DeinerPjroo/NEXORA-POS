import { useState } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import { ErrorNotice, Field, Modal } from '../../components/ui'
import { deliveryContactFields, type DeliveryContact } from '../orders/DeliveryCustomerFields'
import { useOperation } from '../operations/useOperation'
import { OperationNotice } from '../operations/OperationNotice'
import type { Customer } from './CustomersPage'

export function CustomerAddressEditor({
  customer,
  address,
  onClose,
}: {
  customer: Customer
  address: Customer['addresses'][number] | null
  onClose: () => void
}) {
  const cache = useQueryClient()
  const [label, setLabel] = useState(address?.label ?? '')
  const [active, setActive] = useState(address?.is_active ?? true)
  const [contact, setContact] = useState<DeliveryContact>(
    () =>
      Object.fromEntries(
        deliveryContactFields.map(([key]) => [
          key,
          address?.[key] ??
            (key === 'recipient_name' ? customer.name : key === 'phone' ? customer.phone : ''),
        ]),
      ) as DeliveryContact,
  )
  const op = useOperation<Customer>(
    `customers/${customer.id}/addresses${address ? `/${address.id}` : ''}`,
    async (result) => {
      cache.setQueryData(['customer-detail', customer.id], { data: result })
      await cache.invalidateQueries({ queryKey: ['admin-customers'] })
      await cache.invalidateQueries({ queryKey: ['delivery-customer-search'] })
      onClose()
    },
    address ? 'PUT' : 'POST',
  )
  return (
    <Modal
      title={address ? 'Editar dirección' : 'Nueva dirección'}
      onClose={onClose}
      locked={op.locked}
    >
      <ErrorNotice error={op.error} />
      <OperationNotice uncertain={op.uncertain} />
      <form
        className="form-stack"
        onSubmit={(e) => {
          e.preventDefault()
          op.send({
            ...contact,
            label,
            is_active: active,
            revision: customer.revision,
            ...(address ? { address_revision: address.revision } : {}),
          })
        }}
      >
        <fieldset className="form-stack" disabled={op.locked}>
          <p>
            <strong>{customer.name}</strong> · Esta dirección se usará en nuevos pedidos. Los
            domicilios ya registrados conservan su dirección original.
          </p>
          <Field label="Nombre de la dirección">
            <input
              required
              maxLength={60}
              value={label}
              onChange={(e) => setLabel(e.target.value)}
              placeholder="Casa, trabajo…"
            />
          </Field>
          {deliveryContactFields.map(([key, , title, max]) => (
            <Field key={key} label={title}>
              {key === 'address' || key === 'instructions' || key === 'location_reference' ? (
                <textarea
                  required={key === 'address'}
                  minLength={key === 'address' ? 5 : undefined}
                  maxLength={max}
                  value={contact[key]}
                  onChange={(e) => setContact({ ...contact, [key]: e.target.value })}
                  rows={2}
                />
              ) : (
                <input
                  required={key === 'recipient_name' || key === 'phone'}
                  type={key === 'phone' ? 'tel' : 'text'}
                  minLength={key === 'phone' ? 3 : undefined}
                  maxLength={max}
                  value={contact[key]}
                  onChange={(e) => setContact({ ...contact, [key]: e.target.value })}
                />
              )}
            </Field>
          ))}
          <label>
            <input type="checkbox" checked={active} onChange={(e) => setActive(e.target.checked)} />{' '}
            Dirección activa
          </label>
          <small>
            Archivar conserva el historial. Se permiten hasta 20 direcciones activas por cliente.
          </small>
        </fieldset>
        <div className="form-actions">
          <button type="button" disabled={op.locked} onClick={onClose}>
            Cancelar
          </button>
          <button className="button-primary" disabled={op.isPending}>
            {op.uncertain ? 'Reintentar dirección' : 'Guardar dirección'}
          </button>
        </div>
      </form>
    </Modal>
  )
}
