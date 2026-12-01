import { useMutation } from '@tanstack/react-query'
import { api } from '../../lib/api'
import { ErrorNotice } from '../../components/ui'

type Result = {
  status: 'disabled' | 'finalized' | 'incomplete' | 'nothing_pending' | 'shortage' | 'ready'
  basis: string
  skipped_consumed_lines: number
  ingredients: {
    inventory_item_id: number
    name: string
    unit: string
    required_quantity: string
    available_quantity: string
    missing_quantity: string
  }[]
  issues: { order_item_id: number; name: string; reason: string }[]
}
const states = {
  disabled: 'Activa y configura la política de consumo para comprobar el stock autorizado.',
  finalized: 'Pedido finalizado o sucursal inactiva.',
  incomplete: 'Configuración incompleta: no se puede confirmar la disponibilidad.',
  nothing_pending: 'No quedan líneas pendientes de consumo.',
  shortage: 'Faltan ingredientes para las líneas pendientes.',
  ready: 'Stock autorizado suficiente en esta consulta.',
}
export function OrderIngredientAvailability({
  order,
  revision,
}: {
  order: string
  revision: number
}) {
  const q = useMutation({
    mutationFn: () =>
      api<{ data: Result }>(
        `inventory-consumption/orders/${order}/availability?revision=${revision}`,
      ),
  })
  return (
    <section className="recipe-rule-card">
      <button className="button" disabled={q.isPending} onClick={() => q.mutate()}>
        Comprobar disponibilidad de ingredientes
      </button>
      <ErrorNotice error={q.error} />
      {q.data && (
        <>
          <strong role="status">{states[q.data.data.status]}</strong>
          <p>{q.data.data.basis}</p>
          <small>Líneas ya consumidas excluidas: {q.data.data.skipped_consumed_lines}</small>
          {q.data.data.issues.map((i) => (
            <p key={i.order_item_id}>
              {i.name}: {i.reason}
            </p>
          ))}
          {!!q.data.data.ingredients.length && (
            <div className="table-scroll">
              <table>
                <thead>
                  <tr>
                    <th>Insumo</th>
                    <th>Necesario</th>
                    <th>Stock autorizado</th>
                    <th>Faltante</th>
                  </tr>
                </thead>
                <tbody>
                  {q.data.data.ingredients.map((i) => (
                    <tr key={i.inventory_item_id}>
                      <td>
                        {i.name} ({i.unit})
                      </td>
                      <td>{i.required_quantity}</td>
                      <td>{i.available_quantity}</td>
                      <td>
                        <strong>{i.missing_quantity}</strong>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
        </>
      )}
    </section>
  )
}
