import { useState, type ReactNode } from 'react'

export type RecipeEffect = {
  inventory_item_id: number
  item_name: string
  direction: 'add' | 'remove'
  quantity: string
  unit: string
  base_unit: string
}
export type RecipeRule = {
  modifier_option_id: number
  option_name: string
  mode: 'effects' | 'none'
  effects: RecipeEffect[]
}
export type ModifierOption = { id: number; name: string; group_name: string; kind: string }
export function ModifierRulesEditor({
  options,
  rules,
  onChange,
  renderIngredients,
}: {
  options: ModifierOption[]
  rules: RecipeRule[]
  onChange: (rules: RecipeRule[]) => void
  renderIngredients: (
    select: (item: { id: number; name: string; unit?: string }) => void,
  ) => ReactNode
}) {
  const [option, setOption] = useState('')
  const [adding, setAdding] = useState<number | null>(null)
  function update(index: number, rule: RecipeRule) {
    onChange(rules.map((r, i) => (i === index ? rule : r)))
  }
  return (
    <details className="recipe-commercial-rules">
      <summary>Reglas de adicionales y exclusiones · {rules.length} configuradas</summary>
      <p>
        Cantidades por una porción vendida. Solo estas reglas cambian el desglose; una opción sin
        configurar se muestra como pendiente.
      </p>
      <div className="recipe-rule-picker">
        <select
          aria-label="Opción comercial"
          value={option}
          onChange={(e) => setOption(e.target.value)}
        >
          <option value="">Selecciona un modificador…</option>
          {options
            .filter((o) => !rules.some((r) => r.modifier_option_id === o.id))
            .map((o) => (
              <option key={o.id} value={o.id}>
                {o.group_name} · {o.name}
              </option>
            ))}
        </select>
        <button
          type="button"
          className="button"
          disabled={!option}
          onClick={() => {
            const o = options.find((o) => o.id === Number(option))
            if (o) {
              onChange([
                ...rules,
                { modifier_option_id: o.id, option_name: o.name, mode: 'effects', effects: [] },
              ])
              setOption('')
            }
          }}
        >
          Configurar opción
        </button>
      </div>
      {rules.map((rule, i) => (
        <section className="recipe-rule-card" key={rule.modifier_option_id}>
          <strong>{rule.option_name}</strong>
          <select
            aria-label={`Efecto de ${rule.option_name}`}
            value={rule.mode}
            onChange={(e) =>
              update(i, {
                ...rule,
                mode: e.target.value as RecipeRule['mode'],
                effects: e.target.value === 'none' ? [] : rule.effects,
              })
            }
          >
            <option value="effects">Afecta ingredientes</option>
            <option value="none">Sin efecto de inventario</option>
          </select>
          {rule.mode === 'effects' && (
            <>
              <button type="button" onClick={() => setAdding(adding === i ? null : i)}>
                {adding === i ? 'Cerrar selector' : 'Añadir ingrediente a la regla'}
              </button>
              {adding === i &&
                renderIngredients((item) => {
                  update(i, {
                    ...rule,
                    effects: [
                      ...rule.effects,
                      {
                        inventory_item_id: item.id,
                        item_name: item.name,
                        direction: 'add',
                        quantity: '1',
                        unit: item.unit!,
                        base_unit: item.unit!,
                      },
                    ],
                  })
                  setAdding(null)
                })}
              {rule.effects.length === 0 && (
                <small>Agrega al menos un ingrediente para completar esta regla.</small>
              )}
              {rule.effects.map((effect, j) => (
                <div className="recipe-ingredient-row" key={j}>
                  <strong>{effect.item_name}</strong>
                  <select
                    aria-label={`Acción de regla ${i + 1} efecto ${j + 1}`}
                    value={effect.direction}
                    onChange={(e) =>
                      update(i, {
                        ...rule,
                        effects: rule.effects.map((x, n) =>
                          n === j
                            ? { ...x, direction: e.target.value as RecipeEffect['direction'] }
                            : x,
                        ),
                      })
                    }
                  >
                    <option value="add">Agregar</option>
                    <option value="remove">Retirar</option>
                  </select>
                  <input
                    required
                    aria-label={`Cantidad de regla ${i + 1} efecto ${j + 1}`}
                    inputMode="decimal"
                    value={effect.quantity}
                    onChange={(e) =>
                      update(i, {
                        ...rule,
                        effects: rule.effects.map((x, n) =>
                          n === j ? { ...x, quantity: e.target.value } : x,
                        ),
                      })
                    }
                  />
                  <select
                    aria-label={`Unidad de regla ${i + 1} efecto ${j + 1}`}
                    value={effect.unit}
                    onChange={(e) =>
                      update(i, {
                        ...rule,
                        effects: rule.effects.map((x, n) =>
                          n === j ? { ...x, unit: e.target.value } : x,
                        ),
                      })
                    }
                  >
                    {(effect.base_unit === 'kg'
                      ? ['kg', 'g']
                      : effect.base_unit === 'l'
                        ? ['l', 'ml']
                        : ['unit']
                    ).map((u) => (
                      <option key={u} value={u}>
                        {u}
                      </option>
                    ))}
                  </select>
                  <button
                    type="button"
                    onClick={() =>
                      update(i, { ...rule, effects: rule.effects.filter((_, n) => n !== j) })
                    }
                  >
                    Quitar efecto {j + 1}
                  </button>
                </div>
              ))}
            </>
          )}
          <button
            type="button"
            onClick={() => {
              onChange(rules.filter((_, n) => n !== i))
              setAdding(null)
            }}
          >
            Quitar regla de {rule.option_name}
          </button>
        </section>
      ))}
    </details>
  )
}
