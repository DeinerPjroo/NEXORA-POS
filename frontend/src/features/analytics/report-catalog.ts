export type AnalyticsReport = {
  id: string
  title: string
  category: string
  description: string
  permissions: string[]
  to?: string
  exportable?: boolean
  exportPermissions?: string[]
  domain?: 'sales' | 'products' | 'expenses' | 'cancellations'
  discountsOnly?: boolean
}
export const analyticsReports: AnalyticsReport[] = [
  {
    id: 'overview',
    title: 'Resumen del restaurante',
    category: 'Resumen general',
    description: 'Dashboard existente con sus indicadores y alcances reales.',
    permissions: ['dashboard.view'],
    to: '/inicio',
  },
  {
    id: 'sales',
    title: 'Ventas por periodo',
    category: 'Ventas',
    description: 'Importes originales, saldos actuales y exportaciones del filtro completo.',
    permissions: ['sales.view'],
    domain: 'sales',
    exportable: true,
  },
  {
    id: 'payments',
    title: 'Historial y reporte de pagos',
    category: 'Pagos',
    description: 'Pagos registrados y devoluciones acumuladas; no es confirmacion bancaria.',
    permissions: ['sales.view'],
    to: '/ventas/historial',
    exportable: true,
    exportPermissions: ['payments.reports.view', 'payments.reports.export'],
  },
  {
    id: 'payment-operations',
    title: 'Verificaciones y Nexora Capture',
    category: 'Pagos',
    description:
      'Estados actuales, tiempos registrados y cargas reales; solicitudes no equivalen a ingresos.',
    permissions: ['payments.reports.view', 'payments.verification.view'],
    to: '/ventas/verificaciones',
    exportable: true,
    exportPermissions: ['payments.reports.export'],
  },
  {
    id: 'expenses',
    title: 'Egresos de caja',
    category: 'Caja',
    description:
      'Salidas de efectivo reales. No equivalen a gasto contable ni costo de produccion.',
    permissions: ['cash.view'],
    domain: 'expenses',
    exportable: true,
  },
  {
    id: 'products',
    title: 'Productos vendidos',
    category: 'Productos',
    description: 'Productos y variantes historicos; combos por cabecera y cantidades originales.',
    permissions: ['sales.view', 'orders.view'],
    domain: 'products',
    exportable: true,
  },
  {
    id: 'stock',
    title: 'Existencias actuales',
    category: 'Inventario',
    description: 'Saldo global, asignado y sin asignar, separado por unidad.',
    permissions: ['inventory.view'],
    to: '/admin/inventario/reportes',
    exportable: true,
  },
  {
    id: 'movements',
    title: 'Movimientos y kardex',
    category: 'Inventario',
    description: 'Entradas, salidas, conteos y referencias reales por periodo.',
    permissions: ['inventory.view'],
    to: '/admin/inventario/movimientos',
    exportable: true,
  },
  {
    id: 'lots',
    title: 'Lotes y vencimientos',
    category: 'Inventario',
    description: 'Saldos verificados, fechas por zona original y trazabilidad.',
    permissions: ['inventory.view'],
    to: '/admin/inventario/lotes',
    exportable: true,
  },
  {
    id: 'consumption',
    title: 'Consumos por insumo',
    category: 'Recetas',
    description:
      'Consumos, mermas y recuperaciones por fecha real; sin segundo descuento de stock.',
    permissions: ['recipes.view', 'inventory.view'],
    to: '/admin/recetas/reporte-consumos',
    exportable: true,
  },
  {
    id: 'production',
    title: 'Costos de produccion',
    category: 'Costos de produccion',
    description:
      'Estimacion con recetas actuales y costos de insumos elegidos; no costo historico de venta.',
    permissions: ['recipes.view', 'catalog.costs'],
    to: '/admin/recetas/costos-produccion',
    exportable: true,
  },
  {
    id: 'cost-history',
    title: 'Historial de costos de insumos',
    category: 'Costos de produccion',
    description: 'Cambios registrados y vigencias originales, sin sumar costos unitarios.',
    permissions: ['recipes.view', 'catalog.costs'],
    to: '/admin/recetas/historial-costos',
    exportable: true,
  },
  {
    id: 'profitability',
    title: 'Rentabilidad estimada de ingredientes',
    category: 'Rentabilidad estimada',
    description: 'Margen de ingredientes y cobertura financiera separados. No es utilidad neta.',
    permissions: ['recipes.view', 'catalog.costs', 'sales.view', 'orders.view'],
    to: '/admin/recetas/rentabilidad',
    exportable: true,
  },
  {
    id: 'purchases',
    title: 'Ordenes y recepciones de compra',
    category: 'Compras',
    description: 'Consulta de documentos, recepciones e historial existente.',
    permissions: ['purchases.view', 'catalog.costs'],
    to: '/admin/compras',
  },
  {
    id: 'suppliers',
    title: 'Directorio de proveedores',
    category: 'Proveedores',
    description: 'Consulta del directorio empresarial; no representa deuda ni pagos.',
    permissions: ['suppliers.view'],
    to: '/admin/proveedores',
  },
  {
    id: 'payables',
    title: 'Cuentas por pagar',
    category: 'Cuentas por pagar',
    description: 'Deuda, pagos, notas y recuperaciones separados por moneda.',
    permissions: ['payables.view', 'purchases.view', 'catalog.costs'],
    to: '/admin/cuentas-por-pagar',
    exportable: true,
  },
  {
    id: 'attendance',
    title: 'Asistencia registrada',
    category: 'Empleados',
    description: 'Entradas y salidas reales. No equivale a horas pagadas ni nomina.',
    permissions: ['attendance.view', 'team.view'],
    to: '/admin/asistencia',
  },
  {
    id: 'commissions',
    title: 'Comisiones estimadas y reglas',
    category: 'Comisiones',
    description: 'Consulta existente de reglas y estimaciones; no constituye nomina pagada.',
    permissions: ['commissions.view', 'team.view'],
    to: '/admin/comisiones',
  },
  {
    id: 'customers',
    title: 'Clientes y membresias',
    category: 'Clientes',
    description: 'Consulta autorizada del directorio y sus registros existentes.',
    permissions: ['customers.view', 'memberships.view'],
    to: '/admin/clientes',
  },
  {
    id: 'loyalty',
    title: 'Reglas de fidelizacion',
    category: 'Fidelizacion',
    description: 'Consulta de politicas vigentes; no inventa ingresos ni puntos futuros.',
    permissions: ['loyalty.view', 'customers.view'],
    to: '/admin/fidelizacion',
  },
  {
    id: 'delivery',
    title: 'Central de domicilios',
    category: 'Domicilios',
    description: 'Consulta operativa con periodo y estados reales, limitada al alcance autorizado.',
    permissions: ['orders.view'],
    to: '/terminal/domicilios',
  },
  {
    id: 'discounts',
    title: 'Ventas con descuentos',
    category: 'Descuentos',
    description: 'Reutiliza el reporte de ventas con filtro de descuentos activado.',
    permissions: ['sales.view'],
    domain: 'sales',
    discountsOnly: true,
    exportable: true,
  },
  {
    id: 'cancellations',
    title: 'Pedidos cancelados',
    category: 'Cancelaciones',
    description:
      'Cancelaciones completas por fecha del evento; no son devoluciones ni perdida contable.',
    permissions: ['orders.view'],
    domain: 'cancellations',
    exportable: true,
  },
  {
    id: 'waste',
    title: 'Mermas y recuperaciones',
    category: 'Mermas',
    description: 'Consolidado fisico existente; merma clasifica consumo sin restarlo otra vez.',
    permissions: ['recipes.view', 'inventory.view'],
    to: '/admin/recetas/reporte-consumos',
    exportable: true,
  },
]
export const availableAnalyticsReports = (can: (permission: string) => boolean) =>
  analyticsReports
    .filter((report) => report.permissions.every(can))
    .map((report) => ({
      ...report,
      exportable: !!report.exportable && (report.exportPermissions ?? []).every(can),
    }))
export const canAccessAnalytics = (can: (permission: string) => boolean) =>
  availableAnalyticsReports(can).length > 0
