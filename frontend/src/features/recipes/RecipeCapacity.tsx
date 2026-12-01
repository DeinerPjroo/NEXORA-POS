import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { api } from '../../lib/api'
import { Modal, ErrorNotice } from '../../components/ui'
import { OperationalBranchPicker } from '../operations/OperationalBranchPicker'
import type { OperationalBranch } from '../operations/types'

type Result = {
  status: string
  capacity: string | null
  basis: string
  reason?: string
  ingredients: {
    inventory_item_id: number
    name: string
    unit: string
    available_quantity: string
    capacity: string
  }[]
}
export function RecipeCapacity({
  recipeId,
  revision,
  onClose,
}: {
  recipeId: number
  revision: number
  onClose: () => void
}) {
  const context = useQuery({
    queryKey: ['consumption-context'],
    queryFn: () => api<{ branches: OperationalBranch[] }>('inventory-consumption/context'),
  })
  const [branch, setBranch] = useState<number | null>(null)
  const selected = branch ?? context.data?.branches.find((b) => b.is_active)?.id ?? null
  const q = useQuery({
    queryKey: ['recipe-capacity', recipeId, revision, selected],
    enabled: !!selected,
    gcTime: 0,
    retry: false,
    refetchOnWindowFocus: false,
    queryFn: ({ signal }) =>
      api<{ data: Result }>(
        `inventory-consumption/recipes/${recipeId}/capacity?branch_id=${selected}&revision=${revision}`,
        { signal },
      ),
  })
  return (
    <Modal title="Capacidad por ingredientes" onClose={onClose}>
      <OperationalBranchPicker
        branches={context.data?.branches ?? []}
        value={selected}
        onChange={setBranch}
      />
      <button type="button" disabled={!selected || q.isFetching} onClick={() => void q.refetch()}>
        Actualizar capacidad
      </button>
      <ErrorNotice error={context.error ?? q.error} />
      {q.isFetching && <p role="status">Calculando capacidad…</p>}
      {q.data && !q.error && !q.isFetching && (
        <>
          {q.data.data.status === 'low_stock' && (
            <strong role="status">Existencias bajas según el umbral de la sucursal</strong>
          )}
          {q.data.data.status === 'shortage' && <strong role="alert">Insumos insuficientes</strong>}
          <strong role="status">
            {q.data.data.capacity !== null
              ? `${q.data.data.capacity} unidades base preparables`
              : q.data.data.status === 'disabled'
                ? 'Política de consumo desactivada'
                : (q.data.data.reason ?? 'Sin ingredientes descontables; no se calcula capacidad')}
          </strong>
          <p>{q.data.data.basis}</p>
          <div className="table-scroll">
            <table>
              <thead>
                <tr>
                  <th>Insumo</th>
                  <th>Stock autorizado</th>
                  <th>Unidades que permite</th>
                </tr>
              </thead>
              <tbody>
                {q.data.data.ingredients.map((i) => (
                  <tr key={i.inventory_item_id}>
                    <td>{i.name}</td>
                    <td>
                      {i.available_quantity} {i.unit}
                    </td>
                    <td>{i.capacity}</td>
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
