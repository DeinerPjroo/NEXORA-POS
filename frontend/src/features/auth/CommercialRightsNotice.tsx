import { useSession } from './SessionProvider'

export function CommercialRightsNotice({ compact = false }: { compact?: boolean }) {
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
