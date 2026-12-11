import { useEffect, useState } from 'react'
import { ErrorNotice, Field, Modal } from '../../components/ui'
import { ApiError } from '../../lib/api'
import { cloudApi } from './cloud-api'

export function CloudCompanyEdit({
  company,
  onClose,
  onSaved,
}: {
  company: { id: number; name: string; business_type: string; revision: string }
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
      await cloudApi(`companies/${context.id}`, { method: 'PATCH', body: data })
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
    <Modal title="Editar empresa" onClose={onClose} locked={busy || (!!payload && !conflict)}>
      <p>
        Actualiza el nombre y el tipo de negocio. Los registros historicos conservan sus datos
        originales.
      </p>
      <ErrorNotice error={error} />
      <form
        onSubmit={(e) => {
          e.preventDefault()
          if (busy || conflict) return
          void save(
            payload ?? {
              ...Object.fromEntries(new FormData(e.currentTarget)),
              expected_revision: context.revision,
              operation_id: crypto.randomUUID(),
              confirmed: true,
            },
          )
        }}
      >
        <fieldset disabled={busy || !!payload} className="cloud-company-create-fields">
          <Field label="Nombre de empresa">
            <input name="name" defaultValue={context.name} required maxLength={120} />
          </Field>
          <Field label="Tipo de negocio">
            <select name="business_type" defaultValue={context.business_type}>
              <option value="restaurant">Restaurante</option>
              <option value="pizzeria">Pizzeria</option>
              <option value="cafe">Cafe</option>
              <option value="fast_food">Comida rapida</option>
              <option value="bar">Bar</option>
              <option value="bakery">Panaderia</option>
              <option value="other">Otro</option>
            </select>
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
            {busy ? 'Guardando...' : payload ? 'Reintentar cambios' : 'Guardar cambios'}
          </button>
        )}
        {!!payload && !busy && !conflict && (
          <p>No se confirmo el resultado. Reintenta sin cambiar los datos.</p>
        )}
      </form>
    </Modal>
  )
}
