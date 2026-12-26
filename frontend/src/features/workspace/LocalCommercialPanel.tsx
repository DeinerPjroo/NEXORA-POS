import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { api } from '../../lib/api'
import { ErrorNotice, Loading } from '../../components/ui'
import { BudgetMeter, OfflineState } from '../cloud/OfflineLicensePanel'
import { useSession } from '../auth/SessionProvider'
type State = {
  company: string
  branch_id: number
  branch_name?: string | null
  installation_uuid: string
  plan: string | null
  modality: string | null
  status: string
  expires_at: number | null
  last_validation: string | null
  offline_remaining_seconds: number
  revision: number | null
  commercial_revision?: number | null
  trust_state: string
  quarantined: boolean
  restriction: string | null
  modules: string[]
  budgets: Record<string, { assigned: number; consumed: number; remaining: number }>
  financial_operations_enabled: false
  continuation_states: string[]
  continuation_requires: string
}
export function LocalCommercialPanel() {
  const { session } = useSession()
  const [open, setOpen] = useState(false)
  const query = useQuery({
    queryKey: ['local-commercial-status', session?.company.id, session?.user.id],
    enabled: open,
    retry: false,
    queryFn: ({ signal }) =>
      api<{ data: State }>('local-commercial/status', { signal }).then((r) => r.data),
    refetchInterval: open ? 30000 : false,
  })
  const s = query.data
  return (
    <section className="panel offline-admin">
      <button aria-expanded={open} onClick={() => setOpen(!open)}>
        Información comercial local
      </button>
      {open && (
        <>
          <header>
            <div>
              <p className="eyebrow">NEXORA LOCAL</p>
              <h2>Licencia de esta instalación</h2>
            </div>
            <button disabled={query.isFetching} onClick={() => void query.refetch()}>
              Actualizar
            </button>
          </header>
          <p className="offline-note">
            Una licencia vigente y una autorización financiera son controles diferentes. La
            operación financiera offline productiva permanece deshabilitada.
          </p>
          <ErrorNotice error={query.error} />
          {query.isPending ? (
            <Loading />
          ) : (
            s && (
              <>
                <OfflineState state={s.status} />
                <div className="offline-grid">
                  <article>
                    <h3>{s.company}</h3>
                    <p>{s.branch_name ?? `Sucursal #${s.branch_id}`}</p>
                    <p className="offline-identity">{s.installation_uuid}</p>
                    <p>
                      {s.plan ?? 'Plan no disponible'} · {s.modality ?? 'Sin modalidad validada'}
                    </p>
                  </article>
                  <article>
                    <h3>Vigencia comercial</h3>
                    <p>
                      Contrato:{' '}
                      {s.expires_at
                        ? new Date(s.expires_at * 1000).toLocaleString('es-CO')
                        : 'Sin vigencia validada'}
                    </p>
                    <p>
                      Ventana restante: {Math.floor(s.offline_remaining_seconds / 60)} minutos al
                      consultar
                    </p>
                    <p>Última recepción: {s.last_validation ?? 'No disponible'}</p>
                    <p>Revisión de licencia: {s.revision ?? 'No disponible'}</p>
                    <p>Revisión comercial: {s.commercial_revision ?? 'No disponible'}</p>
                  </article>
                  <article>
                    <h3>Seguridad y autoridad</h3>
                    <p>
                      Confianza: {s.trust_state === 'verified' ? 'Verificada' : 'No disponible'}
                    </p>
                    <p>Cuarentena: {s.quarantined ? 'Activa' : 'No reportada'}</p>
                    <strong>Autoridad financiera productiva: no habilitada</strong>
                    {s.restriction && <p>Restricción: {s.restriction}</p>}
                  </article>
                </div>
                <h3>Módulos contratados</h3>
                <p>{s.modules.length ? s.modules.join(' · ') : 'Sin módulos validados'}</p>
                <h3>Presupuestos locales</h3>
                <div className="offline-grid">
                  {Object.entries(s.budgets).map(([k, v]) => (
                    <BudgetMeter key={k} label={k} assigned={v.assigned} used={v.consumed} />
                  ))}
                </div>
                <h3>Obligaciones anteriores</h3>
                <p>
                  El vencimiento ordinario no elimina obligaciones registradas. Completar una
                  obligación exige su recibo original, permisos y límites de saldo; este panel no
                  autoriza operaciones.
                </p>
                <p>
                  Revocación, cuarentena y pérdida de confianza se tratan como restricciones
                  distintas del vencimiento.
                </p>
              </>
            )
          )}
        </>
      )}
    </section>
  )
}
