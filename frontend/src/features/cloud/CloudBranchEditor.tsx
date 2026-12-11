import { useEffect, useState } from 'react'
import { ErrorNotice, Field, Modal } from '../../components/ui'
import { ApiError } from '../../lib/api'
import { cloudApi } from './cloud-api'

export type CloudBranch = {
  id: number
  name: string
  code: string
  address: string | null
  city: string | null
  phone: string | null
  is_active: boolean
  revision: string
}
export function CloudBranchEditor({
  companyId,
  branch,
  onClose,
  onSaved,
}: {
  companyId: number
  branch: CloudBranch | null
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
      await cloudApi(
        `companies/${context.companyId}/branches${context.branch ? `/${context.branch.id}` : ''}`,
        { method: context.branch ? 'PATCH' : 'POST', body: data },
      )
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
      title={context.branch ? 'Editar sucursal' : 'Nueva sucursal'}
      onClose={onClose}
      locked={busy || (!!payload && !conflict)}
    >
      <p>
        La sucursal pertenece a esta empresa. Al crearla se registra su caja principal, sin abrir
        una sesion de caja ni asignar empleados.
      </p>
      <ErrorNotice error={error} />
      <form
        onSubmit={(e) => {
          e.preventDefault()
          if (busy || conflict) return
          void save(
            payload ?? {
              ...Object.fromEntries(new FormData(e.currentTarget)),
              ...(context.branch ? { expected_revision: context.branch.revision } : {}),
              operation_id: crypto.randomUUID(),
              confirmed: true,
            },
          )
        }}
      >
        <fieldset disabled={busy || !!payload} className="cloud-company-create-fields">
          <Field label="Nombre de sucursal">
            <input name="name" required maxLength={100} defaultValue={context.branch?.name ?? ''} />
          </Field>
          <Field label="Codigo de sucursal">
            <input
              name="code"
              required
              maxLength={20}
              pattern="[A-Za-z0-9_-]+"
              defaultValue={context.branch?.code ?? ''}
            />
          </Field>
          <Field label="Direccion">
            <input name="address" maxLength={200} defaultValue={context.branch?.address ?? ''} />
          </Field>
          <Field label="Ciudad">
            <input name="city" maxLength={80} defaultValue={context.branch?.city ?? ''} />
          </Field>
          <Field label="Telefono">
            <input name="phone" maxLength={30} defaultValue={context.branch?.phone ?? ''} />
          </Field>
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
            {busy ? 'Guardando...' : payload ? 'Reintentar cambios' : 'Guardar sucursal'}
          </button>
        )}
        {!!payload && !busy && !conflict && (
          <p>No se confirmo el resultado. Reintenta sin cambiar los datos.</p>
        )}
      </form>
    </Modal>
  )
}
