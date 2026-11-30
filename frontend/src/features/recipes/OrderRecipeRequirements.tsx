import { useState } from 'react'
import { useMutation } from '@tanstack/react-query'
import { api } from '../../lib/api'
import { Modal, Field, ErrorNotice } from '../../components/ui'
type Requirements = {
  complete: boolean
  basis: string
  ingredients: { inventory_item_id: number; name: string; quantity: string; unit: string }[]
  lines: {
    order_item_id: number
    name: string
    complete: boolean
    reason?: string
    unmapped_options?: number[]
    recipe_version?: number
  }[]
}
export function OrderRecipeRequirements({ onClose }: { onClose: () => void }) {
  const [order, setOrder] = useState('')
  const q = useMutation({
    mutationFn: async () => {
      const { data } = await api<{ data: { revision: number } }>(`orders/${order}`)
      return api<{ data: Requirements }>(
        `recipes/orders/${order}/requirements?revision=${data.revision}`,
      )
    },
  })
  return (
    <Modal title="Ingredientes de un pedido" onClose={onClose}>
      <p>
        Consulta teórica con las recetas actuales. Los combos se cuentan por sus componentes, una
        sola vez.
      </p>
      <form
        className="form-stack"
        onSubmit={(e) => {
          e.preventDefault()
          q.mutate()
        }}
      >
        <Field label="Número de pedido">
          <input
            required
            type="number"
            min={1}
            value={order}
            disabled={q.isPending}
            onChange={(e) => {
              setOrder(e.target.value)
              q.reset()
            }}
          />
        </Field>
        <button className="button primary" disabled={q.isPending}>
          Consultar ingredientes
        </button>
      </form>
      <ErrorNotice error={q.error} />
      {q.data && (
        <>
          <p role="status">
            <strong>
              {q.data.data.complete ? 'Configuración completa' : 'Configuración incompleta'}
            </strong>
          </p>
          <p>{q.data.data.basis}</p>
          {q.data.data.lines.map((l) => (
            <p key={l.order_item_id}>
              {l.name} · {l.reason ?? `Receta v${l.recipe_version}`}
              {!!l.unmapped_options?.length &&
                ` · Faltan reglas para ${l.unmapped_options.length} opciones.`}
            </p>
          ))}
          <div className="table-scroll">
            <table>
              <thead>
                <tr>
                  <th>Insumo</th>
                  <th>Cantidad teórica</th>
                </tr>
              </thead>
              <tbody>
                {q.data.data.ingredients.map((l) => (
                  <tr key={l.inventory_item_id}>
                    <td>{l.name}</td>
                    <td>
                      {l.quantity.replace(/\.?0+$/, '')} {l.unit}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </>
      )}
    </Modal>
  )
}
