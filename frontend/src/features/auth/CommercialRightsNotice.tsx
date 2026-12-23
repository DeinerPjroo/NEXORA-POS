import { useSession } from './SessionProvider'

function CommercialConditions({ compact = false }: { compact?: boolean }) {
  const { session } = useSession()
  const rights = session?.commercial_rights
  if (!rights || rights.mode === 'legacy') return null
  const restricted = Object.values(rights.modules).filter((module) => !module.can_start)
  if (!restricted.length) return null
  const detail = `Fuera de la vigencia o del plan: ${restricted.map((module) => module.label).join(', ')}. Se conservan las operaciones ya iniciadas y sus permisos.`
  return compact ? (
    <span className="terminal-operator" title={detail} aria-label="Condiciones de licencia">
      Licencia
    </span>
  ) : (
    <div className="notice" role="status">
      <strong>Condiciones de licencia</strong>
      <p>{detail}</p>
    </div>
  )
}

export function CommercialRightsNotice({ compact = false }: { compact?: boolean }) {
  const { session } = useSession()
  const local = session?.local_identity
  const detail = local
    ? `Sesion local autorizada hasta ${local.expires_at}. Cloud sin comprobar. Sin sincronizacion.`
    : ''
  return (
    <>
      {local &&
        (compact ? (
          <span className="terminal-operator" role="status" title={detail} aria-label={detail}>
            Local
          </span>
        ) : (
          <div
            className="notice"
            role="status"
            style={{ borderInlineStart: '3px solid #1769CB', display: 'block' }}
          >
            <strong>Sesion local autorizada</strong>
            <p>Servidor local disponible. Cloud sin comprobar. Sin sincronizacion.</p>
            <small>Vigencia: {local.expires_at}</small>
          </div>
        ))}
      <CommercialConditions compact={compact} />
    </>
  )
}
