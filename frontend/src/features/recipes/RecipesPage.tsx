import { useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { api } from '../../lib/api'
import { ErrorNotice, Field, Loading, Modal, PageTitle } from '../../components/ui'
import { Pagination, useDebounce } from '../catalog/catalog-ui'
import type { CatalogPage } from '../catalog/types'
import { useCan } from '../auth/SessionProvider'
import { useOperation } from '../operations/useOperation'
import { OperationNotice } from '../operations/OperationNotice'

type Option = { id: number; name: string; revision?: number; unit?: string }
type Ingredient = {
  inventory_item_id: number
  item_name: string
  quantity: string
  unit: string
  base_quantity?: string
  base_unit: string
}
type Version = {
  id: number
  version: number
  name: string
  description: string | null
  yield_quantity: string
  yield_unit: string
  portions: number
  waste_percent: string
  is_active: boolean
  reason: string
  created_at: string
  actor?: { name: string }
  ingredients: Ingredient[]
}
type Recipe = { id: number; revision: number; product: Option; current: Version }
const labels: Record<string, string> = {
  unit: 'Unidades',
  kg: 'Kilogramos',
  g: 'Gramos',
  l: 'Litros',
  ml: 'Mililitros',
}

export function RecipesPage() {
  const can = useCan()
  const [search, setSearch] = useState('')
  const [page, setPage] = useState(1)
  const term = useDebounce(search)
  const [editing, setEditing] = useState<{ recipe?: Recipe; copy?: boolean } | null>(null)
  const [history, setHistory] = useState<Recipe | null>(null)
  const q = useQuery({
    queryKey: ['recipes', page, term],
    queryFn: () =>
      api<CatalogPage<Recipe>>(`recipes?page=${page}&search=${encodeURIComponent(term)}`),
  })
  return (
    <>
      <PageTitle
        eyebrow="PRODUCCIÓN"
        title="Recetas y Costos"
        description="Recetas base por producto. Cantidades por rendimiento declarado; aún sin costos ni consumo automático."
        action={
          can('recipes.manage') && (
            <button className="button primary" onClick={() => setEditing({})}>
              Nueva receta
            </button>
          )
        }
      />
      <div className="catalog-toolbar">
        <input
          aria-label="Buscar recetas"
          placeholder="Buscar receta"
          value={search}
          onChange={(e) => {
            setSearch(e.target.value)
            setPage(1)
          }}
        />
        <button onClick={() => void q.refetch()}>Actualizar</button>
      </div>
      <ErrorNotice error={q.error} />
      {q.isPending && <Loading />}
      <div className="table-scroll">
        <table>
          <thead>
            <tr>
              <th>Receta / producto</th>
              <th>Rendimiento</th>
              <th>Porciones</th>
              <th>Estado</th>
              <th>Versión</th>
              <th>Acciones</th>
            </tr>
          </thead>
          <tbody>
            {q.data?.data.map((r) => (
              <tr key={r.id}>
                <td>
                  <strong>{r.current.name}</strong>
                  <br />
                  {r.product.name}
                </td>
                <td>
                  {r.current.yield_quantity} {labels[r.current.yield_unit]}
                </td>
                <td>{r.current.portions}</td>
                <td>{r.current.is_active ? 'Activa' : 'Inactiva'}</td>
                <td>{r.revision}</td>
                <td>
                  <button onClick={() => setHistory(r)}>Ver versiones</button>
                  {can('recipes.manage') && (
                    <>
                      <button onClick={() => setEditing({ recipe: r })}>Editar</button>
                      <button onClick={() => setEditing({ recipe: r, copy: true })}>
                        Duplicar
                      </button>
                    </>
                  )}
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
      {q.data && <Pagination meta={q.data.meta} onPage={setPage} pending={q.isFetching} />}
      {editing && (
        <Editor recipe={editing.recipe} copy={editing.copy} onClose={() => setEditing(null)} />
      )}
      {history && <History recipe={history} onClose={() => setHistory(null)} />}
    </>
  )
}

function Picker({
  kind,
  onSelect,
}: {
  kind: 'products' | 'ingredients'
  onSelect: (o: Option) => void
}) {
  const [search, setSearch] = useState('')
  const [page, setPage] = useState(1)
  const term = useDebounce(search)
  const q = useQuery({
    queryKey: ['recipe-options', kind, page, term],
    queryFn: () =>
      api<CatalogPage<Option>>(
        `recipes/options?kind=${kind}&page=${page}&search=${encodeURIComponent(term)}`,
      ),
  })
  return (
    <section>
      <Field label={kind === 'products' ? 'Buscar producto' : 'Buscar insumo'}>
        <input
          value={search}
          onChange={(e) => {
            setSearch(e.target.value)
            setPage(1)
          }}
        />
      </Field>
      <ErrorNotice error={q.error} />
      <div className="catalog-toolbar">
        {q.data?.data.map((o) => (
          <button type="button" key={o.id} onClick={() => onSelect(o)}>
            {o.name}
            {o.unit && ` · ${labels[o.unit]}`}
          </button>
        ))}
      </div>
      {q.data && <Pagination meta={q.data.meta} onPage={setPage} pending={q.isFetching} />}
    </section>
  )
}

function Editor({
  recipe,
  copy,
  onClose,
}: {
  recipe?: Recipe
  copy?: boolean
  onClose: () => void
}) {
  const initial = recipe?.current
  const [product, setProduct] = useState<Option | null>(copy ? null : (recipe?.product ?? null))
  const [name, setName] = useState(initial ? `${initial.name}${copy ? ' (copia)' : ''}` : '')
  const [description, setDescription] = useState(initial?.description ?? '')
  const [yieldQuantity, setYield] = useState(initial?.yield_quantity ?? '1')
  const [yieldUnit, setYieldUnit] = useState(initial?.yield_unit ?? 'unit')
  const [portions, setPortions] = useState(String(initial?.portions ?? 1))
  const [waste, setWaste] = useState(initial?.waste_percent ?? '0')
  const [active, setActive] = useState(initial?.is_active ?? true)
  const [lines, setLines] = useState<Ingredient[]>(initial?.ingredients ?? [])
  const [reason, setReason] = useState('')
  const client = useQueryClient()
  const updating = !!recipe && !copy
  const operation = useOperation(
    updating ? `recipes/${recipe.id}` : 'recipes',
    async () => {
      onClose()
      await client.invalidateQueries({ queryKey: ['recipes'] })
    },
    updating ? 'PUT' : 'POST',
  )
  return (
    <Modal
      title={updating ? 'Editar receta' : copy ? 'Duplicar para otro producto' : 'Nueva receta'}
      locked={operation.locked}
      onClose={onClose}
    >
      <ErrorNotice error={operation.error} />
      <OperationNotice uncertain={operation.uncertain} />
      <form
        onSubmit={(e) => {
          e.preventDefault()
          if (!product) return
          operation.send({
            revision: updating ? recipe.revision : 0,
            product_id: product.id,
            product_revision: product.revision,
            name,
            description,
            yield_quantity: yieldQuantity.replace(',', '.'),
            yield_unit: yieldUnit,
            portions: Number(portions),
            waste_percent: waste.replace(',', '.'),
            is_active: active,
            reason,
            ingredients: lines.map((l) => ({
              inventory_item_id: l.inventory_item_id,
              quantity: l.quantity.replace(',', '.'),
              unit: l.unit,
            })),
          })
        }}
      >
        <fieldset className="form-stack" disabled={operation.locked}>
          <strong>Producto: {product?.name ?? 'Selecciona un producto'}</strong>
          {!updating && <Picker kind="products" onSelect={setProduct} />}
          <Field label="Nombre de la receta">
            <input
              required
              maxLength={120}
              value={name}
              onChange={(e) => setName(e.target.value)}
            />
          </Field>
          <Field label="Descripción">
            <textarea
              maxLength={2000}
              value={description}
              onChange={(e) => setDescription(e.target.value)}
            />
          </Field>
          <div className="catalog-toolbar">
            <Field label="Rendimiento final">
              <input
                required
                inputMode="decimal"
                value={yieldQuantity}
                onChange={(e) => setYield(e.target.value)}
              />
            </Field>
            <Field label="Unidad de rendimiento">
              <select value={yieldUnit} onChange={(e) => setYieldUnit(e.target.value)}>
                {Object.entries(labels).map(([k, v]) => (
                  <option key={k} value={k}>
                    {v}
                  </option>
                ))}
              </select>
            </Field>
            <Field label="Porciones por rendimiento">
              <input
                required
                type="number"
                min={1}
                max={100000}
                value={portions}
                onChange={(e) => setPortions(e.target.value)}
              />
            </Field>
          </div>
          <Field label="Merma prevista (%)">
            <input
              required
              inputMode="decimal"
              value={waste}
              onChange={(e) => setWaste(e.target.value)}
            />
          </Field>
          <small>
            Declara ingredientes brutos para el rendimiento final indicado. La merma es informativa;
            no se suma otra vez a las cantidades.
          </small>
          <h3>Ingredientes del rendimiento completo</h3>
          <Picker
            kind="ingredients"
            onSelect={(o) =>
              setLines((previous) =>
                previous.some((l) => l.inventory_item_id === o.id) || previous.length >= 100
                  ? previous
                  : [
                      ...previous,
                      {
                        inventory_item_id: o.id,
                        item_name: o.name,
                        quantity: '1',
                        unit: o.unit!,
                        base_unit: o.unit!,
                      },
                    ],
              )
            }
          />
          {lines.map((l, i) => (
            <div className="catalog-toolbar" key={l.inventory_item_id}>
              <strong>{l.item_name}</strong>
              <Field label={`Cantidad de ${l.item_name}`}>
                <input
                  required
                  inputMode="decimal"
                  value={l.quantity}
                  onChange={(e) =>
                    setLines(
                      lines.map((x, n) => (n === i ? { ...x, quantity: e.target.value } : x)),
                    )
                  }
                />
              </Field>
              <Field label={`Unidad de ${l.item_name}`}>
                <select
                  value={l.unit}
                  onChange={(e) =>
                    setLines(lines.map((x, n) => (n === i ? { ...x, unit: e.target.value } : x)))
                  }
                >
                  {(l.base_unit === 'kg'
                    ? ['kg', 'g']
                    : l.base_unit === 'l'
                      ? ['l', 'ml']
                      : ['unit']
                  ).map((u) => (
                    <option key={u} value={u}>
                      {labels[u]}
                    </option>
                  ))}
                </select>
              </Field>
              <button type="button" onClick={() => setLines(lines.filter((_, n) => n !== i))}>
                Quitar {l.item_name}
              </button>
            </div>
          ))}
          <label>
            <input type="checkbox" checked={active} onChange={(e) => setActive(e.target.checked)} />{' '}
            Receta activa
          </label>
          <Field label="Motivo del cambio">
            <input
              required
              minLength={3}
              maxLength={250}
              value={reason}
              onChange={(e) => setReason(e.target.value)}
            />
          </Field>
        </fieldset>
        <button
          type="submit"
          className="button primary"
          disabled={operation.isPending || !product || !lines.length}
        >
          {operation.uncertain ? 'Reintentar exactamente' : 'Guardar versión'}
        </button>
      </form>
    </Modal>
  )
}

function History({ recipe, onClose }: { recipe: Recipe; onClose: () => void }) {
  const [page, setPage] = useState(1)
  const q = useQuery({
    queryKey: ['recipe-versions', recipe.id, page],
    queryFn: () => api<CatalogPage<Version>>(`recipes/${recipe.id}/versions?page=${page}`),
  })
  return (
    <Modal title={`Versiones · ${recipe.product.name}`} onClose={onClose}>
      <ErrorNotice error={q.error} />
      {q.data?.data.map((v) => (
        <details key={v.id}>
          <summary>
            Versión {v.version} · {v.name} · {v.is_active ? 'Activa' : 'Inactiva'} · {v.created_at}
          </summary>
          <p>{v.description}</p>
          <p>
            Responsable: {v.actor?.name} · Motivo: {v.reason}
          </p>
          <p>
            Rendimiento {v.yield_quantity} {labels[v.yield_unit]} · {v.portions} porciones · Merma
            prevista {v.waste_percent}%
          </p>
          <table>
            <thead>
              <tr>
                <th>Insumo</th>
                <th>Cantidad declarada</th>
                <th>Cantidad base</th>
              </tr>
            </thead>
            <tbody>
              {v.ingredients.map((l) => (
                <tr key={l.inventory_item_id}>
                  <td>{l.item_name}</td>
                  <td>
                    {l.quantity} {l.unit}
                  </td>
                  <td>
                    {l.base_quantity} {l.base_unit}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </details>
      ))}
      {q.data && <Pagination meta={q.data.meta} onPage={setPage} pending={q.isFetching} />}
    </Modal>
  )
}
