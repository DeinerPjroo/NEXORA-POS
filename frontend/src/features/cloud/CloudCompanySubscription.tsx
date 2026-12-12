import {
  GraceModal,
  GraceSummary,
  GraceHistory,
  type Grace,
  type GraceSnapshot,
} from './CloudSubscriptionGrace'
import {
  SubscriptionStateModal,
  SubscriptionTransitionHistory,
  type ContinuationSnapshot,
} from './CloudSubscriptionLifecycle'
import { useEffect, useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { ErrorNotice, Field, Loading, Modal } from '../../components/ui'
import { Pagination } from '../catalog/catalog-ui'
import type { CatalogPage } from '../catalog/types'
import type { Plan } from './CloudPlans'
import { ApiError } from '../../lib/api'
import { cloudApi } from './cloud-api'

type Event = {
  id: number
  revision: number
  plan_id: number
  plan_version_id: number
  cycle: string
  status: string
  currency: string
  amount: string
  timezone: string
  starts_at: string
  ends_at: string
  company_name: string
  conditions: Plan['conditions']
  reason: string
  observations: string | null
}
type Context = {
  server_now: string
  timezone: string
  can_create: boolean
  can_renew: boolean
  subscription: {
    id: number
    revision: number
    continuation: 'enabled' | 'cancelled'
    grace: Grace | null
    public_id: string
    current: Event
    latest: Event
    upcoming: Event | null
  } | null
}
const statuses: Record<string, string> = {
  active: 'Activa',
  trialing: 'En prueba',
  expired: 'Vencida',
  scheduled: 'Programada',
}
function Assign({
  companyId,
  context,
  userId,
  onClose,
  onSaved,
  renewal = false,
  changePlan = false,
}: {
  companyId: number
  context: Context
  userId: number
  onClose: () => void
  onSaved: () => void
  renewal?: boolean
  changePlan?: boolean
}) {
  const [fixed] = useState(context)
  const tail = fixed.subscription?.latest
  const [selected, setSelected] = useState<Plan | null>(
    renewal && tail
      ? {
          id: tail.plan_id,
          version_id: tail.plan_version_id,
          revision: 0,
          conditions: tail.conditions,
        }
      : null,
  )
  const [cycle, setCycle] = useState(
    renewal && tail?.conditions.monthly_price === null ? 'annual' : 'monthly',
  )
  const [search, setSearch] = useState('')
  const [filter, setFilter] = useState('')
  const [page, setPage] = useState(1)
  const [payload, setPayload] = useState<Record<string, unknown> | null>(null)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState<unknown>(null)
  const conflict = error instanceof ApiError && error.status === 409
  const plans = useQuery({
    queryKey: ['cloud', 'subscription-plans', userId, filter, page],
    enabled: !payload && !renewal && !selected,
    staleTime: 0,
    refetchOnWindowFocus: false,
    queryFn: ({ signal }) =>
      cloudApi<CatalogPage<Plan>>(
        `plans?${new URLSearchParams({ state: 'active', search: filter, page: String(page) })}`,
        { signal },
      ),
  })
  useEffect(() => {
    if (!payload) return
    const warn = (e: BeforeUnloadEvent) => {
      e.preventDefault()
      e.returnValue = ''
    }
    window.addEventListener('beforeunload', warn)
    return () => window.removeEventListener('beforeunload', warn)
  }, [payload])
  const amount = selected
    ? cycle === 'trial'
      ? '0.00'
      : cycle === 'monthly'
        ? selected.conditions.monthly_price
        : selected.conditions.annual_price
    : null
  async function save(data: Record<string, unknown>) {
    setPayload(data)
    setBusy(true)
    setError(null)
    try {
      await cloudApi(
        `companies/${companyId}/subscription${renewal ? '/renew' : changePlan ? '/change-plan' : ''}`,
        {
          method: 'POST',
          body: data,
        },
      )
      setPayload(null)
      onSaved()
    } catch (e) {
      setError(e)
      if (e instanceof ApiError && [401, 403, 419, 422].includes(e.status)) setPayload(null)
    } finally {
      setBusy(false)
    }
  }
  return (
    <Modal
      title={renewal ? 'Renovar suscripcion' : changePlan ? 'Cambiar plan' : 'Asignar suscripcion'}
      className="modal cloud-plan-modal"
      onClose={onClose}
      locked={busy || (!!payload && !conflict)}
    >
      <p>
        {changePlan
          ? 'Selecciona las condiciones del nuevo plan para un periodo posterior, sin alterar los ya registrados.'
          : renewal
            ? 'Conserva las condiciones contratadas. Comienza al terminar el ultimo periodo registrado, o al confirmar si ya vencio.'
            : 'Inicio al confirmar en el servidor. Fin por mes o ano calendario, o por los dias de prueba del plan.'}{' '}
        Zona: {fixed.timezone}. Registrar no cobra ni modifica los accesos actuales.
      </p>
      {changePlan && tail && (
        <p>
          Ultimo periodo registrado: {tail.conditions.name}, {tail.amount} {tail.currency}. El nuevo
          plan se agrega despues de ese periodo, o desde ahora si vencio. No cancela periodos
          registrados ni aplica prorrateos.
        </p>
      )}
      <ErrorNotice error={error ?? (renewal ? null : plans.error)} />
      {!selected && (
        <>
          <form
            className="cloud-company-filters"
            onSubmit={(e) => {
              e.preventDefault()
              setPage(1)
              setFilter(search)
            }}
          >
            <Field label="Buscar plan activo">
              <input value={search} maxLength={100} onChange={(e) => setSearch(e.target.value)} />
            </Field>
            <button className="cloud-action">Buscar planes activos</button>
          </form>
          {plans.isPending ? (
            <Loading />
          ) : (
            plans.data &&
            !plans.isError && (
              <>
                <div className="table-scroll">
                  <table aria-label="Planes para suscripcion">
                    <thead>
                      <tr>
                        <th>Plan</th>
                        <th>Version</th>
                        <th>Elegir</th>
                      </tr>
                    </thead>
                    <tbody>
                      {plans.data.data.map((plan) => (
                        <tr key={plan.id}>
                          <td>{plan.conditions.name}</td>
                          <td>{plan.revision}</td>
                          <td>
                            <button
                              className="cloud-action"
                              disabled={plans.isFetching}
                              onClick={() => {
                                setSelected(plan)
                                setCycle(
                                  plan.conditions.monthly_price !== null ? 'monthly' : 'annual',
                                )
                              }}
                            >
                              Elegir {plan.conditions.name}
                            </button>
                          </td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
                {!plans.data.meta.total && <p>No hay planes activos con este filtro.</p>}
                <Pagination meta={plans.data.meta} onPage={setPage} pending={plans.isFetching} />
              </>
            )
          )}
        </>
      )}
      {selected && (
        <form
          onSubmit={(e) => {
            e.preventDefault()
            if (busy || conflict) return
            void save(
              payload ?? {
                operation_id: crypto.randomUUID(),
                ...(renewal || changePlan
                  ? {
                      revision: fixed.subscription!.revision,
                      plan_version_id: tail!.plan_version_id,
                      ...(changePlan
                        ? {
                            target_plan_id: selected.id,
                            target_plan_version_id: selected.version_id,
                            target_plan_revision: selected.revision,
                          }
                        : {}),
                    }
                  : {
                      plan_id: selected.id,
                      plan_version_id: selected.version_id,
                      plan_revision: selected.revision,
                    }),
                cycle,
                expected_price: amount,
                expected_currency: selected.conditions.currency,
                expected_timezone: fixed.timezone,
                reason: new FormData(e.currentTarget).get('reason'),
                observations: new FormData(e.currentTarget).get('observations') || null,
                confirmed: true,
              },
            )
          }}
        >
          <fieldset className="cloud-company-create-fields" disabled={busy || !!payload}>
            <h3>
              {selected.conditions.name} /{' '}
              {renewal
                ? `version contratada #${selected.version_id}`
                : `version ${selected.revision}`}
            </h3>
            <p>{selected.conditions.description}</p>
            <Field label="Periodo de suscripcion">
              <select value={cycle} onChange={(e) => setCycle(e.target.value)}>
                {selected.conditions.monthly_price !== null && (
                  <option value="monthly">Mensual</option>
                )}
                {selected.conditions.annual_price !== null && <option value="annual">Anual</option>}
                {!renewal && !changePlan && selected.conditions.trial_days > 0 && (
                  <option value="trial">Prueba ({selected.conditions.trial_days} dias)</option>
                )}
              </select>
            </Field>
            <p>
              Importe del periodo:{' '}
              <strong>
                {amount} {selected.conditions.currency}
              </strong>
              . No es un pago registrado.
            </p>
            <p>
              Sucursales:{' '}
              {selected.conditions.branch_unlimited
                ? 'Sin limite'
                : selected.conditions.branch_limit}
              ; empleados:{' '}
              {selected.conditions.employee_unlimited
                ? 'Sin limite'
                : selected.conditions.employee_limit}
              ; terminales:{' '}
              {selected.conditions.terminal_unlimited
                ? 'Sin limite'
                : selected.conditions.terminal_limit}
              .
            </p>
            <p>
              Modulos:{' '}
              {selected.conditions.modules
                .map((key) => selected.conditions.module_labels?.[key] ?? key)
                .join(', ')}
            </p>
            {!renewal && (
              <button type="button" className="cloud-action" onClick={() => setSelected(null)}>
                Elegir otro plan
              </button>
            )}
            <Field label="Observaciones administrativas">
              <textarea name="observations" maxLength={1000} />
            </Field>
            <Field
              label={
                renewal
                  ? 'Motivo de renovacion'
                  : changePlan
                    ? 'Motivo de cambio de plan'
                    : 'Motivo de asignacion'
              }
            >
              <input name="reason" maxLength={500} required />
            </Field>
            <label>
              <input type="checkbox" required /> Confirmo el plan, periodo e importe indicados.
            </label>
          </fieldset>
          {conflict ? (
            <button className="cloud-action" type="button" onClick={onSaved}>
              Cerrar y actualizar suscripcion
            </button>
          ) : (
            <button className="cloud-action" disabled={busy || amount === null}>
              {busy
                ? 'Registrando...'
                : payload
                  ? renewal
                    ? 'Reintentar renovacion'
                    : changePlan
                      ? 'Reintentar cambio de plan'
                      : 'Reintentar asignacion'
                  : renewal
                    ? 'Confirmar renovacion'
                    : changePlan
                      ? 'Confirmar cambio de plan'
                      : 'Confirmar suscripcion'}
            </button>
          )}
          {!!payload && !busy && !conflict && (
            <p>Resultado sin confirmar. Reintenta la misma operacion.</p>
          )}
        </form>
      )}
    </Modal>
  )
}
function SubscriptionHistory({ companyId, userId }: { companyId: number; userId: number }) {
  const [open, setOpen] = useState(false)
  const [page, setPage] = useState(1)
  const query = useQuery({
    queryKey: ['cloud', 'subscription-history', userId, companyId, page],
    enabled: open,
    queryFn: ({ signal }) =>
      cloudApi<
        CatalogPage<
          Event & { kind: string; actor_id: number; created_at: string; plan_version_id: number }
        >
      >(`companies/${companyId}/subscription/history?page=${page}`, { signal }),
  })
  const date = (value: string, zone: string) =>
    new Date(value).toLocaleString('es-CO', { timeZone: zone })
  return (
    <section>
      <button className="cloud-action" aria-expanded={open} onClick={() => setOpen(!open)}>
        Historial de suscripcion
      </button>
      {open && (
        <>
          <p>
            Condiciones registradas en cada evento. Los importes contratados no acreditan pagos.
          </p>
          <button
            className="cloud-action"
            disabled={query.isFetching}
            onClick={() => void query.refetch()}
          >
            Actualizar historial de suscripcion
          </button>
          <ErrorNotice error={query.error} />
          {query.isPending ? (
            <Loading />
          ) : (
            query.data &&
            !query.isError && (
              <>
                <div className="table-scroll">
                  <table aria-label="Historial de suscripcion">
                    <thead>
                      <tr>
                        <th>Registro</th>
                        <th>Condiciones</th>
                        <th>Periodo</th>
                        <th>Responsable y motivo</th>
                      </tr>
                    </thead>
                    <tbody>
                      {query.data.data.map((item) => (
                        <tr key={item.id}>
                          <td>
                            Revision {item.revision}
                            <br />
                            {item.kind === 'assigned'
                              ? 'Asignacion inicial'
                              : item.kind === 'renewed'
                                ? 'Renovacion'
                                : item.kind === 'plan_changed'
                                  ? 'Cambio de plan'
                                  : item.kind}
                            <br />
                            {date(item.created_at, item.timezone)}
                          </td>
                          <td>
                            {item.conditions.name}
                            <br />
                            {item.amount} {item.currency}
                            <br />
                            Version de plan #{item.plan_version_id}
                          </td>
                          <td>
                            {date(item.starts_at, item.timezone)}
                            <br />
                            hasta {date(item.ends_at, item.timezone)} (exclusivo)
                            <br />
                            {item.timezone}
                          </td>
                          <td>
                            Operador #{item.actor_id}
                            <br />
                            {item.reason}
                            <br />
                            {item.observations}
                          </td>
                        </tr>
                      ))}
                      {query.data.data.length === 0 && (
                        <tr>
                          <td colSpan={4}>Sin eventos registrados.</td>
                        </tr>
                      )}
                    </tbody>
                  </table>
                </div>
                <Pagination meta={query.data.meta} onPage={setPage} pending={query.isFetching} />
              </>
            )
          )}
        </>
      )}
    </section>
  )
}

export function CloudCompanySubscription({
  companyId,
  userId,
  canManage,
}: {
  companyId: number
  userId: number
  canManage: boolean
}) {
  const queryClient = useQueryClient()
  const [open, setOpen] = useState(false)
  const [assigning, setAssigning] = useState(false)
  const [graceDialog, setGraceDialog] = useState<GraceSnapshot | null>(null)
  const [lifecycle, setLifecycle] = useState<ContinuationSnapshot | null>(null)
  const [renewing, setRenewing] = useState(false)
  const [changingPlan, setChangingPlan] = useState(false)
  const query = useQuery({
    queryKey: ['cloud', 'company-subscription', userId, companyId],
    enabled: open && !assigning && !lifecycle && !graceDialog,
    queryFn: ({ signal }) =>
      cloudApi<{ data: Context }>(`companies/${companyId}/subscription`, { signal }),
  })
  const context = query.data?.data
  const event = context?.subscription?.current
  const date = (value: string) =>
    new Date(value).toLocaleString('es-CO', { timeZone: event?.timezone ?? context?.timezone })
  return (
    <section className="panel">
      <button className="cloud-action" aria-expanded={open} onClick={() => setOpen(!open)}>
        Suscripcion de empresa
      </button>
      {open && (
        <>
          <ErrorNotice error={query.error} />
          <button
            className="cloud-action"
            disabled={query.isFetching || assigning || !!lifecycle || !!graceDialog}
            onClick={() => void query.refetch()}
          >
            Actualizar suscripcion
          </button>
          {query.isPending ? (
            <Loading />
          ) : (
            context &&
            !query.isError && (
              <>
                {!event ? (
                  <p>Sin suscripcion registrada. Los accesos existentes se conservan.</p>
                ) : (
                  <article aria-label="Condiciones de suscripcion">
                    <h3>
                      {event.conditions.name} / {statuses[event.status] ?? event.status}
                    </h3>
                    <p>
                      Periodo:{' '}
                      {event.cycle === 'monthly'
                        ? 'Mensual'
                        : event.cycle === 'annual'
                          ? 'Anual'
                          : 'Prueba'}
                    </p>
                    <p>
                      Importe contratado del periodo: {event.amount} {event.currency}
                    </p>
                    <p>Inicio: {date(event.starts_at)}</p>
                    <p>Fin exclusivo: {date(event.ends_at)}</p>
                    <p>Zona del periodo: {event.timezone}</p>
                    <p>Revision: {event.revision}</p>
                    <p>{event.observations}</p>
                    <p>
                      Registro administrativo; no acredita pago ni activa restricciones automaticas.
                    </p>
                  </article>
                )}
                {context.subscription?.upcoming && (
                  <article aria-label="Proximo periodo de suscripcion">
                    <h3>Proximo periodo</h3>
                    <p>{context.subscription.upcoming.conditions.name}</p>
                    <p>
                      {context.subscription.upcoming.amount}{' '}
                      {context.subscription.upcoming.currency}
                    </p>
                    <p>
                      Desde{' '}
                      {new Date(context.subscription.upcoming.starts_at).toLocaleString('es-CO', {
                        timeZone: context.subscription.upcoming.timezone,
                      })}{' '}
                      hasta{' '}
                      {new Date(context.subscription.upcoming.ends_at).toLocaleString('es-CO', {
                        timeZone: context.subscription.upcoming.timezone,
                      })}
                    </p>
                  </article>
                )}
                {context.subscription?.upcoming &&
                  context.subscription.latest.id !== context.subscription.upcoming.id &&
                  context.subscription.latest.status === 'scheduled' && (
                    <article aria-label="Ultimo periodo programado">
                      <h3>Programado despues del proximo periodo</h3>
                      <p>{context.subscription.latest.conditions.name}</p>
                      <p>
                        {context.subscription.latest.amount} {context.subscription.latest.currency}
                      </p>
                      <p>
                        Desde{' '}
                        {new Date(context.subscription.latest.starts_at).toLocaleString('es-CO', {
                          timeZone: context.subscription.latest.timezone,
                        })}{' '}
                        hasta{' '}
                        {new Date(context.subscription.latest.ends_at).toLocaleString('es-CO', {
                          timeZone: context.subscription.latest.timezone,
                        })}
                      </p>
                    </article>
                  )}
                {context.subscription && (
                  <section aria-label="Continuidad de suscripcion">
                    <p>
                      {context.subscription.continuation === 'cancelled'
                        ? 'Continuidad cancelada: los periodos registrados se conservan.'
                        : 'Continuidad habilitada: permite registrar nuevos periodos.'}
                    </p>
                    {canManage && (
                      <button
                        className="cloud-action"
                        disabled={query.isFetching || assigning || !!lifecycle || !!graceDialog}
                        onClick={() =>
                          setLifecycle({
                            revision: context.subscription!.revision,
                            continuation: context.subscription!.continuation,
                            timezone: context.timezone,
                          })
                        }
                      >
                        {context.subscription.continuation === 'cancelled'
                          ? 'Reactivar suscripcion'
                          : 'Cancelar suscripcion'}
                      </button>
                    )}
                    {!assigning && !lifecycle && (
                      <SubscriptionTransitionHistory companyId={companyId} userId={userId} />
                    )}
                  </section>
                )}
                {lifecycle && (
                  <SubscriptionStateModal
                    companyId={companyId}
                    snapshot={lifecycle}
                    onClose={() => setLifecycle(null)}
                    onSaved={() => {
                      void queryClient.invalidateQueries({
                        queryKey: ['cloud', 'company-license', userId, companyId],
                      })
                      void queryClient.invalidateQueries({
                        queryKey: ['cloud', 'subscription-transitions', userId, companyId],
                        refetchType: 'none',
                      })
                      setLifecycle(null)
                      void query.refetch()
                    }}
                  />
                )}
                {context.subscription?.grace && <GraceSummary grace={context.subscription.grace} />}
                {context.subscription && canManage && (
                  <button
                    className="cloud-action"
                    disabled={
                      !context.can_renew ||
                      context.subscription.latest.status !== 'expired' ||
                      ['active', 'scheduled'].includes(context.subscription.grace?.status ?? '')
                    }
                    onClick={() =>
                      setGraceDialog({
                        revision: context.subscription!.revision,
                        sourceEventId: context.subscription!.latest.id,
                        timezone: context.timezone,
                      })
                    }
                  >
                    Conceder gracia
                  </button>
                )}
                {context.subscription && !assigning && !lifecycle && !graceDialog && (
                  <GraceHistory companyId={companyId} userId={userId} />
                )}
                {graceDialog && (
                  <GraceModal
                    companyId={companyId}
                    snapshot={graceDialog}
                    onClose={() => setGraceDialog(null)}
                    onSaved={() => {
                      void queryClient.invalidateQueries({
                        queryKey: ['cloud', 'company-license', userId, companyId],
                      })
                      void queryClient.invalidateQueries({
                        queryKey: ['cloud', 'subscription-graces', userId, companyId],
                        refetchType: 'none',
                      })
                      setGraceDialog(null)
                      void query.refetch()
                    }}
                  />
                )}
                {event && canManage && (
                  <button
                    className="cloud-action"
                    disabled={!context.can_renew}
                    onClick={() => {
                      setRenewing(true)
                      setChangingPlan(false)
                      setAssigning(true)
                    }}
                  >
                    Renovar suscripcion
                  </button>
                )}
                {event && canManage && (
                  <button
                    className="cloud-action"
                    disabled={!context.can_renew}
                    onClick={() => {
                      setChangingPlan(true)
                      setRenewing(false)
                      setAssigning(true)
                    }}
                  >
                    Cambiar plan
                  </button>
                )}
                {event && !assigning && (
                  <SubscriptionHistory companyId={companyId} userId={userId} />
                )}
                {canManage && !event && (
                  <button
                    className="cloud-action"
                    disabled={!context.can_create}
                    onClick={() => {
                      setRenewing(false)
                      setChangingPlan(false)
                      setAssigning(true)
                    }}
                  >
                    Asignar suscripcion
                  </button>
                )}
                {!event && !context.can_create && (
                  <p>Reactiva la empresa antes de asignar una suscripcion.</p>
                )}
                {assigning && (
                  <Assign
                    companyId={companyId}
                    renewal={renewing}
                    changePlan={changingPlan}
                    context={context}
                    userId={userId}
                    onClose={() => {
                      setAssigning(false)
                      setRenewing(false)
                      setChangingPlan(false)
                    }}
                    onSaved={() => {
                      void queryClient.invalidateQueries({
                        queryKey: ['cloud', 'company-license', userId, companyId],
                      })
                      void queryClient.invalidateQueries({
                        queryKey: ['cloud', 'subscription-history', userId, companyId],
                        refetchType: 'none',
                      })
                      void queryClient.invalidateQueries({
                        queryKey: ['cloud', 'subscription-graces', userId, companyId],
                        refetchType: 'none',
                      })
                      setAssigning(false)
                      void query.refetch()
                    }}
                  />
                )}
              </>
            )
          )}
        </>
      )}
    </section>
  )
}
