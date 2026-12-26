import { CloudCompanyBilling } from './CloudCompanyBilling'
import { OfflineLicensePanel } from './OfflineLicensePanel'
import { CloudCompanyLicense } from './CloudCompanyLicense'
import { CloudCompanySubscription } from './CloudCompanySubscription'
import { CloudCompanyOverview } from './CloudCompanyOverview'
import { CloudBranchState } from './CloudBranchState'
import { CloudBranchEditor, type CloudBranch } from './CloudBranchEditor'
import { CloudCompanyProfile, profileFields, type CompanyProfile } from './CloudCompanyProfile'
import { CloudCompanyAccess } from './CloudCompanyAccess'
import { CloudCompanyHistory } from './CloudCompanyHistory'
import { CloudCompanyEdit } from './CloudCompanyEdit'
import { CloudCompanyCreate } from './CloudCompanyCreate'
import { useNavigate } from 'react-router-dom'
import { useEffect, useState } from 'react'
import { Link, useSearchParams } from 'react-router-dom'
import { useQuery } from '@tanstack/react-query'
import { Building2, ArrowLeft } from 'lucide-react'
import { ErrorNotice, Field, Loading } from '../../components/ui'
import { Pagination } from '../catalog/catalog-ui'
import type { CatalogPage } from '../catalog/types'
import { cloudApi } from './cloud-api'
type Owner = { id: number; name: string; email: string; is_active: boolean }
type Company = {
  id: number
  revision: string
  public_id: string
  name: string
  business_type: string
  currency: string
  timezone: string
  profile: CompanyProfile
  status: string
  commercial_access: { state: string; revision: number }
  created_at: string
  branches_count: number
  owners: Owner[]
  branches?: CloudBranch[]
}
export function CloudCompanies({
  userId,
  companyId,
  canManage,
  canAudit,
  canAccess,
  canBranches,
  canActivity,
  canSubscriptions,
  canManageSubscriptions,
  billingPermissions,
}: {
  userId: number
  companyId?: string
  canManage: boolean
  canAudit: boolean
  canAccess: boolean
  canBranches: boolean
  canActivity: boolean
  canSubscriptions: boolean
  canManageSubscriptions: boolean
  billingPermissions: string[]
}) {
  const navigate = useNavigate()
  const [accessing, setAccessing] = useState(false)
  const [branchState, setBranchState] = useState<CloudBranch | null>(null)
  const [branchEditor, setBranchEditor] = useState<CloudBranch | null | undefined>(undefined)
  const [profiling, setProfiling] = useState(false)
  const [editing, setEditing] = useState(false)
  const [creating, setCreating] = useState(false)
  const [params, setParams] = useSearchParams()
  const [search, setSearch] = useState(params.get('q') ?? '')
  const [status, setStatus] = useState(params.get('status') ?? 'all')
  const page = Number(params.get('page') ?? 1)
  useEffect(() => {
    setSearch(params.get('q') ?? '')
    setStatus(params.get('status') ?? 'all')
  }, [params])
  const query = useQuery({
    queryKey: ['cloud', 'companies', userId, params.toString()],
    enabled: !companyId,
    queryFn: ({ signal }) =>
      cloudApi<CatalogPage<Company>>(
        `companies?${new URLSearchParams({ search: params.get('q') ?? '', status: params.get('status') ?? 'all', page: String(page) })}`,
        { signal },
      ),
  })
  const detail = useQuery({
    queryKey: ['cloud', 'company', userId, companyId],
    enabled: !!companyId,
    queryFn: ({ signal }) => cloudApi<{ data: Company }>(`companies/${companyId}`, { signal }),
  })
  if (companyId) {
    const company = detail.data?.data
    return (
      <section>
        <Link className="cloud-action" to={`/cloud/empresas?${params}`}>
          <ArrowLeft size={16} />
          Volver a empresas
        </Link>
        <ErrorNotice error={detail.error} />
        {detail.isPending ? (
          <Loading />
        ) : (
          company &&
          !detail.isError && (
            <>
              <div className="cloud-welcome">
                <Building2 size={30} />
                <span>EMPRESA #{company.id}</span>
                <h1>{company.name}</h1>
                <p>{company.public_id}</p>
              </div>
              {canManage && (
                <button className="cloud-action" onClick={() => setEditing(true)}>
                  Editar empresa
                </button>
              )}
              {editing && (
                <CloudCompanyEdit
                  company={company}
                  onClose={() => setEditing(false)}
                  onSaved={() => {
                    setEditing(false)
                    void detail.refetch()
                  }}
                />
              )}
              <p>
                Acceso comercial:{' '}
                <strong>
                  {company.commercial_access.state === 'enabled'
                    ? 'Habilitado'
                    : 'Suspendida \u00b7 solo consulta'}
                </strong>
              </p>
              {canAccess && (
                <button className="cloud-action" onClick={() => setAccessing(true)}>
                  {company.commercial_access.state === 'enabled'
                    ? 'Suspender empresa'
                    : 'Reactivar empresa'}
                </button>
              )}
              {accessing && (
                <CloudCompanyAccess
                  company={company}
                  onClose={() => setAccessing(false)}
                  onSaved={() => {
                    setAccessing(false)
                    void detail.refetch()
                  }}
                />
              )}
              <div className="cloud-account-grid">
                <article className="panel">
                  <h2>Informacion registrada</h2>
                  <p>Tipo: {company.business_type}</p>
                  <p>Moneda: {company.currency}</p>
                  <p>Zona: {company.timezone}</p>
                  <p>Estado operativo: {company.status}</p>
                  <p>Registro: {new Date(company.created_at).toLocaleString('es-CO')}</p>
                </article>
                <article className="panel">
                  <h2>Administradores propietarios</h2>
                  {company.owners.map((owner) => (
                    <div key={owner.id}>
                      <strong>{owner.name}</strong>
                      <p>{owner.email}</p>
                      <small>{owner.is_active ? 'Cuenta activa' : 'Cuenta inactiva'}</small>
                    </div>
                  ))}
                </article>
              </div>
              {canAudit && (
                <CloudCompanyHistory
                  key={`history-${company.id}`}
                  companyId={company.id}
                  userId={userId}
                />
              )}
              <article className="panel">
                <h2>Perfil comercial y tributario declarado</h2>
                <dl className="cloud-profile-summary">
                  {Object.entries(profileFields).map(([field, label]) => (
                    <div key={field}>
                      <dt>{label}</dt>
                      <dd>
                        {company.profile[field as keyof typeof profileFields] ?? 'Sin registrar'}
                      </dd>
                    </div>
                  ))}
                </dl>
                <p>
                  Administrador principal:{' '}
                  {company.profile.primary_admin_id
                    ? (company.owners.find((o) => o.id === company.profile.primary_admin_id)
                        ?.name ??
                      `Usuario #${company.profile.primary_admin_id} (designacion previa)`)
                    : 'Sin designacion'}
                </p>
                {canManage && (
                  <button className="cloud-action" onClick={() => setProfiling(true)}>
                    Editar perfil comercial
                  </button>
                )}
                {profiling && (
                  <CloudCompanyProfile
                    company={company}
                    onClose={() => setProfiling(false)}
                    onSaved={() => {
                      setProfiling(false)
                      void detail.refetch()
                    }}
                  />
                )}
                <p className="muted">
                  Informacion declarada. No constituye verificacion tributaria ni cambia documentos
                  historicos.
                </p>
              </article>
              {canActivity && (
                <CloudCompanyOverview
                  key={`overview-${company.id}`}
                  companyId={company.id}
                  userId={userId}
                />
              )}
              {canSubscriptions && (
                <CloudCompanySubscription
                  key={`subscription-${company.id}`}
                  companyId={company.id}
                  userId={userId}
                  canManage={canManageSubscriptions}
                />
              )}
              {canSubscriptions && (
                <CloudCompanyLicense
                  key={`license-${company.id}`}
                  canManage={canManageSubscriptions}
                  companyId={company.id}
                  userId={userId}
                />
              )}
              {billingPermissions.includes('cloud.billing.view') && (
                <CloudCompanyBilling
                  companyId={company.id}
                  userId={userId}
                  permissions={billingPermissions}
                />
              )}
              {billingPermissions.includes('cloud.offline.view') && (
                <OfflineLicensePanel
                  key={`offline-${company.id}-${userId}`}
                  companyId={company.id}
                  userId={userId}
                  permissions={billingPermissions}
                />
              )}
              <h2>Sucursales registradas</h2>
              {canBranches && (
                <button className="cloud-action" onClick={() => setBranchEditor(null)}>
                  Nueva sucursal
                </button>
              )}
              {branchEditor !== undefined && (
                <CloudBranchEditor
                  companyId={company.id}
                  branch={branchEditor}
                  onClose={() => setBranchEditor(undefined)}
                  onSaved={() => {
                    setBranchEditor(undefined)
                    void detail.refetch()
                  }}
                />
              )}
              {branchState && (
                <CloudBranchState
                  companyId={company.id}
                  branch={branchState}
                  onClose={() => setBranchState(null)}
                  onSaved={() => {
                    setBranchState(null)
                    void detail.refetch()
                  }}
                />
              )}
              <div className="cloud-account-grid">
                {company.branches?.map((b) => (
                  <article className="panel" key={b.id}>
                    <strong>{b.name}</strong>
                    <p>{b.code}</p>
                    <p>
                      {[b.address, b.city, b.phone].filter(Boolean).join(' / ') ||
                        'Sin contacto registrado'}
                    </p>
                    {canBranches && (
                      <button className="cloud-action" onClick={() => setBranchEditor(b)}>
                        Editar {b.name}
                      </button>
                    )}
                    <span>{b.is_active ? 'Activa' : 'Inactiva'}</span>
                    {canBranches && (
                      <button className="cloud-action" onClick={() => setBranchState(b)}>
                        {b.is_active ? 'Desactivar' : 'Activar'} {b.name}
                      </button>
                    )}
                  </article>
                ))}
              </div>
              <p className="muted">
                Consulta de metadata empresarial. No inicia sesion como empleado ni abre datos de
                pedidos, pagos o clientes.
              </p>
            </>
          )
        )}
      </section>
    )
  }
  return (
    <section>
      <div className="cloud-welcome">
        <Building2 size={30} />
        <span>DIRECTORIO EMPRESARIAL</span>
        <h1>Empresas registradas</h1>
        <p>
          Se reutilizan los espacios de Nexora POS. El estado operativo existente no equivale a una
          licencia o suscripcion comercial.
        </p>
      </div>
      {canManage && (
        <button className="cloud-action" onClick={() => setCreating(true)}>
          Nueva empresa
        </button>
      )}
      {creating && (
        <CloudCompanyCreate
          onClose={() => setCreating(false)}
          onCreated={(id) => {
            setCreating(false)
            navigate(`/cloud/empresas/${id}`)
          }}
        />
      )}
      <form
        className="cloud-company-filters"
        onSubmit={(e) => {
          e.preventDefault()
          setParams(new URLSearchParams({ q: search, status, page: '1' }))
        }}
      >
        <Field label="Buscar empresa">
          <input
            value={search}
            maxLength={100}
            placeholder="Nombre o identificador publico"
            onChange={(e) => setSearch(e.target.value)}
          />
        </Field>
        <Field label="Estado operativo">
          <select value={status} onChange={(e) => setStatus(e.target.value)}>
            <option value="all">Todos</option>
            <option value="active">Activas</option>
            <option value="other">Otros estados registrados</option>
          </select>
        </Field>
        <button className="cloud-action" disabled={query.isFetching}>
          Buscar empresas
        </button>
      </form>
      <ErrorNotice error={query.error} />
      {query.isPending ? (
        <Loading />
      ) : (
        query.data &&
        !query.isError && (
          <>
            <p>{query.data.meta.total} empresas con este filtro.</p>
            <div className="table-scroll">
              <table aria-label="Empresas de Nexora Cloud">
                <thead>
                  <tr>
                    <th>Empresa</th>
                    <th>Estado operativo</th>
                    <th>Sucursales</th>
                    <th>Propietarios</th>
                    <th>Registro</th>
                    <th>Accion</th>
                  </tr>
                </thead>
                <tbody>
                  {query.data.data.map((company) => (
                    <tr key={company.id}>
                      <td>
                        <strong>{company.name}</strong>
                        <br />
                        {company.public_id}
                      </td>
                      <td>{company.status}</td>
                      <td>{company.branches_count}</td>
                      <td>
                        {company.owners.map((o) => o.name).join(', ') ||
                          'Sin propietario identificado'}
                      </td>
                      <td>{new Date(company.created_at).toLocaleDateString('es-CO')}</td>
                      <td>
                        <Link
                          className="cloud-action"
                          to={`/cloud/empresas/${company.id}?${params}`}
                        >
                          Ver {company.name}
                        </Link>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
            {!query.data.meta.total && <p>No hay empresas con este filtro.</p>}
            <Pagination
              meta={query.data.meta}
              onPage={(p) => {
                const next = new URLSearchParams(params)
                next.set('page', String(p))
                setParams(next)
              }}
              pending={query.isFetching}
            />
          </>
        )
      )}
    </section>
  )
}
