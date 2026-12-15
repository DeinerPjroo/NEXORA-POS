export type OperationalBranch = { id: number; name: string; is_active: boolean }
export type OperationContext = { branches: OperationalBranch[]; currency: string }
export type CashSession = {
  completion_order_id?: number | null
  completion_custody_id?: number | null
  completion_payment_id?: number | null
  completion_payable_id?: number | null
  completion_mode?:
    | 'settle'
    | 'refund'
    | 'supplier_recover'
    | 'supplier_pay'
    | 'courier_return'
    | 'courier_settle'
    | null
  id: number
  branch_id: number
  cash_register_id: number
  register_name?: string
  status: 'open' | 'closed'
  currency: string
  opening_amount: string
  expected_amount: string
  counted_amount: string | null
  difference: string | null
  revision: number
  closing_note: string | null
  opened_at: string
  closed_at: string | null
}
export type CashRegister = {
  id: number
  branch_id: number
  name: string
  code: string
  is_active: boolean
  current_session: CashSession | null
}
export type CashMovement = {
  id: number
  type: 'income' | 'expense'
  amount: string
  reason: string
  created_at: string
}
export type OrderStatus = 'open' | 'preparing' | 'ready' | 'delivered' | 'cancelled'
export type OrderCombo = {
  id: number
  product_id: number
  product_name: string
  sku: string
  quantity: number
  unit_price: string
  line_subtotal: string
  notes: string | null
  snapshot: {
    version: number
    groups?: import('../catalog/combo-types').ComboGroupSnapshot[]
    components?: { component_id: number; position: number }[]
    allocation_mode: import('../catalog/combo-types').ComboMode
    base_unit_price: string
    price_context: import('../catalog/context-price-types').PriceContext
    availability_context: import('../catalog/availability-types').AvailabilityContext
  }
}
export type OrderItem = {
  preparation_destination?: 'table' | 'takeaway'
  preparation_corrections?: {
    id: number
    from_destination: string
    to_destination: string
    reason: string
    created_at: string
  }[]
  order_combo_id?: number | null
  combo_position?: number | null
  availability_snapshot?: import('../catalog/availability-types').AvailabilityContext | null
  price_snapshot?: import('../catalog/context-price-types').PriceContext | null
  base_unit_price?: string | null
  modifiers_snapshot?: import('../catalog/modifier-types').ModifierSnapshot[] | null
  tax_snapshot?: import('../sales/tax-types').TaxSnapshot | null
  id: number
  product_id: number
  variant_id: number | null
  product_name: string
  variant_name: string | null
  sku: string
  quantity: number
  unit_price: string
  line_subtotal: string
  notes: string | null
}
export type OrderEvent = {
  id: number
  from_status: OrderStatus | null
  to_status: OrderStatus
  reason: string | null
  created_at: string
}
export type Order = {
  item_changes?: {
    id: number
    order_item_id: number
    replacement_item_id: number | null
    reason: string
    product_name: string
    quantity: number
    replacement_quantity: number | null
    replacement_notes: string | null
    created_at: string
  }[]
  delivery_fee_total?: string
  delivery_revision?: number | null
  delivery_status?: string | null
  delivery_charge?: import('../sales/types').DeliveryCharge | null
  dining_session_id?: number | null
  dining_snapshot?: {
    version: number
    session_id: number
    session_revision: number
    tables: { id: number; name: string }[]
    waiter_id: number | null
  } | null
  combos?: OrderCombo[]
  id: number
  public_id: string
  branch_id: number
  branch_name?: string
  channel: 'dine_in' | 'takeaway' | 'delivery'
  reference: string | null
  customer_name: string | null
  notes: string | null
  currency: string
  subtotal: string
  status: OrderStatus
  revision: number
  items_count: number | null
  sale_id: number | null
  payment_indicators?: import('../sales/PaymentIndicators').PaymentIndicator
  sale_status: 'paid' | 'partially_paid' | 'partially_refunded' | 'refunded' | null
  items?: OrderItem[]
  events?: OrderEvent[]
  created_at: string
}
export const orderStates: Record<OrderStatus, string> = {
  open: 'Pendiente',
  preparing: 'En preparación',
  ready: 'Listo',
  delivered: 'Entregado',
  cancelled: 'Cancelado',
}
