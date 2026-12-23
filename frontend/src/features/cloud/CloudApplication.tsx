import { CloudSecurity } from './CloudSecurity'
import { CommercialWebsiteEditor } from './CommercialWebsiteEditor'
import { CommercialLeads } from './CommercialLeads'
import { CloudPlans } from './CloudPlans'
import { CloudCompanies } from './CloudCompanies'
import { SupportDesk } from '../support/SupportDesk'
import { SupportNoticeBadge } from '../support/SupportNotices'
import { useEffect, useState, type FormEvent } from 'react'
import { Link, useLocation, useNavigate } from 'react-router-dom'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { CloudDashboard } from './CloudDashboard'
import {
  Building2,
  ShieldCheck,
  LogOut,
  Monitor,
  FileClock,
  LayoutDashboard,
  RefreshCw,
} from 'lucide-react'
import { ErrorNotice, Field, Loading, Modal } from '../../components/ui'
import { ApiError } from '../../lib/api'
import { Pagination } from '../catalog/catalog-ui'
import type { CatalogPage } from '../catalog/types'
import { cloudApi } from './cloud-api'
import './cloud.css'

type Identity = { id: number; name: string; email: string; role: string; permissions: string[] }
type Device = { reference: string; last_activity: number; current: boolean }
type Audit = {
  id: number
  cloud_user_id: number | null
  action: string
  context: Record<string, unknown>
  created_at: string
}
function CloudLogin({ onLogin }: { onLogin: (user: Identity) => void }) {
  const [error, setError] = useState<unknown>(null)
  const [pending, setPending] = useState(false)
  const [mfa, setMfa] = useState(false)
  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    if (pending) return
    const form = event.currentTarget
    const data = new FormData(form)
    setPending(true)
    setError(null)
    try {
      const result = await cloudApi<{ data?: Identity; mfa_required?: boolean }>(
        mfa ? 'mfa/challenge' : 'login',
        {
          method: 'POST',
          body: mfa
            ? { method: data.get('method'), credential: data.get('credential') }
            : { email: data.get('email'), password: data.get('password') },
        },
      )
      form.reset()
      if (result.mfa_required) setMfa(true)
      else if (result.data) onLogin(result.data)
    } catch (error) {
      setError(error)
    } finally {
      setPending(false)
    }
  }
  return (
    <main className="cloud-login">
      <section className="cloud-login-brand">
        <ShieldCheck size={38} />
        <strong>
          NEXORA <span>CLOUD</span>
        </strong>
        <p>Administracion de la plataforma</p>
      </section>
      <form className="panel" onSubmit={(e) => void submit(e)}>
        <h1>Acceso de plataforma</h1>
        <p>
          Utiliza tu cuenta de Nexora Cloud. Las credenciales de restaurante pertenecen a Nexora
          POS.
        </p>
        <ErrorNotice error={error} />
        {!mfa ? (
          <>
            <Field label="Correo de plataforma">
              <input
                type="email"
                name="email"
                autoComplete="username"
                required
                maxLength={254}
                disabled={pending}
              />
            </Field>
            <Field label="Contrasena de plataforma">
              <input
                type="password"
                name="password"
                autoComplete="current-password"
                required
                maxLength={72}
                disabled={pending}
              />
            </Field>
          </>
        ) : (
          <>
            <Field label="Metodo de verificacion">
              <select name="method" disabled={pending}>
                <option value="totp">Aplicacion autenticadora</option>
                <option value="recovery">Codigo de recuperacion</option>
              </select>
            </Field>
            <Field label="Codigo MFA de plataforma">
              <input
                name="credential"
                autoComplete="one-time-code"
                required
                maxLength={80}
                disabled={pending}
              />
            </Field>
            <button type="button" disabled={pending} onClick={() => setMfa(false)}>
              Volver al acceso
            </button>
          </>
        )}
        <button className="button primary" disabled={pending}>
          {pending ? 'Verificando...' : mfa ? 'Verificar acceso' : 'Entrar a Nexora Cloud'}
        </button>
        <Link to="/ingresar">Ir a Nexora POS</Link>
      </form>
    </main>
  )
}
function Sessions({ userId }: { userId: number }) {
  const query = useQuery({
    queryKey: ['cloud', 'sessions', userId],
    queryFn: ({ signal }) => cloudApi<{ data: Device[]; limit: number }>('sessions', { signal }),
  })
  const [selected, setSelected] = useState<Device | null>(null)
  const [error, setError] = useState<unknown>(null)
  const [pending, setPending] = useState(false)
  return (
    <section>
      <h1>Mis sesiones de plataforma</h1>
      <p>Hasta 100 sesiones recientes. La referencia es una huella y no permite iniciar sesion.</p>
      <ErrorNotice error={query.error} />
      <button type="button" onClick={() => void query.refetch()} disabled={query.isFetching}>
        <RefreshCw size={16} />
        Actualizar sesiones
      </button>
      {query.isPending ? (
        <Loading />
      ) : (
        <div className="cloud-devices">
          {query.data?.data.map((device) => (
            <article className="panel" key={device.reference}>
              <Monitor size={22} />
              <strong>{device.current ? 'Este dispositivo' : 'Otra sesion'}</strong>
              <p>
                Actividad: {new Date(device.last_activity * 1000).toLocaleString('es-CO')} (hora del
                navegador)
              </p>
              <small>Referencia: {device.reference.slice(0, 12)}</small>
              <button className="cloud-action" type="button" onClick={() => setSelected(device)}>
                Revocar sesion{device.current ? ' actual' : ''}
              </button>
            </article>
          ))}
        </div>
      )}
      {selected && (
        <Modal
          title="Revocar sesion de plataforma"
          locked={pending}
          onClose={() => {
            if (!pending) {
              setSelected(null)
              setError(null)
            }
          }}
        >
          <form
            onSubmit={async (e) => {
              e.preventDefault()
              if (pending) return
              const data = new FormData(e.currentTarget)
              setPending(true)
              setError(null)
              try {
                await cloudApi('sessions', {
                  method: 'DELETE',
                  body: { reference: selected.reference, reason: data.get('reason') },
                })
                setSelected(null)
                await query.refetch()
              } catch (error) {
                setError(error)
              } finally {
                setPending(false)
              }
            }}
          >
            <p>Se cerrara unicamente esta sesion de Nexora Cloud.</p>
            <ErrorNotice error={error} />
            <Field label="Motivo de revocacion">
              <input name="reason" required minLength={3} maxLength={250} disabled={pending} />
            </Field>
            <button className="button primary" disabled={pending}>
              Confirmar revocacion
            </button>
          </form>
        </Modal>
      )}
    </section>
  )
}
function AuditLog({ userId }: { userId: number }) {
  const [page, setPage] = useState(1)
  const query = useQuery({
    queryKey: ['cloud', 'audit', userId, page],
    queryFn: ({ signal }) => cloudApi<CatalogPage<Audit>>(`audit?page=${page}`, { signal }),
  })
  return (
    <section>
      <h1>Auditoria de plataforma</h1>
      <p>Eventos de Cloud; no incluye informacion operativa privada de restaurantes.</p>
      <ErrorNotice error={query.error} />
      {query.isPending ? (
        <Loading />
      ) : (
        query.data && (
          <>
            <div className="table-scroll">
              <table aria-label="Auditoria Cloud">
                <thead>
                  <tr>
                    <th>Evento</th>
                    <th>Usuario Cloud</th>
                    <th>Fecha</th>
                    <th>Contexto</th>
                  </tr>
                </thead>
                <tbody>
                  {query.data.data.map((row) => (
                    <tr key={row.id}>
                      <td>{row.action}</td>
                      <td>{row.cloud_user_id ?? 'Sin cuenta identificada'}</td>
                      <td>{new Date(row.created_at).toLocaleString('es-CO')}</td>
                      <td>
                        <code>{JSON.stringify(row.context)}</code>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
            <Pagination meta={query.data.meta} onPage={setPage} pending={query.isFetching} />
          </>
        )
      )}
    </section>
  )
}
export function CloudApplication() {
  const client = useQueryClient()
  const navigate = useNavigate()
  const { pathname } = useLocation()
  const identity = useQuery({
    queryKey: ['cloud', 'identity'],
    queryFn: async ({ signal }) => {
      try {
        return (await cloudApi<{ data: Identity }>('me', { signal })).data
      } catch (error) {
        if (error instanceof ApiError && error.status === 401) return null
        throw error
      }
    },
    retry: false,
  })
  const [error, setError] = useState<unknown>(null)
  const [pending, setPending] = useState(false)
  const clear = () => {
    client.removeQueries({
      predicate: (q) => q.queryKey[0] === 'cloud' && q.queryKey[1] !== 'identity',
    })
    client.setQueryData(['cloud', 'identity'], null)
  }
  useEffect(() => {
    const expired = () => clear()
    window.addEventListener('nexora:cloud-unauthorized', expired)
    return () => window.removeEventListener('nexora:cloud-unauthorized', expired)
  }, [client])
  if (identity.isPending) return <Loading />
  if (identity.isError)
    return (
      <main className="cloud-login">
        <ErrorNotice error={identity.error} />
        <button type="button" onClick={() => void identity.refetch()}>
          Reintentar plataforma
        </button>
      </main>
    )
  if (!identity.data)
    return (
      <CloudLogin
        onLogin={(user) => {
          client.setQueryData(['cloud', 'identity'], user)
          navigate('/cloud', { replace: true })
        }}
      />
    )
  const user = identity.data
  const can = (p: string) => user.permissions.includes(p)
  const companyMatch = pathname.match(/^\/cloud\/empresas\/(\d+)$/)
  const tab =
    pathname === '/cloud/seguridad'
      ? 'security'
      : pathname === '/cloud/sitio-web'
        ? 'website'
        : pathname === '/cloud/prospectos'
          ? 'leads'
          : pathname === '/cloud/soporte'
            ? 'support'
            : pathname === '/cloud/empresas' || companyMatch
              ? 'companies'
              : pathname === '/cloud/planes'
                ? 'plans'
                : pathname === '/cloud/sesiones'
                  ? 'sessions'
                  : pathname === '/cloud/auditoria'
                    ? 'audit'
                    : pathname === '/cloud' || pathname === '/cloud/ingresar'
                      ? 'dashboard'
                      : 'unknown'
  return (
    <div className="cloud-environment">
      <header className="cloud-header">
        <Link className="cloud-brand" to="/cloud">
          NEXORA <span>CLOUD</span>
        </Link>
        <nav aria-label="Navegacion de plataforma">
          <Link to="/cloud" aria-current={tab === 'dashboard' ? 'page' : undefined}>
            <LayoutDashboard size={17} />
            Dashboard
          </Link>
          {can('cloud.support.view') && (
            <Link to="/cloud/soporte" aria-current={tab === 'support' ? 'page' : undefined}>
              Soporte
              <SupportNoticeBadge cloud scope={String(user.id)} />
            </Link>
          )}
          {can('cloud.companies.view') && (
            <Link to="/cloud/empresas" aria-current={tab === 'companies' ? 'page' : undefined}>
              <Building2 size={17} />
              Empresas
            </Link>
          )}
          {can('cloud.website.view') && (
            <Link to="/cloud/sitio-web" aria-current={tab === 'website' ? 'page' : undefined}>
              Sitio web comercial
            </Link>
          )}
          {can('cloud.leads.view') && (
            <Link to="/cloud/prospectos" aria-current={tab === 'leads' ? 'page' : undefined}>
              Prospectos
            </Link>
          )}
          {can('cloud.plans.view') && (
            <Link to="/cloud/planes" aria-current={tab === 'plans' ? 'page' : undefined}>
              Planes
            </Link>
          )}
          {can('cloud.sessions.view') && (
            <Link to="/cloud/sesiones" aria-current={tab === 'sessions' ? 'page' : undefined}>
              <Monitor size={17} />
              Sesiones
            </Link>
          )}
          {can('cloud.audit.view') && (
            <Link to="/cloud/auditoria" aria-current={tab === 'audit' ? 'page' : undefined}>
              <FileClock size={17} />
              Auditoria
            </Link>
          )}
        </nav>
        <Link to="/cloud/seguridad">Seguridad MFA</Link>
        <span>{user.name}</span>
        <button
          type="button"
          disabled={pending}
          onClick={async () => {
            setPending(true)
            setError(null)
            try {
              await cloudApi('logout', { method: 'POST' })
              clear()
              navigate('/cloud/ingresar', { replace: true })
            } catch (error) {
              setError(error)
            } finally {
              setPending(false)
            }
          }}
        >
          <LogOut size={17} />
          Salir de Cloud
        </button>
      </header>
      <main className="cloud-content">
        <ErrorNotice error={error} />
        {tab === 'security' ? (
          <CloudSecurity key={user.id} userId={user.id} />
        ) : tab === 'website' && can('cloud.website.view') ? (
          <CommercialWebsiteEditor
            key={user.id}
            canEdit={can('cloud.website.edit')}
            canPublish={can('cloud.website.publish')}
          />
        ) : tab === 'leads' && can('cloud.leads.view') ? (
          <CommercialLeads
            key={user.id}
            scope={user.id}
            canManage={can('cloud.leads.manage')}
            canConvert={can('cloud.leads.manage') && can('cloud.companies.manage')}
          />
        ) : tab === 'support' && can('cloud.support.view') ? (
          <SupportDesk
            cloud
            cloudUserId={user.id}
            canManage={can('cloud.support.manage')}
            scope={String(user.id)}
          />
        ) : tab === 'companies' && can('cloud.companies.view') ? (
          <CloudCompanies
            billingPermissions={user.permissions}
            canSubscriptions={can('cloud.subscriptions.view')}
            canManageSubscriptions={can('cloud.subscriptions.manage')}
            canActivity={can('cloud.companies.activity')}
            canBranches={can('cloud.branches.manage')}
            canAccess={can('cloud.companies.access')}
            canAudit={can('cloud.audit.view')}
            canManage={can('cloud.companies.manage')}
            userId={user.id}
            companyId={companyMatch?.[1]}
          />
        ) : tab === 'plans' && can('cloud.plans.view') ? (
          <CloudPlans
            userId={user.id}
            canManage={can('cloud.plans.manage')}
            canPublish={can('cloud.plans.publish')}
          />
        ) : tab === 'sessions' && can('cloud.sessions.view') ? (
          <Sessions userId={user.id} />
        ) : tab === 'audit' && can('cloud.audit.view') ? (
          <AuditLog userId={user.id} />
        ) : tab === 'dashboard' && can('cloud.dashboard.view') ? (
          <>
            <div className="cloud-welcome">
              <Building2 size={34} />
              <span>CONTROL DE PLATAFORMA</span>
              <h1>Bienvenido a Nexora Cloud</h1>
              <p>Identidad y sesiones independientes de los restaurantes.</p>
            </div>
            {can('cloud.billing.view') && (
              <CloudDashboard
                portfolio={can('cloud.companies.activity') && can('cloud.subscriptions.view')}
              />
            )}
            <div className="cloud-account-grid">
              <article className="panel">
                <h2>Tu cuenta de plataforma</h2>
                <strong>{user.name}</strong>
                <p>{user.email}</p>
                <small>Rol: {user.role}</small>
              </article>
              <article className="panel">
                <ShieldCheck size={26} />
                <h2>Acceso separado</h2>
                <p>
                  Esta cuenta administra Nexora Cloud. No inicia sesion como empleado ni concede
                  acceso a pedidos de restaurantes.
                </p>
              </article>
            </div>
          </>
        ) : (
          <section role="alert">
            <h1>Seccion no disponible</h1>
            <Link to="/cloud">Volver al dashboard</Link>
          </section>
        )}
      </main>
    </div>
  )
}
