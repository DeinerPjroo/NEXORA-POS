import { useQuery } from '@tanstack/react-query'
import { api } from '../../lib/api'
import { ErrorNotice } from '../../components/ui'
import { useSession } from '../auth/SessionProvider'

type Result = {
  status: 'disabled' | 'finalized' | 'incomplete' | 'nothing_pending' | 'shortage' | 'ready'
  basis: string
  checked_at: string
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
  autoCheck = false,
}: {
  order: string
  revision: number
  autoCheck?: boolean
}) {
  const { session } = useSession()
  const q = useQuery({
    queryKey: ['order-ingredient-availability', order, revision],
    enabled: autoCheck,
    retry: false,
    gcTime: 0,
    refetchOnWindowFocus: false,
    refetchOnReconnect: false,
    queryFn: ({ signal }) =>
      api<{ data: Result }>(
        `inventory-consumption/orders/${order}/availability?revision=${revision}`,
        { signal },
      ),
  })
  return (
    <section className="recipe-rule-card">
      <button
        type="button"
        className="button"
        disabled={q.isFetching}
        onClick={() => void q.refetch()}
      >
        {q.isFetching ? 'Comprobando ingredientes…' : 'Comprobar disponibilidad de ingredientes'}
      </button>
      <ErrorNotice error={q.error} />
      {q.data && !q.isFetching && !q.error && (
        <>
          <strong role="status">{states[q.data.data.status]}</strong>
          <p>{q.data.data.basis}</p>
          <small>
            Consulta realizada:{' '}
            {new Date(q.data.data.checked_at).toLocaleString('es-CO', {
              timeZone: session?.company.timezone,
            })}
          </small>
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
