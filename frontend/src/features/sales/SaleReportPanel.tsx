import { useCan } from '../auth/SessionProvider'
import { useState } from 'react'
import { Field } from '../../components/ui'
import { PaymentReportExport } from './PaymentReportExport'

export function SaleReportPanel({
  branchId,
  branches,
  domain = 'sales',
}: {
  domain?: 'sales' | 'products'
  branchId: number | null
  branches: { id: number; name: string }[]
}) {
  const can = useCan()
  const [draft, setDraft] = useState({
    from: '',
    to: '',
    channel: '',
    groupBy: '',
    branch: branchId ? String(branchId) : '',
  })
  const [filters, setFilters] = useState<typeof draft | null>(null)
  const params = new URLSearchParams()
  if (filters) {
    params.set('from', filters.from)
    params.set('to', filters.to)
    if (filters.groupBy) params.set('group_by', filters.groupBy)
    if (filters.channel) params.set('channel', filters.channel)
    if (filters.branch) params.set('branch_id', filters.branch)
  }
  return (
    <>
      <details className="panel">
        <summary>
          {domain === 'sales' ? 'Reporte de ventas' : 'Productos vendidos'} - Excel / PDF
        </summary>
        <p>
          {domain === 'sales'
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
            <Field label={domain === 'sales' ? 'Reporte desde' : 'Productos desde'}>
              <input
                required
                type="date"
                value={draft.from}
                onChange={(e) => setDraft({ ...draft, from: e.target.value })}
              />
            </Field>
            <Field label={domain === 'sales' ? 'Reporte hasta' : 'Productos hasta'}>
              <input
                required
                type="date"
                min={draft.from || undefined}
                value={draft.to}
                onChange={(e) => setDraft({ ...draft, to: e.target.value })}
              />
            </Field>
            <Field label={domain === 'sales' ? 'Sucursal del reporte' : 'Sucursal de productos'}>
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
            <Field label={domain === 'sales' ? 'Canal del reporte' : 'Canal de productos'}>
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
