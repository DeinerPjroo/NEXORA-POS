import { useCan } from '../auth/SessionProvider'
import { useState } from 'react'
import { Field } from '../../components/ui'
import { PaymentReportExport } from './PaymentReportExport'

export function SaleReportPanel({
  branchId,
  branches,
  domain = 'sales',
  initiallyOpen = false,
  initialDiscountsOnly = false,
}: {
  initiallyOpen?: boolean
  initialDiscountsOnly?: boolean
  domain?: 'sales' | 'products' | 'expenses' | 'cancellations'
  branchId: number | null
  branches: { id: number; name: string }[]
}) {
  const can = useCan()
  const [draft, setDraft] = useState({
    from: '',
    to: '',
    channel: '',
    groupBy: '',
    discountsOnly: initialDiscountsOnly,
    branch: branchId ? String(branchId) : '',
  })
  const [filters, setFilters] = useState<typeof draft | null>(null)
  const params = new URLSearchParams()
  if (filters) {
    params.set('from', filters.from)
    params.set('to', filters.to)
    if (filters.discountsOnly) params.set('discounts_only', '1')
    if (filters.groupBy) params.set('group_by', filters.groupBy)
    if (filters.channel) params.set('channel', filters.channel)
    if (filters.branch) params.set('branch_id', filters.branch)
  }
  const title = {
    sales: 'Reporte de ventas',
    products: 'Productos vendidos',
    expenses: 'Egresos de caja',
    cancellations: 'Pedidos cancelados',
  }[domain]
  const periodLabel = {
    sales: 'Reporte',
    products: 'Productos',
    expenses: 'Egresos',
    cancellations: 'Cancelaciones',
  }[domain]
  return (
    <>
      <details className="panel" open={initiallyOpen || undefined}>
        <summary>{title} - Excel / PDF</summary>
        <p>
          {domain === 'expenses'
            ? 'Salidas de efectivo registradas; no equivalen a gasto contable. No incluye pagos no efectivos.'
            : domain === 'cancellations'
              ? 'Cancelaciones completas por fecha del evento real; sin estimar perdidas ni devoluciones.'
              : domain === 'sales'
                ? 'Una fila por venta. Importes originales y saldos actuales separados.'
                : 'Productos y variantes historicos; combos por cabecera. Cantidades originales antes de devoluciones. No se inventan unidades devueltas.'}
        </p>
        <form
          onSubmit={(e) => {
            e.preventDefault()
            setFilters({ ...draft })
          }}
        >
          <div className="form-grid">
            {domain === 'sales' && can('team.view') && (
              <Field label="Agrupar ventas">
                <select
                  value={draft.groupBy}
                  onChange={(e) => setDraft({ ...draft, groupBy: e.target.value })}
                >
                  <option value="">Detalle por venta</option>
                  <option value="employee">Empleado que registró la venta</option>
                </select>
              </Field>
            )}
            {domain === 'sales' && (
              <Field label="Solo ventas con descuento">
                <input
                  type="checkbox"
                  checked={draft.discountsOnly}
                  onChange={(e) => setDraft({ ...draft, discountsOnly: e.target.checked })}
                />
              </Field>
            )}
            {domain === 'products' && (
              <Field label="Agrupar productos">
                <select
                  value={draft.groupBy}
                  onChange={(e) => setDraft({ ...draft, groupBy: e.target.value })}
                >
                  <option value="">Producto y variante</option>
                  <option value="category">Categoría histórica</option>
                </select>
              </Field>
            )}
            <Field label={`${periodLabel} desde`}>
              <input
                required
                type="date"
                value={draft.from}
                onChange={(e) => setDraft({ ...draft, from: e.target.value })}
              />
            </Field>
            <Field label={`${periodLabel} hasta`}>
              <input
                required
                type="date"
                min={draft.from || undefined}
                value={draft.to}
                onChange={(e) => setDraft({ ...draft, to: e.target.value })}
              />
            </Field>
            <Field label={domain === 'products' ? 'Sucursal de productos' : 'Sucursal del reporte'}>
              <select
                value={draft.branch}
                onChange={(e) => setDraft({ ...draft, branch: e.target.value })}
              >
                <option value="">Todas las autorizadas</option>
                {branches.map((b) => (
                  <option key={b.id} value={b.id}>
                    {b.name}
                  </option>
                ))}
              </select>
            </Field>
            {domain !== 'expenses' && (
              <Field
                label={
                  domain === 'products'
                    ? 'Canal de productos'
                    : domain === 'cancellations'
                      ? 'Canal de cancelaciones'
                      : 'Canal del reporte'
                }
              >
                <select
                  value={draft.channel}
                  onChange={(e) => setDraft({ ...draft, channel: e.target.value })}
                >
                  <option value="">Todos</option>
                  <option value="dine_in">Mesa</option>
                  <option value="takeaway">Recogida</option>
                  <option value="delivery">Domicilio</option>
                </select>
              </Field>
            )}
          </div>
          <button className="button-primary">Aplicar período al reporte</button>
        </form>
      </details>
      {filters && (
        <PaymentReportExport
          key={params.toString()}
          params={params.toString()}
          ready={true}
          domain={domain}
        />
      )}
    </>
  )
}
