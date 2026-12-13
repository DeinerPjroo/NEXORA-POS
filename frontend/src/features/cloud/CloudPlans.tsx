import { CloudPlanState } from './CloudPlanState'
import { useEffect, useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { ErrorNotice, Field, Loading, Modal } from '../../components/ui'
import { Pagination } from '../catalog/catalog-ui'
import type { CatalogPage } from '../catalog/types'
import { ApiError } from '../../lib/api'
import { cloudApi } from './cloud-api'

const legacyPayments = ['manual_electronic', 'partial_mixed', 'receivers', 'card_terminals']

type Conditions = {
  payment_capabilities?: string[]
  payment_capability_labels?: Record<string, string>
  payment_capture_device_limit?: number | null
  payment_capture_device_unlimited?: boolean
  payment_storage_mb_limit?: number | null
  payment_storage_mb_unlimited?: boolean
  payment_receiver_limit?: number | null
  payment_terminal_limit?: number | null
  payment_receiver_unlimited?: boolean
  payment_terminal_unlimited?: boolean
  name: string
  description: string | null
  currency: string
  monthly_price: string | null
  annual_price: string | null
  trial_days: number
  branch_limit: number | null
  employee_limit: number | null
  terminal_limit: number | null
  modules: string[]
  features: string[]
  support_level: string | null
  display_order: number
  state: string
  visible: boolean
  branch_unlimited?: boolean
  employee_unlimited?: boolean
  terminal_unlimited?: boolean
  module_labels?: Record<string, string>
}
export type Plan = { id: number; revision: number; version_id: number; conditions: Conditions }
type Version = {
  id: number
  revision: number
  conditions: Conditions
  reason: string
  created_at: string
}
const price = (amount: string | null, currency: string) =>
  amount === null ? 'Sin definir' : `${amount} ${currency}`
const states: Record<string, string> = {
  draft: 'Borrador',
  active: 'Activo',
  inactive: 'Inactivo',
  archived: 'Archivado',
}
function PlanEditor({
  plan,
  modules,
  onClose,
  onSaved,
}: {
  plan: Plan | null
  modules: Record<string, string>
  onClose: () => void
  onSaved: () => void
}) {
  const [context] = useState(plan)
  const [payload, setPayload] = useState<Record<string, unknown> | null>(null)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState<unknown>(null)
  const conflict = error instanceof ApiError && error.status === 409
  useEffect(() => {
    if (!payload) return
    const warn = (e: BeforeUnloadEvent) => {
      e.preventDefault()
      e.returnValue = ''
    }
    window.addEventListener('beforeunload', warn)
    return () => window.removeEventListener('beforeunload', warn)
  }, [payload])
  async function save(data: Record<string, unknown>) {
    setPayload(data)
    setBusy(true)
    setError(null)
    try {
      await cloudApi(`plans${context ? `/${context.id}` : ''}`, {
        method: context ? 'PUT' : 'POST',
        body: data,
      })
      setPayload(null)
      onSaved()
    } catch (e) {
      setError(e)
      if (e instanceof ApiError && [401, 403, 419, 422].includes(e.status)) setPayload(null)
    } finally {
      setBusy(false)
    }
  }
  const paymentCatalog = useQuery({
    queryKey: ['cloud', 'payment-catalog'],
    queryFn: () =>
      cloudApi<{
        payment_capabilities: Record<string, string>
        payment_limits: Record<string, string>
      }>('plans/modules'),
  })
  const value = context?.conditions
  const [selectedModules, setSelectedModules] = useState(() => [
    ...new Set([...(value?.modules ?? []), ...(value?.modules.includes('pos') ? ['cash'] : [])]),
  ])
  const [selectedPayments, setSelectedPayments] = useState<string[] | null>(
    value?.payment_capabilities ?? legacyPayments,
  )
  const isDraft = !context || context.conditions.state === 'draft'
  const [unlimited, setUnlimited] = useState<Record<string, boolean>>({
    branch_limit: value?.branch_unlimited ?? false,
    employee_limit: value?.employee_unlimited ?? false,
    terminal_limit: value?.terminal_unlimited ?? false,
    payment_capture_device_limit: value?.payment_capture_device_unlimited ?? false,
    payment_storage_mb_limit: value?.payment_storage_mb_unlimited ?? false,
    payment_receiver_limit: value?.payment_receiver_unlimited ?? false,
    payment_terminal_limit: value?.payment_terminal_unlimited ?? false,
  })
  return (
    <Modal
      title={
        context
          ? context.conditions.state === 'draft'
            ? 'Editar borrador de plan'
            : 'Editar condiciones de plan'
          : 'Nuevo borrador de plan'
      }
      className="modal cloud-plan-modal"
      locked={busy || (!!payload && !conflict)}
      onClose={onClose}
    >
      <p>
        Guardar conserva una nueva version y mantiene el estado comercial actual. No modifica
        suscripciones anteriores ni accesos.
      </p>
      <p>
        Estado actual: {states[context?.conditions.state ?? 'draft']} /{' '}
        {context?.conditions.visible ? 'Visible' : 'Privado'}
      </p>
      <ErrorNotice error={error} />
      <form
        onSubmit={(e) => {
          e.preventDefault()
          if (busy || conflict || paymentCatalog.isPending || paymentCatalog.isError) return
          const f = new FormData(e.currentTarget)
          const optional = (key: string) => String(f.get(key) ?? '').trim() || null
          const limit = (key: string) => (optional(key) === null ? null : Number(f.get(key)))
          void save(
            payload ?? {
              name: f.get('name'),
              description: optional('description'),
              currency: f.get('currency'),
              monthly_price: optional('monthly_price'),
              annual_price: optional('annual_price'),
              trial_days: Number(f.get('trial_days')),
              branch_limit: unlimited.branch_limit ? null : limit('branch_limit'),
              branch_unlimited: unlimited.branch_limit,
              employee_limit: unlimited.employee_limit ? null : limit('employee_limit'),
              employee_unlimited: unlimited.employee_limit,
              terminal_limit: unlimited.terminal_limit ? null : limit('terminal_limit'),
              terminal_unlimited: unlimited.terminal_limit,
              modules: f.getAll('modules'),
              payment_capabilities: selectedModules.includes('cash')
                ? f.getAll('payment_capabilities')
                : [],
              payment_capture_device_limit: unlimited.payment_capture_device_limit
                ? null
                : limit('payment_capture_device_limit'),
              payment_capture_device_unlimited: unlimited.payment_capture_device_limit,
              payment_storage_mb_limit: unlimited.payment_storage_mb_limit
                ? null
                : limit('payment_storage_mb_limit'),
              payment_storage_mb_unlimited: unlimited.payment_storage_mb_limit,
              payment_receiver_limit: unlimited.payment_receiver_limit
                ? null
                : limit('payment_receiver_limit'),
              payment_receiver_unlimited: unlimited.payment_receiver_limit,
              payment_terminal_limit: unlimited.payment_terminal_limit
                ? null
                : limit('payment_terminal_limit'),
              payment_terminal_unlimited: unlimited.payment_terminal_limit,
              features: String(f.get('features') ?? '')
                .split(/\r?\n/)
                .map((v) => v.trim())
                .filter(Boolean),
              support_level: optional('support_level'),
              display_order: Number(f.get('display_order')),
              reason: f.get('reason'),
              confirmed: true,
              revision: context?.revision ?? 0,
              operation_id: crypto.randomUUID(),
            },
          )
        }}
      >
        <fieldset className="cloud-plan-fields" disabled={busy || !!payload}>
          <Field label="Nombre del plan">
            <input name="name" required maxLength={120} defaultValue={value?.name ?? ''} />
          </Field>
          <Field label="Descripcion">
            <textarea name="description" maxLength={1000} defaultValue={value?.description ?? ''} />
          </Field>
          <Field label="Moneda del plan">
            <select name="currency" defaultValue={value?.currency ?? 'COP'}>
              <option>COP</option>
              <option>USD</option>
              <option>EUR</option>
            </select>
          </Field>
          <Field label="Precio mensual">
            <input
              name="monthly_price"
              inputMode="decimal"
              pattern="(?:0|[1-9][0-9]{0,14})(?:\.[0-9]{1,2})?"
              defaultValue={value?.monthly_price ?? ''}
              placeholder="Sin definir"
            />
          </Field>
          <Field label="Precio anual">
            <input
              name="annual_price"
              inputMode="decimal"
              pattern="(?:0|[1-9][0-9]{0,14})(?:\.[0-9]{1,2})?"
              defaultValue={value?.annual_price ?? ''}
              placeholder="Sin definir"
            />
          </Field>
          <Field label="Dias de prueba">
            <input
              name="trial_days"
              type="number"
              min={0}
              max={366}
              required
              defaultValue={value?.trial_days ?? 0}
            />
          </Field>
          {(['branch_limit', 'employee_limit', 'terminal_limit'] as const).map((key, i) => (
            <div key={key}>
              <Field
                label={['Limite de sucursales', 'Limite de empleados', 'Limite de terminales'][i]}
              >
                <input
                  name={key}
                  type="number"
                  min={1}
                  max={1000000}
                  placeholder="Sin definir"
                  disabled={unlimited[key]}
                  defaultValue={value?.[key] ?? ''}
                />
              </Field>
              <label>
                <input
                  type="checkbox"
                  checked={unlimited[key]}
                  onChange={(e) => setUnlimited({ ...unlimited, [key]: e.target.checked })}
                />{' '}
                {
                  [
                    'Sin limite de sucursales',
                    'Sin limite de empleados',
                    'Sin limite de terminales',
                  ][i]
                }
              </label>
            </div>
          ))}
          <Field label="Nivel de soporte">
            <input name="support_level" maxLength={100} defaultValue={value?.support_level ?? ''} />
          </Field>
          <Field label="Orden de presentacion">
            <input
              name="display_order"
              type="number"
              min={0}
              max={10000}
              required
              defaultValue={value?.display_order ?? 0}
            />
          </Field>
          <Field label="Caracteristicas adicionales (una por linea)">
            <textarea name="features" defaultValue={value?.features.join('\n') ?? ''} />
          </Field>
          <fieldset className="cloud-plan-modules">
            <legend>Modulos incluidos en el borrador</legend>
            <p>Terminal POS incluye Caja. Las versiones contratadas anteriores se conservan.</p>
            {Object.entries(modules).map(([key, label]) => (
              <label key={key}>
                <input
                  type="checkbox"
                  name="modules"
                  value={key}
                  checked={selectedModules.includes(key)}
                  onChange={(event) => {
                    const next = event.target.checked
                      ? [...selectedModules, key]
                      : selectedModules.filter((code) => code !== key)
                    if (next.includes('pos') && !next.includes('cash')) next.push('cash')
                    setSelectedModules([...new Set(next)])
                  }}
                />
                {label}
              </label>
            ))}
          </fieldset>
          <fieldset
            className="form-stack"
            disabled={busy || !!payload || !selectedModules.includes('cash')}
          >
            <legend>Nexora Payments (requiere Caja)</legend>
            <ErrorNotice error={paymentCatalog.error} />
            {Object.entries(paymentCatalog.data?.payment_capabilities ?? {}).map(
              ([code, label]) => (
                <label key={code}>
                  <input
                    type="checkbox"
                    name="payment_capabilities"
                    value={code}
                    checked={
                      selectedModules.includes('cash') &&
                      (selectedPayments ?? legacyPayments).includes(code)
                    }
                    onChange={(e) => {
                      const current = selectedPayments ?? legacyPayments
                      const next = e.target.checked
                        ? [
                            ...current,
                            code,
                            ...(['capture_qr', 'capture_devices'].includes(code)
                              ? ['evidence']
                              : []),
                          ]
                        : current.filter(
                            (v) =>
                              v !== code &&
                              !(
                                code === 'evidence' && ['capture_qr', 'capture_devices'].includes(v)
                              ),
                          )
                      setSelectedPayments([...new Set(next)])
                    }}
                  />
                  {label}
                </label>
              ),
            )}
            {(
              [
                'payment_capture_device_limit',
                'payment_storage_mb_limit',
                'payment_receiver_limit',
                'payment_terminal_limit',
              ] as const
            ).map((key) => (
              <div key={key}>
                <Field
                  label={
                    key === 'payment_capture_device_limit'
                      ? 'Cupo telefonos Capture vigentes'
                      : key === 'payment_storage_mb_limit'
                        ? 'Almacenamiento privado (MiB)'
                        : key === 'payment_receiver_limit'
                          ? 'Cupo cuentas receptoras activas'
                          : 'Cupo datafonos activos'
                  }
                >
                  <input
                    type="number"
                    name={key}
                    min={1}
                    max={1000000}
                    disabled={unlimited[key]}
                    defaultValue={value?.[key] ?? ''}
                    placeholder="Sin definir"
                  />
                </Field>
                <label>
                  <input
                    type="checkbox"
                    checked={unlimited[key]}
                    onChange={(e) => setUnlimited({ ...unlimited, [key]: e.target.checked })}
                  />
                  Sin limite (explicito)
                </label>
              </div>
            ))}
          </fieldset>
          <Field label="Motivo del cambio">
            <input name="reason" required maxLength={500} />
          </Field>
          <label>
            <input type="checkbox" required />{' '}
            {isDraft
              ? 'Confirmo estas condiciones de borrador.'
              : 'Confirmo estas condiciones comerciales.'}
          </label>
        </fieldset>
        {conflict ? (
          <button type="button" className="cloud-action" onClick={onSaved}>
            Cerrar y actualizar planes
          </button>
        ) : (
          <button className="cloud-action" disabled={busy}>
            {busy
              ? 'Guardando...'
              : payload
                ? isDraft
                  ? 'Reintentar borrador'
                  : 'Reintentar condiciones'
                : isDraft
                  ? 'Guardar borrador'
                  : 'Guardar condiciones'}
          </button>
        )}
        {!!payload && !busy && !conflict && (
          <p>Resultado sin confirmar. Reintenta sin cambiar los datos.</p>
        )}
      </form>
    </Modal>
  )
}
function PlanHistory({
  plan,
  userId,
  modules,
  onClose,
}: {
  plan: Plan
  userId: number
  modules: Record<string, string>
  onClose: () => void
}) {
  const [page, setPage] = useState(1)
  const query = useQuery({
    queryKey: ['cloud', 'plan-versions', userId, plan.id, page],
    queryFn: ({ signal }) =>
      cloudApi<CatalogPage<Version>>(`plans/${plan.id}/versions?page=${page}`, { signal }),
  })
  return (
    <Modal title={`Versiones de ${plan.conditions.name}`} onClose={onClose}>
      <ErrorNotice error={query.error} />
      {query.isPending ? (
        <Loading />
      ) : (
        query.data &&
        !query.isError && (
          <>
            {query.data.data.map((v) => (
              <article className="panel" key={v.id}>
                <h3>
                  Version {v.revision}: {v.conditions.name}
                </h3>
                <p>
                  {new Date(v.created_at).toLocaleString('es-CO')} / {v.reason}
                </p>
                <p>
                  Mensual: {price(v.conditions.monthly_price, v.conditions.currency)} / Anual:{' '}
                  {price(v.conditions.annual_price, v.conditions.currency)}
                </p>
                <p>
                  Sucursales:{' '}
                  {v.conditions.branch_unlimited
                    ? 'Sin limite'
                    : (v.conditions.branch_limit ?? 'Sin definir')}{' '}
                  / Empleados:{' '}
                  {v.conditions.employee_unlimited
                    ? 'Sin limite'
                    : (v.conditions.employee_limit ?? 'Sin definir')}{' '}
                  / Terminales:{' '}
                  {v.conditions.terminal_unlimited
                    ? 'Sin limite'
                    : (v.conditions.terminal_limit ?? 'Sin definir')}
                </p>
                <p>
                  Prueba: {v.conditions.trial_days} dias / Soporte:{' '}
                  {v.conditions.support_level ?? 'Sin definir'}
                </p>
                <p>{v.conditions.description}</p>
                <p>
                  Payments:{' '}
                  {v.conditions.payment_capabilities
                    ? v.conditions.payment_capabilities
                        .map((code) => v.conditions.payment_capability_labels?.[code] ?? code)
                        .join(', ') || 'Sin capacidades adicionales'
                    : 'Compatibilidad anterior, sin clausula especifica registrada'}
                  .
                </p>
                <p>
                  Cuentas activas:{' '}
                  {v.conditions.payment_receiver_unlimited
                    ? 'Sin limite (explicito)'
                    : (v.conditions.payment_receiver_limit ?? 'Sin definir')}{' '}
                  / Datafonos activos:{' '}
                  {v.conditions.payment_terminal_unlimited
                    ? 'Sin limite (explicito)'
                    : (v.conditions.payment_terminal_limit ?? 'Sin definir')}
                  .
                </p>
                <p>
                  Modulos:{' '}
                  {v.conditions.modules
                    .map((key) => v.conditions.module_labels?.[key] ?? modules[key] ?? key)
                    .join(', ') || 'Sin seleccionar'}
                </p>
                <ul>
                  {v.conditions.features.map((f) => (
                    <li key={f}>{f}</li>
                  ))}
                </ul>
                <p>
                  Estado: {states[v.conditions.state] ?? v.conditions.state} / Visibilidad:{' '}
                  {v.conditions.visible ? 'Visible' : 'Privado'} / Orden:{' '}
                  {v.conditions.display_order}
                </p>
              </article>
            ))}
            <Pagination meta={query.data.meta} onPage={setPage} pending={query.isFetching} />
          </>
        )
      )}
    </Modal>
  )
}
export function CloudPlans({
  userId,
  canManage,
  canPublish,
}: {
  userId: number
  canManage: boolean
  canPublish: boolean
}) {
  const client = useQueryClient()
  const [search, setSearch] = useState('')
  const [filter, setFilter] = useState('')
  const [stateFilter, setStateFilter] = useState('all')
  const [appliedState, setAppliedState] = useState('all')
  const [page, setPage] = useState(1)
  const [editor, setEditor] = useState<Plan | null | undefined>(undefined)
  const [statePlan, setStatePlan] = useState<Plan | null>(null)
  const [history, setHistory] = useState<Plan | null>(null)
  const modules = useQuery({
    queryKey: ['cloud', 'plan-modules', userId],
    queryFn: ({ signal }) =>
      cloudApi<{ data: Record<string, string> }>('plans/modules', { signal }),
  })
  const query = useQuery({
    queryKey: ['cloud', 'plans', userId, filter, appliedState, page],
    queryFn: ({ signal }) =>
      cloudApi<CatalogPage<Plan>>(
        `plans?${new URLSearchParams({ search: filter, state: appliedState, page: String(page) })}`,
        { signal },
      ),
  })
  return (
    <section>
      <div className="cloud-welcome">
        <span>CONDICIONES COMERCIALES</span>
        <h1>Planes comerciales</h1>
        <p>Condiciones versionadas. El estado comercial no activa suscripciones ni cobros.</p>
      </div>
      {canManage && (
        <button
          className="cloud-action"
          disabled={!modules.data || modules.isError}
          onClick={() => setEditor(null)}
        >
          Nuevo plan
        </button>
      )}
      <form
        className="cloud-company-filters"
        onSubmit={(e) => {
          e.preventDefault()
          setPage(1)
          setFilter(search)
          setAppliedState(stateFilter)
        }}
      >
        <Field label="Buscar plan">
          <input value={search} maxLength={100} onChange={(e) => setSearch(e.target.value)} />
        </Field>
        <Field label="Filtrar estado de planes">
          <select value={stateFilter} onChange={(e) => setStateFilter(e.target.value)}>
            <option value="all">Todos</option>
            {Object.entries(states).map(([key, label]) => (
              <option key={key} value={key}>
                {label}
              </option>
            ))}
          </select>
        </Field>
        <button className="cloud-action">Buscar planes</button>
      </form>
      <ErrorNotice error={query.error ?? modules.error} />
      {query.isPending ? (
        <Loading />
      ) : (
        query.data &&
        !query.isError && (
          <>
            <div className="table-scroll">
              <table aria-label="Planes comerciales">
                <thead>
                  <tr>
                    <th>Plan</th>
                    <th>Version</th>
                    <th>Mensual</th>
                    <th>Anual</th>
                    <th>Estado</th>
                    <th>Acciones</th>
                  </tr>
                </thead>
                <tbody>
                  {query.data.data.map((plan) => (
                    <tr key={plan.id}>
                      <td>{plan.conditions.name}</td>
                      <td>{plan.revision}</td>
                      <td>{price(plan.conditions.monthly_price, plan.conditions.currency)}</td>
                      <td>{price(plan.conditions.annual_price, plan.conditions.currency)}</td>
                      <td>
                        {states[plan.conditions.state] ?? plan.conditions.state}
                        {plan.conditions.visible ? ' / Visible' : ' / Privado'}
                      </td>
                      <td>
                        {canManage && (
                          <button
                            className="cloud-action"
                            disabled={plan.conditions.state === 'archived'}
                            onClick={() => setEditor(plan)}
                          >
                            Editar {plan.conditions.name}
                          </button>
                        )}
                        {canPublish && plan.conditions.state !== 'archived' && (
                          <button className="cloud-action" onClick={() => setStatePlan(plan)}>
                            Estado {plan.conditions.name}
                          </button>
                        )}
                        <button className="cloud-action" onClick={() => setHistory(plan)}>
                          Versiones {plan.conditions.name}
                        </button>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
            {!query.data.meta.total && <p>No hay planes registrados con este filtro.</p>}
            <Pagination meta={query.data.meta} onPage={setPage} pending={query.isFetching} />
          </>
        )
      )}
      {editor !== undefined && modules.data && (
        <PlanEditor
          plan={editor}
          modules={modules.data.data}
          onClose={() => setEditor(undefined)}
          onSaved={() => {
            setEditor(undefined)
            void client.invalidateQueries({ queryKey: ['cloud', 'plans', userId] })
            void client.invalidateQueries({ queryKey: ['cloud', 'plan-versions', userId] })
          }}
        />
      )}
      {statePlan && (
        <CloudPlanState
          plan={statePlan}
          onClose={() => setStatePlan(null)}
          onSaved={() => {
            setStatePlan(null)
            void client.invalidateQueries({ queryKey: ['cloud', 'plans', userId] })
            void client.invalidateQueries({ queryKey: ['cloud', 'plan-versions', userId] })
          }}
        />
      )}
      {history && modules.data && (
        <PlanHistory
          plan={history}
          userId={userId}
          modules={modules.data.data}
          onClose={() => setHistory(null)}
        />
      )}
    </section>
  )
}
