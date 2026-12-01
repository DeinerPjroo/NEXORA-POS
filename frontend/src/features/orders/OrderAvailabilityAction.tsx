import { useState } from 'react'
import { Modal } from '../../components/ui'
import { useCan, useSession } from '../auth/SessionProvider'
import type { Order } from '../operations/types'
import { OrderIngredientAvailability } from '../recipes/OrderIngredientAvailability'

export function OrderAvailabilityAction({
  order,
  disabled = false,
  pendingAdditions = false,
}: {
  order?: Order
  disabled?: boolean
  pendingAdditions?: boolean
}) {
  const can = useCan()
  const { screenBlocked } = useSession()
  const [snapshot, setSnapshot] = useState<{
    id: number
    revision: number
    pending: boolean
  } | null>(null)
  if (screenBlocked || !can('orders.view') || !can('recipes.view') || !can('inventory.view'))
    return null
  return (
    <>
      <button
        type="button"
        disabled={disabled || !order || ['cancelled', 'delivered'].includes(order.status)}
        title={
          !order
            ? 'Guarda el pedido antes de comprobar ingredientes'
            : 'Consultar ingredientes del pedido registrado'
        }
        onClick={() => {
          if (order)
            setSnapshot({ id: order.id, revision: order.revision, pending: pendingAdditions })
        }}
      >
        Ingredientes
      </button>
      {snapshot && (
        <Modal title={`Ingredientes · Pedido #${snapshot.id}`} onClose={() => setSnapshot(null)}>
          {snapshot.pending && (
            <p className="notice" role="status">
              Hay adiciones sin guardar. Esta consulta solo incluye los productos registrados;
              guarda los cambios y vuelve a comprobar.
            </p>
          )}
          <OrderIngredientAvailability
            key={`${snapshot.id}:${snapshot.revision}`}
            order={String(snapshot.id)}
            revision={snapshot.revision}
            autoCheck
          />
        </Modal>
      )}
    </>
  )
}
