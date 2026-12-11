import { useEffect, useState } from 'react'
import { ErrorNotice, Field, Modal } from '../../components/ui'
import { ApiError } from '../../lib/api'
import { cloudApi } from './cloud-api'
import type { Plan } from './CloudPlans'
export function CloudPlanState({
  plan,
  onClose,
  onSaved,
}: {
  plan: Plan
  onClose: () => void
  onSaved: () => void
}) {
  const [context] = useState(plan)
  const [state, setState] = useState(plan.conditions.state === 'active' ? 'inactive' : 'active')
  const [visible, setVisible] = useState(false)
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
      await cloudApi(`plans/${context.id}/state`, { method: 'POST', body: data })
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
      title="Estado comercial del plan"
      onClose={onClose}
      locked={busy || (!!payload && !conflict)}
    >
      <p>
        {context.conditions.name}. Cada cambio conserva sus condiciones anteriores. Archivar es
        definitivo; no elimina la historia. La visibilidad se utilizara en la pagina comercial
        cuando este disponible.
      </p>
      <ErrorNotice error={error} />
      <form
        onSubmit={(e) => {
          e.preventDefault()
          if (busy || conflict) return
          void save(
            payload ?? {
              operation_id: crypto.randomUUID(),
              revision: context.revision,
              state,
              visible: state === 'active' && visible,
              reason: new FormData(e.currentTarget).get('reason'),
              confirmed: true,
            },
          )
        }}
      >
        <fieldset className="cloud-company-create-fields" disabled={busy || !!payload}>
          <Field label="Estado del plan">
            <select
              value={state}
              onChange={(e) => {
                setState(e.target.value)
                setVisible(false)
              }}
            >
              <option value="active">Activo</option>
              {context.conditions.state !== 'draft' && <option value="inactive">Inactivo</option>}
              <option value="archived">Archivado</option>
            </select>
          </Field>
          {state === 'active' && (
            <label>
              <input
                type="checkbox"
                checked={visible}
                onChange={(e) => setVisible(e.target.checked)}
              />{' '}
              Visible en el catalogo comercial
            </label>
          )}
          <Field label="Motivo del cambio">
            <input name="reason" required maxLength={500} />
          </Field>
          <label>
            <input type="checkbox" required /> Confirmo el estado y visibilidad seleccionados.
          </label>
        </fieldset>
        {conflict ? (
          <button className="cloud-action" type="button" onClick={onSaved}>
            Cerrar y actualizar planes
          </button>
        ) : (
          <button className="cloud-action" disabled={busy}>
            {busy ? 'Guardando...' : payload ? 'Reintentar estado' : 'Confirmar estado del plan'}
          </button>
        )}
        {!!payload && !busy && !conflict && (
          <p>Resultado sin confirmar. Reintenta sin cambiar los datos.</p>
        )}
      </form>
    </Modal>
  )
}
