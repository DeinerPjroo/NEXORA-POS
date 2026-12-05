import { useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { api } from '../../lib/api'
import { ErrorNotice, Field, Modal, PageTitle } from '../../components/ui'
import { useCan } from '../auth/SessionProvider'
import { useOperation } from '../operations/useOperation'
import { OperationNotice } from '../operations/OperationNotice'
import { Pagination } from '../catalog/catalog-ui'
import type { CatalogPage } from '../catalog/types'
import { formatMoney } from '../../lib/money'

type Policy = {
  id: number
  revision: number
  is_enabled: boolean
  step_amount: string
  points_per_step: number
  currency: string
  timezone: string
  effective_at: string
  reason: string
  actor_id: number
  redemption_enabled: boolean
  redemption_points: string | null
  redemption_amount: string | null
}
type Context = {
  branches: { id: number; name: string; is_active: boolean }[]
  currency: string
  timezone: string
}

export function LoyaltyPoliciesPage() {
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
    queryKey: ['loyalty-context'],
    enabled: !editing,
    queryFn: () => api<Context>('loyalty-policies/context'),
    refetchOnWindowFocus: false,
    refetchOnReconnect: false,
  })
  const selected = branch ?? context.data?.branches[0]?.id ?? null
  const q = useQuery({
    queryKey: ['loyalty-policies', selected, page],
    enabled: !!selected && !editing,
    queryFn: ({ signal }) =>
      api<CatalogPage<Policy> & { latest: Policy | null; active: Policy | null }>(
        `loyalty-policies?branch_id=${selected}&page=${page}`,
        { signal },
      ),
    refetchOnWindowFocus: false,
    refetchOnReconnect: false,
  })
  const date = (p: Policy) =>
    new Date(p.effective_at).toLocaleString('es-CO', { timeZone: p.timezone })
  return (
    <>
      <PageTitle
        eyebrow="Nexora Admin · Clientes"
        title="Reglas de puntos"
        description="Configura la acumulación futura por sucursal, con versiones e importes explícitos."
        action={
          can('loyalty.manage') && selected && context.data && q.data && !q.error ? (
            <button
              className="button-primary"
              disabled={
                q.isFetching ||
                context.isFetching ||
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
              Configurar puntos
            </button>
          ) : undefined
        }
      />
      <section className="panel">
        <p>
          Base: ingreso neto de productos después de descuentos, sin impuestos, propina ni envío.
          Cada bloque completo del importe configurado otorga los puntos indicados; el sobrante no
          se acumula entre ventas.
        </p>
        <p>
          Los puntos se acreditan al saldar ventas nuevas vinculadas a la libreta por identidad
          (mesas, recogidas y domicilios). Cualquier devolución revierte todos los puntos de esa
          venta. Sin regla vigente no se acumulan puntos. El canje exige permiso y saldo suficiente;
          no se aplican beneficios a compras anteriores ni descuentos automáticos.
        </p>
        <p>
          Las condiciones de canje pueden configurarse por separado. Aplicarlas en cobro aún no está
          disponible.
        </p>
      </section>
      <div className="catalog-toolbar">
        <Field label="Sucursal de fidelización">
          <select
            value={selected ?? ''}
            onChange={(e) => {
              setBranch(Number(e.target.value))
              setPage(1)
            }}
          >
            {context.data?.branches.map((b) => (
              <option key={b.id} value={b.id}>
                {b.name}
                {!b.is_active ? ' · Inactiva' : ''}
              </option>
            ))}
          </select>
        </Field>
        <button
          disabled={context.isFetching || q.isFetching || !selected}
          onClick={() => {
            void context.refetch()
            if (selected) void q.refetch()
          }}
        >
          Actualizar reglas
        </button>
      </div>
      <ErrorNotice error={context.error ?? q.error} />
      {q.data && !q.error && (
        <>
          <section className="panel">
            <h2>Regla vigente</h2>
            {q.data.active ? (
              <p>
                <strong>
                  {q.data.active.is_enabled
                    ? 'Acumulación habilitada'
                    : 'Acumulación deshabilitada'}{' '}
                  · Revisión {q.data.active.revision}
                </strong>{' '}
                · {q.data.active.points_per_step} puntos por cada{' '}
                {formatMoney(q.data.active.step_amount, q.data.active.currency)} netos.
              </p>
            ) : (
              <p>Sin regla vigente. Puntos deshabilitados.</p>
            )}
            {q.data.latest && q.data.latest.id !== q.data.active?.id && (
              <p>
                Última revisión: {q.data.latest.revision} · Vigencia desde {date(q.data.latest)} (
                {q.data.latest.timezone}).
              </p>
            )}
          </section>
          <div className="table-scroll">
            <table aria-label="Historial de reglas de puntos">
              <thead>
                <tr>
                  <th>Revisión</th>
                  <th>Acumulación</th>
                  <th>Bloque neto</th>
                  <th>Puntos por bloque</th>
                  <th>Condiciones de canje</th>
                  <th>Vigencia</th>
                  <th>Motivo y autor</th>
                </tr>
              </thead>
              <tbody>
                {q.data.data.map((p) => (
                  <tr key={p.id}>
                    <td>{p.revision}</td>
                    <td>{p.is_enabled ? 'Habilitada' : 'Deshabilitada'}</td>
                    <td>{formatMoney(p.step_amount, p.currency)}</td>
                    <td>{p.points_per_step}</td>
                    <td>
                      {p.redemption_enabled && p.redemption_points && p.redemption_amount
                        ? `${p.redemption_points} puntos por ${formatMoney(p.redemption_amount, p.currency)} de descuento`
                        : 'Desactivado'}
                    </td>
                    <td>
                      {date(p)} · {p.timezone}
                    </td>
                    <td>
                      {p.reason} · Empleado #{p.actor_id}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          {q.data.data.length === 0 && <p>Sin reglas de puntos registradas en esta sucursal.</p>}
          <Pagination meta={q.data.meta} onPage={setPage} pending={q.isFetching} />
        </>
      )}
      {editing && <LoyaltyEditor {...editing} onClose={() => setEditing(null)} />}
    </>
  )
}

function LoyaltyEditor({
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
  const cache = useQueryClient()
  const [enabled, setEnabled] = useState(policy?.is_enabled ?? false)
  const [step, setStep] = useState(
    policy ? policy.step_amount.replace(/0+$/, '').replace(/\.$/, '') : '',
  )
  const [points, setPoints] = useState(policy ? String(policy.points_per_step) : '')
  const [reason, setReason] = useState('')
  const [redemptionEnabled, setRedemptionEnabled] = useState(policy?.redemption_enabled ?? false)
  const [redemptionPoints, setRedemptionPoints] = useState(policy?.redemption_points ?? '')
  const [redemptionAmount, setRedemptionAmount] = useState(
    policy?.redemption_amount?.replace(/0+$/, '').replace(/\.$/, '') ?? '',
  )
  const op = useOperation('loyalty-policies', async () => {
    await cache.invalidateQueries({ queryKey: ['loyalty-policies'] })
    onClose()
  })
  return (
    <Modal title="Configurar regla de puntos" onClose={onClose} locked={op.locked}>
      <ErrorNotice error={op.error} />
      <OperationNotice uncertain={op.uncertain} />
      <form
        className="form-stack"
        onSubmit={(e) => {
          e.preventDefault()
          op.send({
            branch_id: branch,
            revision: policy?.revision ?? 0,
            currency,
            expected_timezone: timezone,
            is_enabled: enabled,
            step_amount: step,
            points_per_step: Number(points),
            basis: 'product_net_ex_tax',
            rounding: 'floor_steps',
            redemption_enabled: redemptionEnabled,
            redemption_points: redemptionPoints || null,
            redemption_amount: redemptionAmount || null,
            redemption_mode: 'fixed_discount',
            reason,
          })
        }}
      >
        <fieldset className="form-stack" disabled={op.locked}>
          <p>
            Los cambios rigen desde el siguiente minuto y conservan las reglas anteriores. El
            registro de puntos se realiza al saldar ventas vinculadas a la libreta. Cualquier
            devolución revierte todos sus puntos. Los puntos canjeados se reintegran solo al cerrar
            una devolución completa.
          </p>
          <label>
            <input
              type="checkbox"
              checked={enabled}
              onChange={(e) => setEnabled(e.target.checked)}
            />{' '}
            Habilitar regla de puntos
          </label>
          <Field label={`Importe neto por bloque (${currency})`}>
            <input
              required
              inputMode="decimal"
              pattern="[0-9]+(\.[0-9]{1,2})?"
              value={step}
              onChange={(e) => setStep(e.target.value)}
            />
            <small>
              Importe positivo con hasta dos decimales, sin impuestos, envío ni propina.
            </small>
          </Field>
          <Field label="Puntos por bloque completo">
            <input
              required
              type="number"
              min={1}
              max={1000000}
              step={1}
              value={points}
              onChange={(e) => setPoints(e.target.value)}
            />
          </Field>
          <h3>Condiciones de canje</h3>
          <small>
            Configura un descuento fijo por bloque completo de puntos. La acumulación es
            independiente. El canje exige permiso de cobro, descuento y canje; no se combina con
            otro descuento.
          </small>
          <label>
            <input
              type="checkbox"
              checked={redemptionEnabled}
              onChange={(e) => setRedemptionEnabled(e.target.checked)}
            />{' '}
            Habilitar condiciones de canje
          </label>
          {redemptionEnabled && (
            <>
              <Field label="Puntos por bloque de canje">
                <input
                  required
                  inputMode="numeric"
                  pattern="[1-9][0-9]{0,29}"
                  maxLength={30}
                  value={redemptionPoints}
                  onChange={(e) => setRedemptionPoints(e.target.value)}
                />
              </Field>
              <Field label={`Descuento por bloque de canje (${currency})`}>
                <input
                  required
                  inputMode="decimal"
                  pattern="[0-9]+(\.[0-9]{1,2})?"
                  value={redemptionAmount}
                  onChange={(e) => setRedemptionAmount(e.target.value)}
                />
                <small>
                  Importe positivo, hasta dos decimales. Se aplicará mediante el descuento existente
                  del cobro.
                </small>
              </Field>
            </>
          )}
          <Field label="Motivo de la regla de puntos">
            <textarea
              required
              minLength={3}
              maxLength={250}
              value={reason}
              onChange={(e) => setReason(e.target.value)}
            />
          </Field>
        </fieldset>
        <div className="form-actions">
          <button type="button" disabled={op.locked} onClick={onClose}>
            Cancelar
          </button>
          <button className="button-primary" disabled={op.isPending}>
            {op.uncertain ? 'Reintentar regla' : 'Guardar regla de puntos'}
          </button>
        </div>
      </form>
    </Modal>
  )
}
