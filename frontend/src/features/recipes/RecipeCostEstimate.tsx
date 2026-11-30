import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { api } from '../../lib/api'
import { Modal, Field, ErrorNotice } from '../../components/ui'
import { OperationalBranchPicker } from '../operations/OperationalBranchPicker'
import type { OperationalBranch } from '../operations/types'
import { formatMoney } from '../../lib/money'

export type CostContext = {
  branches: OperationalBranch[]
  currency: string
  timezone: string
  business_date: string
}
export type CostResult = {
  complete: boolean
  currency: string
  total_cost: string | null
  known_cost: string
  cost_per_portion?: string | null
  cost_per_yield_unit?: string | null
  yield_unit?: string
  yield_quantity?: string
  basis: string
  ingredients: {
    inventory_item_id: number
    name: string
    unit: string
    quantity: string
    unit_cost: string | null
    cost: string | null
    cost_status: string
  }[]
}
export function useCostContext() {
  return useQuery({
    queryKey: ['recipe-cost-context'],
    queryFn: () => api<CostContext>('recipe-costs/context'),
  })
}
export function RecipeCostEstimate({
  recipeId,
  versionId,
  onClose,
}: {
  recipeId: number
  versionId: number
  onClose: () => void
}) {
  const context = useCostContext()
  const [branch, setBranch] = useState<number | null>(null)
  const selected = branch ?? context.data?.branches[0]?.id ?? null
  const [date, setDate] = useState<string | null>(null)
  const asOf = date ?? context.data?.business_date ?? ''
  const q = useQuery({
    queryKey: ['recipe-estimate', recipeId, versionId, selected, asOf],
    enabled: !!selected && /^\d{4}-\d{2}-\d{2}$/.test(asOf),
    queryFn: () =>
      api<{ data: CostResult }>(
        `recipe-costs/recipes/${recipeId}/versions/${versionId}?branch_id=${selected}&as_of=${asOf}`,
      ),
  })
  return (
    <Modal title="Costo estimado de receta" onClose={onClose}>
      <div className="form-grid">
        <OperationalBranchPicker
          branches={context.data?.branches ?? []}
          value={selected}
          onChange={setBranch}
        />
        <Field label="Vigencia consultada">
          <input type="date" value={asOf} onChange={(e) => setDate(e.target.value)} />
        </Field>
      </div>
      <ErrorNotice error={context.error ?? q.error} />
      {q.isPending && <p role="status">Consultando costos…</p>}
      {q.data && <CostSummary result={q.data.data} />}
    </Modal>
  )
}
export function CostSummary({ result }: { result: CostResult }) {
  const money = (v: string | null | undefined) =>
    v === null || v === undefined ? 'Incompleto' : formatMoney(v, result.currency)
  return (
    <>
      <div className="recipe-cost-total" role="status">
        <small>{result.complete ? 'COSTO DE INGREDIENTES' : 'FALTAN COSTOS O CONFIGURACIÓN'}</small>
        <strong>{money(result.total_cost)}</strong>
        {!result.complete && <span>Subtotal conocido: {money(result.known_cost)}</span>}
      </div>
      {result.yield_quantity && (
        <p>
          Rendimiento completo: {result.yield_quantity}{' '}
          {(
            { unit: 'unidades', l: 'litros', kg: 'kg', g: 'g', ml: 'ml' } as Record<string, string>
          )[result.yield_unit!] ?? result.yield_unit}
          .
        </p>
      )}
      {result.cost_per_portion !== undefined && (
        <p>
          Por porción: <strong>{money(result.cost_per_portion)}</strong> · Por{' '}
          {({ unit: 'unidad', l: 'litro' } as Record<string, string>)[result.yield_unit!] ??
            result.yield_unit}
          : {money(result.cost_per_yield_unit)}
        </p>
      )}
      <div className="table-scroll">
        <table>
          <thead>
            <tr>
              <th>Insumo</th>
              <th>Cantidad</th>
              <th>Costo</th>
            </tr>
          </thead>
          <tbody>
            {result.ingredients.map((l) => (
              <tr key={l.inventory_item_id}>
                <td>{l.name}</td>
                <td>
                  {l.quantity.replace(/\.?0+$/, '')} {l.unit}
                </td>
                <td>{l.cost === null ? 'Desconocido' : formatMoney(l.cost, result.currency)}</td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
      <p className="recipe-cost-note">
        {result.basis} El total se redondea después de sumar; puede diferir de la suma de líneas
        redondeadas.
      </p>
    </>
  )
}
