import { RecipeCapacity } from './RecipeCapacity'
import { useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { api } from '../../lib/api'
import { ErrorNotice, Field, Loading, Modal, PageTitle } from '../../components/ui'
import { Pagination, useDebounce } from '../catalog/catalog-ui'
import type { CatalogPage } from '../catalog/types'
import { useCan } from '../auth/SessionProvider'
import { useOperation } from '../operations/useOperation'
import { OperationNotice } from '../operations/OperationNotice'
import { ChefHat, Search, Check, Plus, Layers, UtensilsCrossed } from 'lucide-react'
import './recipes.css'
import { ModifierRulesEditor, type RecipeRule, type ModifierOption } from './ModifierRulesEditor'
import { OrderRecipeRequirements } from './OrderRecipeRequirements'
import { Link } from 'react-router-dom'
import { RecipeCostEstimate } from './RecipeCostEstimate'

type Option = { id: number; name: string; revision?: number; unit?: string; version?: number }
type Component = {
  subrecipe_version_id: number
  name: string
  quantity: string
  unit: string
  base_unit: string
}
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
  modifier_rules: RecipeRule[]
  components: Component[]
}
type Recipe = {
  id: number
  kind: 'product' | 'virtual'
  revision: number
  product: Option | null
  variant_id: number | null
  variant?: { id: number; name: string } | null
  current: Version
}
const labels: Record<string, string> = {
  unit: 'Unidades',
  kg: 'Kilogramos',
  g: 'Gramos',
  l: 'Litros',
  ml: 'Mililitros',
}

export function RecipesPage() {
  const can = useCan()
  const [kind, setKind] = useState<'product' | 'virtual'>('product')
  const [search, setSearch] = useState('')
  const [page, setPage] = useState(1)
  const term = useDebounce(search)
  const [editing, setEditing] = useState<{ recipe?: Recipe; copy?: boolean } | null>(null)
  const [history, setHistory] = useState<Recipe | null>(null)
  const [requirements, setRequirements] = useState(false)
  const [capacity, setCapacity] = useState<{ recipeId: number; revision: number } | null>(null)
  const [costing, setCosting] = useState<{
    recipeId: number
    versionId: number
    productId?: number
  } | null>(null)
  const q = useQuery({
    queryKey: ['recipes', kind, page, term],
    queryFn: () =>
      api<CatalogPage<Recipe>>(
        `recipes?kind=${kind}&page=${page}&search=${encodeURIComponent(term)}`,
      ),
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
              {kind === 'virtual' ? 'Nueva subreceta' : 'Nueva receta'}
            </button>
          )
        }
      />
      <div className="catalog-toolbar">
        {can('inventory.view') && (
          <Link className="button" to="/admin/recetas/consumos">
            Consumos de cocina
          </Link>
        )}
        {can('inventory.view') && (
          <Link className="button" to="/admin/recetas/reporte-consumos">
            Reporte de consumos
          </Link>
        )}
        {can('catalog.costs') && can('sales.view') && can('orders.view') && (
          <Link className="button" to="/admin/recetas/rentabilidad">
            Márgenes y Food Cost
          </Link>
        )}
        {can('catalog.costs') && (
          <Link className="button" to="/admin/recetas/costos">
            Costos de insumos
          </Link>
        )}
        {can('orders.view') && (
          <button onClick={() => setRequirements(true)}>Ingredientes de un pedido</button>
        )}
        <button
          aria-pressed={kind === 'product'}
          onClick={() => {
            setKind('product')
            setPage(1)
          }}
        >
          Recetas de productos
        </button>
        <button
          aria-pressed={kind === 'virtual'}
          onClick={() => {
            setKind('virtual')
            setPage(1)
          }}
        >
          Subrecetas virtuales
        </button>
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
                  {r.product?.name ?? 'Preparación virtual · sin stock propio'}
                  {r.variant && <small> · {r.variant.name}</small>}
                </td>
                <td>
                  {r.current.yield_quantity} {labels[r.current.yield_unit]}
                </td>
                <td>{r.current.portions}</td>
                <td>{r.current.is_active ? 'Activa' : 'Inactiva'}</td>
                <td>{r.revision}</td>
                <td>
                  <button onClick={() => setHistory(r)}>Ver versiones</button>
                  {r.kind === 'product' && can('inventory.view') && (
                    <button onClick={() => setCapacity({ recipeId: r.id, revision: r.revision })}>
                      Capacidad por ingredientes
                    </button>
                  )}
                  {can('catalog.costs') && (
                    <button
                      onClick={() =>
                        setCosting({
                          recipeId: r.id,
                          versionId: r.current.id,
                          productId: r.product?.id,
                        })
                      }
                    >
                      Calcular costo
                    </button>
                  )}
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
        <Editor
          kind={kind}
          recipe={editing.recipe}
          copy={editing.copy}
          onClose={() => setEditing(null)}
        />
      )}
      {history && <History recipe={history} onClose={() => setHistory(null)} />}
      {requirements && <OrderRecipeRequirements onClose={() => setRequirements(false)} />}
      {capacity && <RecipeCapacity {...capacity} onClose={() => setCapacity(null)} />}
      {costing && <RecipeCostEstimate {...costing} onClose={() => setCosting(null)} />}
    </>
  )
}

function Picker({
  kind,
  onSelect,
}: {
  kind: 'products' | 'ingredients' | 'subrecipes'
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
    <section className="recipe-picker">
      <Field
        label={
          kind === 'products'
            ? 'Buscar producto'
            : kind === 'subrecipes'
              ? 'Buscar subreceta'
              : 'Buscar insumo'
        }
      >
        <input
          placeholder={
            kind === 'products' ? 'Escribe el nombre de la comida…' : 'Busca por nombre…'
          }
          value={search}
          onChange={(e) => {
            setSearch(e.target.value)
            setPage(1)
          }}
        />
      </Field>
      <ErrorNotice error={q.error} />
      <div className="recipe-option-grid">
        {q.data?.data.map((o) => (
          <button type="button" key={o.id} onClick={() => onSelect(o)}>
            <span className="recipe-option-icon" aria-hidden="true">
              {kind === 'products' ? <UtensilsCrossed size={17} /> : <Plus size={17} />}
            </span>
            <span>
              {o.name}
              {o.version && ` · v${o.version}`}
              {o.unit && ` · ${labels[o.unit]}`}
            </span>
          </button>
        ))}
      </div>
      {q.isPending && (
        <p className="recipe-empty" role="status">
          Buscando opciones…
        </p>
      )}
      {q.data?.data.length === 0 && (
        <p className="recipe-empty">Sin resultados. Prueba con otro nombre.</p>
      )}
      {q.data && <Pagination meta={q.data.meta} onPage={setPage} pending={q.isFetching} />}
    </section>
  )
}

function Editor({
  kind,
  recipe,
  copy,
  onClose,
}: {
  kind: 'product' | 'virtual'
  recipe?: Recipe
  copy?: boolean
  onClose: () => void
}) {
  const initial = recipe?.current
  const [product, setProduct] = useState<Option | null>(copy ? null : (recipe?.product ?? null))
  const [variant, setVariant] = useState<string>(
    !copy && recipe?.variant_id ? String(recipe.variant_id) : '',
  )
  const [rules, setRules] = useState<RecipeRule[]>(initial?.modifier_rules ?? [])
  const commercial = useQuery({
    queryKey: ['recipe-product-options', product?.id],
    enabled: kind === 'product' && !!product,
    queryFn: () =>
      api<{ data: { variants: { id: number; name: string }[]; options: ModifierOption[] } }>(
        `recipes/product-options/${product!.id}`,
      ),
  })
  const [choosingProduct, setChoosingProduct] = useState(!recipe || !!copy)
  const [name, setName] = useState(initial ? `${initial.name}${copy ? ' (copia)' : ''}` : '')
  const [description, setDescription] = useState(initial?.description ?? '')
  const [yieldQuantity, setYield] = useState(initial?.yield_quantity ?? '1')
  const [yieldUnit, setYieldUnit] = useState(initial?.yield_unit ?? 'unit')
  const [portions, setPortions] = useState(String(initial?.portions ?? 1))
  const [waste, setWaste] = useState(initial?.waste_percent ?? '0')
  const [active, setActive] = useState(initial?.is_active ?? true)
  const [lines, setLines] = useState<Ingredient[]>(initial?.ingredients ?? [])
  const [components, setComponents] = useState<Component[]>(initial?.components ?? [])
  const [reason, setReason] = useState('')
  const client = useQueryClient()
  const updating = !!recipe && !copy
  const operation = useOperation(
    updating ? `recipes/${recipe.id}` : 'recipes',
    async () => {
      onClose()
      await client.invalidateQueries({ queryKey: ['recipes'] })
      await client.invalidateQueries({ queryKey: ['recipe-options', 'subrecipes'] })
    },
    updating ? 'PUT' : 'POST',
  )
  return (
    <Modal
      className="modal recipe-editor"
      title={
        updating
          ? 'Editar receta'
          : copy
            ? 'Duplicar receta'
            : kind === 'virtual'
              ? 'Nueva subreceta'
              : 'Nueva receta'
      }
      locked={operation.locked}
      onClose={onClose}
    >
      <ErrorNotice error={operation.error} />
      <OperationNotice uncertain={operation.uncertain} />
      <form
        className="recipe-editor-form"
        onSubmit={(e) => {
          e.preventDefault()
          if (kind === 'product' && !product) return
          operation.send({
            revision: updating ? recipe.revision : 0,
            kind,
            ...(product && kind === 'product'
              ? {
                  product_id: product.id,
                  product_revision: product.revision,
                  variant_id: variant ? Number(variant) : null,
                }
              : {}),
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
            components: components.map((l) => ({
              subrecipe_version_id: l.subrecipe_version_id,
              quantity: l.quantity.replace(',', '.'),
              unit: l.unit,
            })),
            modifier_rules: rules.map((r) => ({
              modifier_option_id: r.modifier_option_id,
              mode: r.mode,
              effects: r.effects.map((e) => ({
                inventory_item_id: e.inventory_item_id,
                direction: e.direction,
                quantity: e.quantity.replace(',', '.'),
                unit: e.unit,
              })),
            })),
          })
        }}
      >
        <div className="recipe-status-strip">
          <span>
            <ChefHat size={18} />{' '}
            {kind === 'virtual' ? 'Preparación virtual' : 'Ficha de producción'}
          </span>
          <span>
            <Layers size={16} /> {lines.length} insumos · {components.length} subrecetas
          </span>
        </div>
        <fieldset className="recipe-editor-body" disabled={operation.locked}>
          <section className="recipe-section recipe-definition">
            <div className="recipe-section-title">
              <span>01</span>
              <h3>Define tu receta</h3>
            </div>
            {kind === 'product' && (
              <div className="recipe-product-selection">
                <div className="recipe-selected-product">
                  <UtensilsCrossed size={22} />
                  <div>
                    <small>PRODUCTO ASOCIADO</small>
                    <strong>{product?.name ?? 'Selecciona una comida'}</strong>
                  </div>
                  {product && <Check size={20} />}
                </div>
                {!updating && product && (
                  <button
                    type="button"
                    className="recipe-change-product"
                    onClick={() => setChoosingProduct((v) => !v)}
                  >
                    <Search size={15} />
                    {choosingProduct ? 'Cerrar selección' : 'Cambiar producto'}
                  </button>
                )}
                {!updating && choosingProduct && (
                  <Picker
                    kind="products"
                    onSelect={(o) => {
                      setProduct(o)
                      setVariant('')
                      setRules([])
                      setChoosingProduct(false)
                    }}
                  />
                )}
              </div>
            )}
            {kind === 'virtual' && (
              <p>
                Preparación virtual: sus ingredientes se desglosan proporcionalmente. No crea
                existencias de producto preparado.
              </p>
            )}
            {kind === 'product' && product && (
              <>
                <ErrorNotice error={commercial.error} />
                <Field label="Tamaño o variante">
                  <select
                    disabled={updating || commercial.isPending}
                    value={variant}
                    onChange={(e) => setVariant(e.target.value)}
                  >
                    <option value="">Producto sin variante</option>
                    {recipe?.variant &&
                      !commercial.data?.data.variants.some((v) => v.id === recipe.variant!.id) && (
                        <option value={recipe.variant.id}>{recipe.variant.name} (archivada)</option>
                      )}
                    {commercial.data?.data.variants.map((v) => (
                      <option key={v.id} value={v.id}>
                        {v.name}
                      </option>
                    ))}
                  </select>
                </Field>
                <small>
                  Cada variante tiene su propia receta. Una variante sin receta no hereda cantidades
                  del producto base.
                </small>
              </>
            )}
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
            <div className="recipe-yield-grid">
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
              Declara ingredientes brutos para el rendimiento final indicado. La merma es
              informativa; no se suma otra vez a las cantidades.
            </small>
            <label className="recipe-active">
              <input
                type="checkbox"
                checked={active}
                onChange={(e) => setActive(e.target.checked)}
              />
              Receta activa
            </label>
            <Field label="Motivo del cambio">
              <input
                required
                minLength={3}
                maxLength={250}
                value={reason}
                onChange={(e) => setReason(e.target.value)}
                placeholder="Ej. Creación o ajuste de cantidades"
              />
            </Field>
          </section>
          <section className="recipe-section recipe-composition">
            <div className="recipe-section-title">
              <span>02</span>
              <h3>Construye la preparación</h3>
            </div>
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
              <div className="recipe-ingredient-row" key={l.inventory_item_id}>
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
            <h3>Subrecetas del rendimiento completo</h3>
            <Picker
              kind="subrecipes"
              onSelect={(o) =>
                setComponents((previous) =>
                  previous.some((c) => c.subrecipe_version_id === o.id) || previous.length >= 20
                    ? previous
                    : [
                        ...previous,
                        {
                          subrecipe_version_id: o.id,
                          name: `${o.name} · v${o.version}`,
                          quantity: '1',
                          unit: o.unit!,
                          base_unit: ['g', 'kg'].includes(o.unit!)
                            ? 'kg'
                            : ['ml', 'l'].includes(o.unit!)
                              ? 'l'
                              : 'unit',
                        },
                      ],
                )
              }
            />
            <small>
              Cada selección fija una versión. Editar la subreceta después no cambia esta receta;
              para actualizarla, quita la referencia y selecciona la nueva versión.
            </small>
            {components.map((c, i) => (
              <div className="recipe-ingredient-row" key={c.subrecipe_version_id}>
                <strong>
                  {c.name} · versión #{c.subrecipe_version_id}
                </strong>
                <Field label={`Cantidad de subreceta ${i + 1}`}>
                  <input
                    required
                    inputMode="decimal"
                    value={c.quantity}
                    onChange={(e) =>
                      setComponents(
                        components.map((x, n) =>
                          n === i ? { ...x, quantity: e.target.value } : x,
                        ),
                      )
                    }
                  />
                </Field>
                <Field label={`Unidad de subreceta ${i + 1}`}>
                  <select
                    value={c.unit}
                    onChange={(e) =>
                      setComponents(
                        components.map((x, n) => (n === i ? { ...x, unit: e.target.value } : x)),
                      )
                    }
                  >
                    {(c.base_unit === 'kg'
                      ? ['kg', 'g']
                      : c.base_unit === 'l'
                        ? ['l', 'ml']
                        : ['unit']
                    ).map((u) => (
                      <option key={u} value={u}>
                        {labels[u]}
                      </option>
                    ))}
                  </select>
                </Field>
                <button
                  type="button"
                  onClick={() => setComponents(components.filter((_, n) => n !== i))}
                >
                  Quitar subreceta {i + 1}
                </button>
              </div>
            ))}
            {kind === 'product' && product && (
              <ModifierRulesEditor
                options={commercial.data?.data.options ?? []}
                rules={rules}
                onChange={setRules}
                renderIngredients={(onSelect) => <Picker kind="ingredients" onSelect={onSelect} />}
              />
            )}
          </section>
        </fieldset>
        <footer className="recipe-editor-footer">
          <span>
            <Check size={17} />
            Cada guardado conserva una nueva versión.
          </span>
          <button
            type="submit"
            className="button primary"
            disabled={
              operation.isPending ||
              rules.some((r) => r.mode === 'effects' && r.effects.length === 0) ||
              (kind === 'product' && !product) ||
              (!lines.length && !components.length)
            }
          >
            {operation.uncertain ? 'Reintentar exactamente' : 'Guardar versión'}
          </button>
        </footer>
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
    <Modal title={`Versiones · ${recipe.product?.name ?? recipe.current.name}`} onClose={onClose}>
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
          {v.components.map((c) => (
            <p key={c.subrecipe_version_id}>
              Subreceta: {c.name} · versión #{c.subrecipe_version_id} · {c.quantity} {c.unit}
            </p>
          ))}
          {v.modifier_rules.map((r) => (
            <div className="recipe-rule-card" key={r.modifier_option_id}>
              <strong>
                {r.option_name} ·{' '}
                {r.mode === 'none' ? 'Sin efecto de inventario' : 'Efectos por porción'}
              </strong>
              {r.effects.map((e, i) => (
                <p key={i}>
                  {e.direction === 'add' ? 'Agregar' : 'Retirar'} {e.quantity} {e.unit} ·{' '}
                  {e.item_name}
                </p>
              ))}
            </div>
          ))}
          <Expansion recipeId={recipe.id} versionId={v.id} />
        </details>
      ))}
      {q.data && <Pagination meta={q.data.meta} onPage={setPage} pending={q.isFetching} />}
    </Modal>
  )
}

function Expansion({ recipeId, versionId }: { recipeId: number; versionId: number }) {
  const [visible, setVisible] = useState(false)
  const q = useQuery({
    queryKey: ['recipe-expansion', recipeId, versionId],
    enabled: visible,
    queryFn: () =>
      api<{
        data: { inventory_item_id: number; name: string; unit: string; quantity: string }[]
        basis: string
      }>(`recipes/${recipeId}/versions/${versionId}/expansion`),
  })
  return (
    <>
      <button type="button" onClick={() => setVisible((v) => !v)}>
        {visible ? 'Ocultar desglose' : 'Desglosar ingredientes'}
      </button>
      {visible && (
        <>
          <ErrorNotice error={q.error} />
          <p>{q.data?.basis}</p>
          {q.data?.data.map((l) => (
            <p key={l.inventory_item_id}>
              {l.name}: {l.quantity} {l.unit}
            </p>
          ))}
        </>
      )}
    </>
  )
}
