import { useEffect, useState } from 'react'
import { ErrorNotice, Field, Modal } from '../../components/ui'
import { ApiError } from '../../lib/api'
import { cloudApi } from './cloud-api'

import type { CloudBranch } from './CloudBranchEditor'
export function CloudBranchState({
  companyId,
  branch,
  onClose,
  onSaved,
}: {
  companyId: number
  branch: CloudBranch
  onClose: () => void
  onSaved: () => void
}) {
  const [context] = useState({ companyId, branch })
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
      await cloudApi(`companies/${context.companyId}/branches/${context.branch.id}/state`, {
        method: 'POST',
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
  return (
    <Modal
      title={context.branch.is_active ? 'Desactivar sucursal' : 'Activar sucursal'}
      onClose={onClose}
      locked={busy || (!!payload && !conflict)}
    >
      <p>
        <strong>{context.branch.name}</strong>:{' '}
        {context.branch.is_active
          ? 'se desactivara sin eliminar registros. Deben estar resueltas las operaciones, reservas y turnos pendientes de esta sucursal.'
          : 'se activara para operar con los permisos existentes. No se abriran cajas ni se asignaran empleados.'}
      </p>
      <ErrorNotice error={error} />
      <form
        onSubmit={(e) => {
          e.preventDefault()
          if (busy || conflict) return
          void save(
            payload ?? {
              ...Object.fromEntries(new FormData(e.currentTarget)),
              expected_revision: context.branch.revision,
              is_active: !context.branch.is_active,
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
            {busy ? 'Guardando...' : payload ? 'Reintentar cambios' : 'Confirmar estado'}
          </button>
        )}
        {!!payload && !busy && !conflict && (
          <p>No se confirmo el resultado. Reintenta sin cambiar los datos.</p>
        )}
      </form>
    </Modal>
  )
}
