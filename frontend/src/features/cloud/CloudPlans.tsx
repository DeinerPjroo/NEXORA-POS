import { useEffect, useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { ErrorNotice, Field, Loading, Modal } from '../../components/ui'
import { Pagination } from '../catalog/catalog-ui'
import type { CatalogPage } from '../catalog/types'
import { ApiError } from '../../lib/api'
import { cloudApi } from './cloud-api'

type Conditions = {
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
}
type Plan = { id: number; revision: number; version_id: number; conditions: Conditions }
type Version = {
  id: number
  revision: number
  conditions: Conditions
  reason: string
  created_at: string
}
const price = (amount: string | null, currency: string) =>
  amount === null ? 'Sin definir' : `${amount} ${currency}`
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
  const value = context?.conditions
  return (
    <Modal
      title={context ? 'Editar borrador de plan' : 'Nuevo borrador de plan'}
      className="modal cloud-plan-modal"
      locked={busy || (!!payload && !conflict)}
      onClose={onClose}
    >
      <p>
        Borrador comercial privado. Guardar conserva una nueva version; no asigna suscripciones ni
        modifica accesos.
      </p>
      <ErrorNotice error={error} />
      <form
        onSubmit={(e) => {
          e.preventDefault()
          if (busy || conflict) return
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
              branch_limit: limit('branch_limit'),
              employee_limit: limit('employee_limit'),
              terminal_limit: limit('terminal_limit'),
              modules: f.getAll('modules'),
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
            <Field
              key={key}
              label={['Limite de sucursales', 'Limite de empleados', 'Limite de terminales'][i]}
            >
              <input
                name={key}
                type="number"
                min={1}
                max={1000000}
                placeholder="Sin limite configurado"
                defaultValue={value?.[key] ?? ''}
              />
            </Field>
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
            {Object.entries(modules).map(([key, label]) => (
              <label key={key}>
                <input
                  type="checkbox"
                  name="modules"
                  value={key}
                  defaultChecked={value?.modules.includes(key) ?? false}
                />
                {label}
              </label>
            ))}
          </fieldset>
          <Field label="Motivo del cambio">
            <input name="reason" required maxLength={500} />
          </Field>
          <label>
            <input type="checkbox" required /> Confirmo estas condiciones de borrador.
          </label>
        </fieldset>
        {conflict ? (
          <button type="button" className="cloud-action" onClick={onSaved}>
            Cerrar y actualizar planes
          </button>
        ) : (
          <button className="cloud-action" disabled={busy}>
            {busy ? 'Guardando...' : payload ? 'Reintentar borrador' : 'Guardar borrador'}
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
                  Sucursales: {v.conditions.branch_limit ?? 'Sin limite configurado'} / Empleados:{' '}
                  {v.conditions.employee_limit ?? 'Sin limite configurado'} / Terminales:{' '}
                  {v.conditions.terminal_limit ?? 'Sin limite configurado'}
                </p>
                <p>
                  Prueba: {v.conditions.trial_days} dias / Soporte:{' '}
                  {v.conditions.support_level ?? 'Sin definir'}
                </p>
                <p>{v.conditions.description}</p>
                <p>
                  Modulos:{' '}
                  {v.conditions.modules.map((key) => modules[key] ?? key).join(', ') ||
                    'Sin seleccionar'}
                </p>
                <ul>
                  {v.conditions.features.map((f) => (
                    <li key={f}>{f}</li>
                  ))}
                </ul>
                <p>Estado: borrador privado / Orden: {v.conditions.display_order}</p>
              </article>
            ))}
            <Pagination meta={query.data.meta} onPage={setPage} pending={query.isFetching} />
          </>
        )
      )}
    </Modal>
  )
}
export function CloudPlans({ userId, canManage }: { userId: number; canManage: boolean }) {
  const client = useQueryClient()
  const [search, setSearch] = useState('')
  const [filter, setFilter] = useState('')
  const [page, setPage] = useState(1)
  const [editor, setEditor] = useState<Plan | null | undefined>(undefined)
  const [history, setHistory] = useState<Plan | null>(null)
  const modules = useQuery({
    queryKey: ['cloud', 'plan-modules', userId],
    queryFn: ({ signal }) =>
      cloudApi<{ data: Record<string, string> }>('plans/modules', { signal }),
  })
  const query = useQuery({
    queryKey: ['cloud', 'plans', userId, filter, page],
    queryFn: ({ signal }) =>
      cloudApi<CatalogPage<Plan>>(
        `plans?${new URLSearchParams({ search: filter, page: String(page) })}`,
        { signal },
      ),
  })
  return (
    <section>
      <div className="cloud-welcome">
        <span>CONDICIONES COMERCIALES</span>
        <h1>Planes comerciales</h1>
        <p>Borradores versionados. Sin suscripciones, publicacion ni cobros automaticos.</p>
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
        }}
      >
        <Field label="Buscar plan">
          <input value={search} maxLength={100} onChange={(e) => setSearch(e.target.value)} />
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
                      <td>Borrador privado</td>
                      <td>
                        {canManage && (
                          <button className="cloud-action" onClick={() => setEditor(plan)}>
                            Editar {plan.conditions.name}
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
