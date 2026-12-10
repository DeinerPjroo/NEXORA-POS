import type { CSSProperties } from 'react'
export const tableBounds = {
  card_width: [130, 300],
  card_height: [130, 360],
  gap: [6, 24],
  radius: [4, 16],
  font_size: [14, 20],
  columns: [0, 10],
} as const
export const tableFields = ['capacity', 'waiter', 'elapsed', 'kitchen', 'due', 'history'] as const
export type TableField = (typeof tableFields)[number]
const colors = ['available', 'occupied', 'paid', 'billing', 'reserved', 'blocked'] as const
export type TablesLayout = {
  schema_version: 1
  tokens: Record<keyof typeof tableBounds, number> & Record<(typeof colors)[number], string>
  options: Record<TableField | 'symbol', boolean>
  field_order: TableField[]
}
export const defaultTablesLayout: TablesLayout = {
  schema_version: 1,
  tokens: {
    card_width: 200,
    card_height: 220,
    gap: 9,
    radius: 10,
    font_size: 16,
    columns: 0,
    available: '#20a68a',
    occupied: '#dc9940',
    paid: '#7258df',
    billing: '#d46b41',
    reserved: '#397dd9',
    blocked: '#657184',
  },
  options: {
    capacity: true,
    symbol: false,
    waiter: false,
    elapsed: true,
    kitchen: false,
    due: false,
    history: false,
  },
  field_order: [...tableFields],
}
export const compactTablesLayout: TablesLayout = {
  ...defaultTablesLayout,
  tokens: { ...defaultTablesLayout.tokens, card_width: 130, card_height: 180, gap: 6, radius: 6 },
  options: { ...defaultTablesLayout.options, capacity: false, elapsed: false },
}
function object(value: unknown): value is Record<string, unknown> {
  return !!value && typeof value === 'object' && !Array.isArray(value)
}
function allowed(value: Record<string, unknown>, keys: readonly string[]) {
  return Object.keys(value).every((k) => keys.includes(k))
}
export function parseTablesLayout(value: unknown): TablesLayout | null {
  if (
    !object(value) ||
    !allowed(value, ['schema_version', 'tokens', 'options', 'field_order']) ||
    value.schema_version !== 1 ||
    !object(value.tokens) ||
    !object(value.options)
  )
    return null
  const t = value.tokens,
    o = value.options
  if (
    !allowed(t, [...Object.keys(tableBounds), ...colors]) ||
    !allowed(o, [...tableFields, 'symbol'])
  )
    return null
  const legacy = [
    'card_width',
    'card_height',
    'gap',
    'radius',
    'font_size',
    'available',
    'occupied',
    'paid',
  ]
  if (!legacy.every((k) => k in t) || !('capacity' in o) || !('symbol' in o)) return null
  const tokens = { ...defaultTablesLayout.tokens, ...t }
  if (
    !Object.entries(tableBounds).every(
      ([key, [min, max]]) =>
        typeof tokens[key as keyof typeof tokens] === 'number' &&
        Number.isInteger(tokens[key as keyof typeof tokens]) &&
        Number(tokens[key as keyof typeof tokens]) >= min &&
        Number(tokens[key as keyof typeof tokens]) <= max,
    )
  )
    return null
  if (!colors.every((k) => typeof tokens[k] === 'string' && /^#[0-9a-fA-F]{6}$/.test(tokens[k])))
    return null
  if (!Object.values(o).every((v) => typeof v === 'boolean')) return null
  const fields = value.field_order ?? [...tableFields]
  if (
    !Array.isArray(fields) ||
    fields.length !== 6 ||
    new Set(fields).size !== 6 ||
    !fields.every((k) => tableFields.includes(k))
  )
    return null
  return {
    schema_version: 1,
    tokens: tokens as TablesLayout['tokens'],
    options: {
      capacity: true,
      symbol: false,
      waiter: false,
      elapsed: false,
      kitchen: false,
      due: false,
      history: false,
      ...o,
    } as TablesLayout['options'],
    field_order: fields,
  }
}
export function tablesStyle(config: TablesLayout): CSSProperties {
  return {
    '--studio-table-width': `${config.tokens.card_width}px`,
    '--studio-table-height': `${config.tokens.card_height}px`,
    '--studio-table-gap': `${config.tokens.gap}px`,
    '--studio-table-radius': `${config.tokens.radius}px`,
    '--studio-table-font': `${config.tokens.font_size}px`,
    '--studio-table-columns': config.tokens.columns,
    '--table-free': config.tokens.available,
    '--table-busy': config.tokens.occupied,
    '--studio-table-paid': config.tokens.paid,
    '--table-billing': config.tokens.billing,
    '--table-reserved': config.tokens.reserved,
    '--table-blocked': config.tokens.blocked,
  } as CSSProperties
}
