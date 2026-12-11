import { useEffect, useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { ErrorNotice, Field, Loading, Modal } from '../../components/ui'
import { Pagination } from '../catalog/catalog-ui'
import type { CatalogPage } from '../catalog/types'
import type { Plan } from './CloudPlans'
import { ApiError } from '../../lib/api'
import { cloudApi } from './cloud-api'

type Event = {
  id: number
  revision: number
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
  subscription: { id: number; public_id: string; current: Event } | null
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
}: {
  companyId: number
  context: Context
  userId: number
  onClose: () => void
  onSaved: () => void
}) {
  const [fixed] = useState(context)
  const [selected, setSelected] = useState<Plan | null>(null)
  const [cycle, setCycle] = useState('monthly')
  const [search, setSearch] = useState('')
  const [filter, setFilter] = useState('')
  const [page, setPage] = useState(1)
  const [payload, setPayload] = useState<Record<string, unknown> | null>(null)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState<unknown>(null)
  const conflict = error instanceof ApiError && error.status === 409
  const plans = useQuery({
    queryKey: ['cloud', 'subscription-plans', userId, filter, page],
    enabled: !payload,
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
      await cloudApi(`companies/${companyId}/subscription`, { method: 'POST', body: data })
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
      title="Asignar suscripcion"
      className="modal cloud-plan-modal"
      onClose={onClose}
      locked={busy || (!!payload && !conflict)}
    >
      <p>
        Inicio al confirmar en el servidor. Fin por mes o ano calendario, o por los dias de prueba
        del plan, en {fixed.timezone}. Registrar no cobra ni modifica los accesos actuales.
      </p>
      <ErrorNotice error={error ?? plans.error} />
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
                plan_id: selected.id,
                plan_version_id: selected.version_id,
                plan_revision: selected.revision,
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
              {selected.conditions.name} / version {selected.revision}
            </h3>
            <p>{selected.conditions.description}</p>
            <Field label="Periodo de suscripcion">
              <select value={cycle} onChange={(e) => setCycle(e.target.value)}>
                {selected.conditions.monthly_price !== null && (
                  <option value="monthly">Mensual</option>
                )}
                {selected.conditions.annual_price !== null && <option value="annual">Anual</option>}
                {selected.conditions.trial_days > 0 && (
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
            <button type="button" className="cloud-action" onClick={() => setSelected(null)}>
              Elegir otro plan
            </button>
            <Field label="Observaciones administrativas">
              <textarea name="observations" maxLength={1000} />
            </Field>
            <Field label="Motivo de asignacion">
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
                  ? 'Reintentar asignacion'
                  : 'Confirmar suscripcion'}
            </button>
          )}
          {!!payload && !busy && !conflict && (
            <p>Resultado sin confirmar. Reintenta la misma asignacion.</p>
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
                            {item.kind === 'assigned' ? 'Asignacion inicial' : item.kind}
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
  const [open, setOpen] = useState(false)
  const [assigning, setAssigning] = useState(false)
  const query = useQuery({
    queryKey: ['cloud', 'company-subscription', userId, companyId],
    enabled: open && !assigning,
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
            disabled={query.isFetching || assigning}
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
                {event && !assigning && (
                  <SubscriptionHistory companyId={companyId} userId={userId} />
                )}
                {canManage && !event && (
                  <button
                    className="cloud-action"
                    disabled={!context.can_create}
                    onClick={() => setAssigning(true)}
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
                    context={context}
                    userId={userId}
                    onClose={() => setAssigning(false)}
                    onSaved={() => {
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
