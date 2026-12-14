export type Delivery = {
  payment_indicators?: import('../sales/PaymentIndicators').PaymentIndicator
  payment_expectation?: {
    id: number
    name: string
    kind: 'cash' | 'non_cash'
    revision: number
  } | null
  id: number
  order_id: number
  branch_id: number
  revision: number
  recipient_name: string
  phone: string
  address: string
  neighborhood?: string | null
  location_reference?: string | null
  instructions: string | null
  courier_id: number | null
  courier_name: string | null
  status:
    'pending' | 'assigned' | 'out_for_delivery' | 'delivered' | 'cancelled' | 'failed' | 'returned'
  preparation_status: 'open' | 'preparing' | 'ready' | 'delivered' | 'cancelled'
  created_at: string
  timing?: {
    total_minutes: number
    route_minutes: number | null
    deadline_at?: string | null
    late?: boolean
    late_minutes?: number
  }
  events: {
    id: number
    status: string
    reason: string | null
    created_at: string
    actor?: { id: number; name: string } | null
    courier?: { id: number; name: string } | null
  }[]
}
export const deliveryLabels = {
  pending: 'Sin asignar',
  assigned: 'Repartidor asignado',
  out_for_delivery: 'En reparto',
  delivered: 'Entregado al cliente',
  cancelled: 'Cancelado',
  failed: 'Entrega fallida',
  returned: 'Devuelto al restaurante',
}
export const deliveryKitchenLabels = {
  open: 'Cocina pendiente',
  preparing: 'En preparación',
  ready: 'Listo en cocina',
  delivered: 'Salida de cocina',
  cancelled: 'Cocina cancelada',
}
