import { useEffect, useState } from 'react'
import { ErrorNotice, Field, Modal } from '../../components/ui'
import { ApiError } from '../../lib/api'
import { cloudApi } from './cloud-api'

export function CloudCompanyAccess({
  company,
  onClose,
  onSaved,
}: {
  company: { id: number; name: string; commercial_access: { state: string; revision: number } }
  onClose: () => void
  onSaved: () => void
}) {
  const [context] = useState(company)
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
      await cloudApi(`companies/${context.id}/access`, { method: 'POST', body: data })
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
    <Modal title="Acceso comercial" onClose={onClose} locked={busy || (!!payload && !conflict)}>
      <p>
        <strong>{context.name}</strong>:{' '}
        {context.commercial_access.state === 'enabled'
          ? 'se suspendera el registro de nuevas operaciones; la consulta y la seguridad personal seguiran disponibles. El servidor exige finalizar cajas, pedidos, comandas, entregas, cuentas, asistencias y fondos de repartidores.'
          : 'se reactivara el registro de operaciones. Los permisos de los empleados no cambian.'}
      </p>
      <ErrorNotice error={error} />
      <form
        onSubmit={(e) => {
          e.preventDefault()
          if (busy || conflict) return
          void save(
            payload ?? {
              ...Object.fromEntries(new FormData(e.currentTarget)),
              revision: context.commercial_access.revision,
              state: context.commercial_access.state === 'enabled' ? 'suspended' : 'enabled',
              operation_id: crypto.randomUUID(),
              confirmed: true,
            },
          )
        }}
      >
        <fieldset disabled={busy || !!payload} className="cloud-company-create-fields">
          <Field label="Motivo del cambio">
            <input name="reason" required maxLength={500} />
          </Field>
          <label>
            <input type="checkbox" required /> Confirmo estos cambios.
          </label>
        </fieldset>
        {conflict ? (
          <button type="button" className="cloud-action" onClick={onSaved}>
            Cerrar y actualizar detalle
          </button>
        ) : (
          <button type="submit" className="cloud-action" disabled={busy}>
            {busy ? 'Guardando...' : payload ? 'Reintentar cambios' : 'Confirmar acceso'}
          </button>
        )}
        {!!payload && !busy && !conflict && (
          <p>No se confirmo el resultado. Reintenta sin cambiar los datos.</p>
        )}
      </form>
    </Modal>
  )
}
