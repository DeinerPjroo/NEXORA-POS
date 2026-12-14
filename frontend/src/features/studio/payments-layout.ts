import type { CSSProperties } from 'react'
import { foreground } from '../../lib/theme'
import './payments-layout.css'

export const paymentBounds = {
  method_columns: [1, 4],
  method_height: [48, 88],
  font_size: [14, 18],
  gap: [6, 14],
  radius: [4, 16],
  change_size: [32, 60],
  keypad_font_size: [20, 28],
} as const
const colors = ['received_color', 'change_color', 'confirm_color'] as const
export type PaymentsLayout = {
  schema_version: 1
  tokens: Record<keyof typeof paymentBounds, number> & Record<(typeof colors)[number], string>
}
export const defaultPaymentsLayout: PaymentsLayout = {
  schema_version: 1,
  tokens: {
    method_columns: 3,
    method_height: 64,
    font_size: 14,
    gap: 8,
    radius: 10,
    change_size: 40,
    keypad_font_size: 22,
    received_color: '#1769bd',
    change_color: '#128568',
    confirm_color: '#128568',
  },
}
export function parsePaymentsLayout(value: unknown): PaymentsLayout | null {
  if (!value || typeof value !== 'object' || Array.isArray(value)) return null
  const config = value as Record<string, unknown>
  if (
    Object.keys(config).length !== 2 ||
    config.schema_version !== 1 ||
    !config.tokens ||
    typeof config.tokens !== 'object' ||
    Array.isArray(config.tokens)
  )
    return null
  const tokens = config.tokens as Record<string, unknown>
  const keys = [...Object.keys(paymentBounds), ...colors]
  if (
    Object.keys(tokens).length !== keys.length ||
    !Object.keys(tokens).every((key) => keys.includes(key))
  )
    return null
  if (
    !Object.entries(paymentBounds).every(
      ([key, [min, max]]) =>
        typeof tokens[key] === 'number' &&
        Number.isInteger(tokens[key]) &&
        (tokens[key] as number) >= min &&
        (tokens[key] as number) <= max,
    )
  )
    return null
  if (
    !colors.every(
      (key) => typeof tokens[key] === 'string' && /^#[0-9a-fA-F]{6}$/.test(tokens[key] as string),
    )
  )
    return null
  return value as PaymentsLayout
}
export function paymentPresentationStyle(config: PaymentsLayout): CSSProperties {
  const t = config.tokens
  return {
    '--pay-method-columns': t.method_columns,
    '--pay-method-height': `${t.method_height}px`,
    '--pay-font-size': `${t.font_size}px`,
    '--pay-gap': `${t.gap}px`,
    '--pay-radius': `${t.radius}px`,
    '--pay-change-size': `${t.change_size}px`,
    '--pay-keypad-font': `${t.keypad_font_size}px`,
    '--pay-received': t.received_color,
    '--pay-change': t.change_color,
    '--pay-change-ink': foreground(t.change_color),
    '--pay-confirm': t.confirm_color,
    '--pay-confirm-ink': foreground(t.confirm_color),
  } as CSSProperties
}
