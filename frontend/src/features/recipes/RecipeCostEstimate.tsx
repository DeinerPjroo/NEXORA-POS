import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { api } from '../../lib/api'
import { Modal, Field, ErrorNotice } from '../../components/ui'
import { OperationalBranchPicker } from '../operations/OperationalBranchPicker'
import type { OperationalBranch } from '../operations/types'
import { formatMoney } from '../../lib/money'
import { useCan } from '../auth/SessionProvider'
import { PaymentReportExport } from '../sales/PaymentReportExport'

type Comparison = {
  available: boolean
  reason?: string
  currency: string
  basis: string
  priced_at: string
  timezone: string
  net_price?: string
  customer_total?: string
  tax_amount?: string
  ingredient_cost: string | null
  ingredient_margin?: string | null
  food_cost_percent?: string | null
  ingredient_margin_percent?: string | null
}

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
  productId,
  initialBranch,
  initialDate,
  onClose,
}: {
  recipeId: number
  versionId: number
  productId?: number | null
  initialBranch?: number | null
  initialDate?: string
  onClose: () => void
}) {
  const context = useCostContext()
  const can = useCan()
  const [compare, setCompare] = useState(false)
  const [channel, setChannel] = useState('dine_in')
  const [branch, setBranch] = useState<number | null>(initialBranch ?? null)
  const selected = branch ?? context.data?.branches[0]?.id ?? null
  const [date, setDate] = useState<string | null>(initialDate ?? null)
  const [options, setOptions] = useState<number[]>([])
  const choices = useQuery({
    queryKey: ['recipe-product-options', productId],
    enabled: !!productId,
    queryFn: ({ signal }) =>
      api<{ data: { options: { id: number; name: string; group_name: string }[] } }>(
        `recipes/product-options/${productId}`,
        { signal },
      ),
  })
  const asOf = date ?? context.data?.business_date ?? ''
  const params = new URLSearchParams({ branch_id: String(selected), as_of: asOf })
  if (compare) {
    params.set('compare', '1')
    params.set('channel', channel)
  }
  options.forEach((id) => params.append('option_ids[]', String(id)))
  const requestParams = params.toString()
  const q = useQuery({
    queryKey: ['recipe-estimate', recipeId, versionId, selected, asOf, options, compare, channel],
    enabled: !!selected && /^\d{4}-\d{2}-\d{2}$/.test(asOf),
    queryFn: ({ signal }) => {
      return api<{
        data: CostResult & {
          selected_portion: (CostResult & { unmapped_option_ids: number[] }) | null
          comparison: Comparison | null
        }
      }>(`recipe-costs/recipes/${recipeId}/versions/${versionId}?${requestParams}`, { signal })
    },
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
      {!!productId && can('catalog.view') && (
        <div className="form-grid">
          <label>
            <input
              type="checkbox"
              checked={compare}
              onChange={(event) => setCompare(event.target.checked)}
            />{' '}
            Comparar precio actual
          </label>
          {compare && (
            <Field label="Canal del precio">
              <select value={channel} onChange={(event) => setChannel(event.target.value)}>
                <option value="dine_in">Mesa</option>
                <option value="takeaway">Para llevar</option>
                <option value="delivery">Domicilio</option>
              </select>
            </Field>
          )}
        </div>
      )}
      {!!choices.data?.data.options.length && (
        <fieldset className="recipe-cost-options">
          <legend>Opciones para una porción</legend>
          <p>Consulta de costo; la selección comercial se valida al tomar el pedido.</p>
          {choices.data.data.options.map((option) => (
            <label key={option.id}>
              <input
                type="checkbox"
                checked={options.includes(option.id)}
                disabled={!options.includes(option.id) && options.length >= 20}
                onChange={(event) =>
                  setOptions((current) =>
                    event.target.checked
                      ? [...current, option.id].sort((a, b) => a - b)
                      : current.filter((id) => id !== option.id),
                  )
                }
              />
              {option.group_name} · {option.name}
            </label>
          ))}
        </fieldset>
      )}
      <ErrorNotice error={context.error ?? choices.error ?? q.error} />
      {q.isPending && <p role="status">Consultando costos…</p>}
      {q.data && !q.isError && (
        <>
          {q.data.data.comparison && <PriceComparison result={q.data.data.comparison} />}
          {q.data.data.selected_portion && (
            <section aria-label="Costo con modificadores">
              <h3>Una porción con opciones seleccionadas</h3>
              {q.data.data.selected_portion.unmapped_option_ids.length > 0 && (
                <p role="status">
                  Hay opciones sin regla de ingredientes. El costo total permanece incompleto.
                </p>
              )}
              <CostSummary result={q.data.data.selected_portion} />
            </section>
          )}
          <section aria-label="Costo base">
            {q.data.data.selected_portion ? (
              <details>
                <summary>Ver receta base · rendimiento completo</summary>
                <CostSummary result={q.data.data} />
              </details>
            ) : (
              <>
                <h3>Receta base · rendimiento completo</h3>
                <CostSummary result={q.data.data} />
              </>
            )}
          </section>
          <div className="recipe-cost-export">
            <PaymentReportExport
              key={requestParams}
              domain="production"
              recipeVersion={{ recipeId, versionId }}
              params={`${requestParams}&export=1`}
              ready={!q.isFetching}
            />
          </div>
        </>
      )}
    </Modal>
  )
}
function PriceComparison({ result }: { result: Comparison }) {
  const money = (value: string | null | undefined) =>
    value == null ? 'Incompleto' : formatMoney(value, result.currency)
  return (
    <section className="recipe-price-comparison" aria-label="Precio y Food Cost">
      <h3>Comparación estimada · una porción</h3>
      {result.available ? (
        <>
          <dl>
            <div>
              <dt>Precio final al cliente</dt>
              <dd>{money(result.customer_total)}</dd>
            </div>
            <div>
              <dt>Precio neto sin impuestos</dt>
              <dd>{money(result.net_price)}</dd>
            </div>
            <div>
              <dt>Ingredientes estimados</dt>
              <dd>{money(result.ingredient_cost)}</dd>
            </div>
            <div>
              <dt>Margen sobre ingredientes</dt>
              <dd>{money(result.ingredient_margin)}</dd>
            </div>
            <div>
              <dt>Food Cost</dt>
              <dd>
                {result.food_cost_percent == null
                  ? 'No disponible'
                  : `${result.food_cost_percent}%`}
              </dd>
            </div>
            <div>
              <dt>Margen porcentual</dt>
              <dd>
                {result.ingredient_margin_percent == null
                  ? 'No disponible'
                  : `${result.ingredient_margin_percent}%`}
              </dd>
            </div>
          </dl>
        </>
      ) : (
        <p role="status">{result.reason}</p>
      )}
      <p className="recipe-cost-note">
        {result.basis} Precio consultado:{' '}
        {new Date(result.priced_at).toLocaleString('es-CO', { timeZone: result.timezone })}.
      </p>
    </section>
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
