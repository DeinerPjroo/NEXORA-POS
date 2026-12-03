import { useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { api } from '../../lib/api'
import { ErrorNotice, Field, Modal, PageTitle } from '../../components/ui'
import { useCan } from '../auth/SessionProvider'
import { useOperation } from '../operations/useOperation'
import { OperationNotice } from '../operations/OperationNotice'
import { Pagination } from '../catalog/catalog-ui'
import type { CatalogPage } from '../catalog/types'
import { CommissionEstimates } from './CommissionEstimates'

type Policy = {
  id: number
  revision: number
  is_enabled: boolean
  percentage: string
  attribution: 'order_creator' | 'initial_waiter'
  currency: string
  timezone: string
  effective_at: string
  created_at: string
  actor_id: number
  reason: string
}
type Context = {
  branches: { id: number; name: string; is_active: boolean }[]
  currency: string
  timezone: string
}
const attribution = {
  order_creator: 'Creador original del pedido',
  initial_waiter: 'Mesero inicial registrado en mesa',
}

export function CommissionPoliciesPage() {
  const can = useCan()
  const [branch, setBranch] = useState<number | null>(null)
  const [page, setPage] = useState(1)
  const [editing, setEditing] = useState<{
    branch: number
    currency: string
    timezone: string
    policy: Policy | null
  } | null>(null)
  const context = useQuery({
    queryKey: ['commission-context'],
    queryFn: () => api<Context>('commission-policies/context'),
    enabled: !editing,
    refetchOnWindowFocus: false,
    refetchOnReconnect: false,
  })
  const selected = branch ?? context.data?.branches[0]?.id ?? null
  const q = useQuery({
    queryKey: ['commission-policies', selected, page],
    enabled: !!selected && !editing,
    queryFn: ({ signal }) =>
      api<CatalogPage<Policy> & { latest: Policy | null; active: Policy | null }>(
        `commission-policies?branch_id=${selected}&page=${page}`,
        { signal },
      ),
    refetchOnWindowFocus: false,
    refetchOnReconnect: false,
  })
  return (
    <>
      <PageTitle
        eyebrow="NEXORA ADMIN · EMPLEADOS"
        title="Reglas de comisiones"
        description="Porcentaje y atribución explícitos por sucursal, con historial de versiones. Guardar reglas no crea liquidaciones ni pagos."
        action={
          can('commissions.manage') &&
          selected &&
          context.data &&
          q.data &&
          !q.error && (
            <button
              type="button"
              className="button primary"
              disabled={
                context.isFetching ||
                q.isFetching ||
                !context.data.branches.find((b) => b.id === selected)?.is_active
              }
              onClick={() =>
                setEditing({
                  branch: selected,
                  currency: context.data!.currency,
                  timezone: context.data!.timezone,
                  policy: q.data!.latest,
                })
              }
            >
              Configurar regla
            </button>
          )
        }
      />
      <div className="catalog-toolbar">
        <Field label="Sucursal de comisiones">
          <select
            value={selected ?? ''}
            onChange={(e) => {
              setBranch(Number(e.target.value))
              setPage(1)
            }}
          >
            {context.data?.branches.map((b) => (
              <option value={b.id} key={b.id}>
                {b.name}
                {b.is_active ? '' : ' · Inactiva'}
              </option>
            ))}
          </select>
        </Field>
        <button
          type="button"
          disabled={context.isFetching || q.isFetching}
          onClick={() => {
            void context.refetch()
            void q.refetch()
          }}
        >
          Actualizar reglas
        </button>
      </div>
      <ErrorNotice error={context.error ?? q.error} />
      <section className="panel">
        <h2>Alcance de estas reglas</h2>
        <p>
          Base: ingreso neto de productos después de descuentos, antes de impuestos, sin propina ni
          envío. Sin porcentajes predeterminados.
        </p>
        <p>
          Los cambios rigen desde el siguiente minuto para ventas nuevas; no cambian reglas
          anteriores. Las estimaciones no constituyen una liquidación ni un pago de nómina.
        </p>
      </section>
      {q.data && !q.error && (
        <>
          <section className="panel">
            <h2>Regla vigente</h2>
            {q.data.active ? (
              <>
                <strong>
                  {q.data.active.is_enabled
                    ? `Habilitada · ${q.data.active.percentage}%`
                    : 'Deshabilitada'}{' '}
                  · Revisión {q.data.active.revision}
                </strong>
                <p>
                  {attribution[q.data.active.attribution]} · {q.data.active.currency}
                </p>
              </>
            ) : (
              <p>Sin regla vigente. Comisiones deshabilitadas.</p>
            )}
            {q.data.latest && q.data.latest.id !== q.data.active?.id && (
              <p>
                Última revisión: {q.data.latest.revision}. Vigencia desde{' '}
                {new Date(q.data.latest.effective_at).toLocaleString('es-CO', {
                  timeZone: q.data.latest.timezone,
                })}{' '}
                ({q.data.latest.timezone}).
              </p>
            )}
          </section>
          <div className="table-scroll">
            <table aria-label="Historial de reglas de comisiones">
              <thead>
                <tr>
                  <th>Revisión</th>
                  <th>Estado</th>
                  <th>Porcentaje</th>
                  <th>Atribución</th>
                  <th>Desde</th>
                  <th>Registro</th>
                </tr>
              </thead>
              <tbody>
                {q.data.data.map((p) => (
                  <tr key={p.id}>
                    <td>{p.revision}</td>
                    <td>{p.is_enabled ? 'Habilitada' : 'Deshabilitada'}</td>
                    <td>{p.percentage}%</td>
                    <td>{attribution[p.attribution]}</td>
                    <td>
                      {new Date(p.effective_at).toLocaleString('es-CO', { timeZone: p.timezone })}
                      <br />
                      <small>
                        {p.timezone} · {p.currency}
                      </small>
                    </td>
                    <td>
                      {p.reason} · Empleado #{p.actor_id}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          {q.data.data.length === 0 && <p>Sin reglas registradas en esta sucursal.</p>}
          <Pagination meta={q.data.meta} onPage={setPage} pending={q.isFetching} />
        </>
      )}
      {selected && context.data && can('sales.view') && can('orders.view') && (
        <CommissionEstimates
          key={selected}
          branch={selected}
          currency={context.data.currency}
          timezone={context.data.timezone}
          enabled={!editing}
        />
      )}
      {editing && <PolicyEditor {...editing} onClose={() => setEditing(null)} />}
    </>
  )
}

function PolicyEditor({
  branch,
  currency,
  timezone,
  policy,
  onClose,
}: {
  branch: number
  currency: string
  timezone: string
  policy: Policy | null
  onClose: () => void
}) {
  const client = useQueryClient()
  const [enabled, setEnabled] = useState(policy?.is_enabled ?? false)
  const [percentage, setPercentage] = useState(
    policy?.percentage.replace(/0+$/, '').replace(/\.$/, '') || '0',
  )
  const [mode, setMode] = useState<Policy['attribution']>(policy?.attribution ?? 'order_creator')
  const [reason, setReason] = useState('')
  const operation = useOperation('commission-policies', async () => {
    await client.invalidateQueries({ queryKey: ['commission-policies'] })
    onClose()
  })
  return (
    <Modal title="Configurar regla de comisión" onClose={onClose} locked={operation.locked}>
      <ErrorNotice error={operation.error} />
      <OperationNotice uncertain={operation.uncertain} />
      <form
        className="form-stack"
        onSubmit={(e) => {
          e.preventDefault()
          operation.send({
            branch_id: branch,
            revision: policy?.revision ?? 0,
            currency,
            expected_timezone: timezone,
            basis: 'product_net_ex_tax',
            is_enabled: enabled,
            percentage,
            attribution: mode,
            reason,
          })
        }}
      >
        <fieldset className="form-stack" disabled={operation.locked}>
          <p>
            Se conservarán las versiones anteriores. Esta regla se aplicará hacia adelante, desde el
            siguiente minuto.
          </p>
          <label>
            <input
              type="checkbox"
              checked={enabled}
              onChange={(e) => setEnabled(e.target.checked)}
            />
            Habilitar regla de comisión
          </label>
          <Field label="Porcentaje de comisión">
            <input
              required
              inputMode="decimal"
              pattern="[0-9]+(\.[0-9]{1,2})?"
              value={percentage}
              onChange={(e) => setPercentage(e.target.value)}
            />
            <small>
              Entre 0 y 100, hasta dos decimales. Para habilitar debe ser mayor que cero.
            </small>
          </Field>
          <Field label="Atribución de la comisión">
            <select value={mode} onChange={(e) => setMode(e.target.value as Policy['attribution'])}>
              <option value="order_creator">{attribution.order_creator}</option>
              <option value="initial_waiter">{attribution.initial_waiter}</option>
            </select>
          </Field>
          <small>
            El mesero inicial requiere el registro histórico de una mesa; no se sustituye por el
            cajero o el mesero actual si falta.
          </small>
          <Field label="Motivo del cambio de comisión">
            <textarea
              required
              minLength={3}
              maxLength={250}
              value={reason}
              onChange={(e) => setReason(e.target.value)}
            />
          </Field>
          <p>
            Base neta de productos · {currency} · {timezone}. Sin liquidación ni pago automático.
          </p>
          <button className="button primary" type="submit">
            Guardar regla de comisión
          </button>
        </fieldset>
        {operation.uncertain && (
          <button type="button" disabled={operation.isPending} onClick={() => operation.send({})}>
            Reintentar exactamente
          </button>
        )}
      </form>
    </Modal>
  )
}
