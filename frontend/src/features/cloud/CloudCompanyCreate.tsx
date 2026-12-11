import { useEffect, useState } from 'react'
import { ErrorNotice, Field, Modal } from '../../components/ui'
import { ApiError } from '../../lib/api'
import { cloudApi } from './cloud-api'

export function CloudCompanyCreate({
  onClose,
  onCreated,
}: {
  onClose: () => void
  onCreated: (id: number) => void
}) {
  const [busy, setBusy] = useState(false)
  const [payload, setPayload] = useState<Record<string, unknown> | null>(null)
  const [error, setError] = useState<unknown>(null)
  useEffect(() => {
    if (!payload) return
    const warn = (e: BeforeUnloadEvent) => {
      e.preventDefault()
      e.returnValue = ''
    }
    window.addEventListener('beforeunload', warn)
    return () => window.removeEventListener('beforeunload', warn)
  }, [payload])
  async function submit(data: Record<string, unknown>) {
    setPayload(data)
    setBusy(true)
    setError(null)
    try {
      const result = await cloudApi<{ data: { id: number } }>('companies', {
        method: 'POST',
        body: data,
      })
      setPayload(null)
      onCreated(result.data.id)
    } catch (e) {
      setError(e)
      if (e instanceof ApiError && [401, 403, 419, 422].includes(e.status)) setPayload(null)
    } finally {
      setBusy(false)
    }
  }
  return (
    <Modal title="Nueva empresa" locked={busy || !!payload} onClose={onClose}>
      <p>
        Se creara un restaurante independiente con una sucursal y su propietario. No se asignara un
        plan ni se realizara un cobro.
      </p>
      <ErrorNotice error={error} />
      <form
        onSubmit={(e) => {
          e.preventDefault()
          if (busy) return
          const values = Object.fromEntries(new FormData(e.currentTarget))
          void submit(payload ?? { ...values, confirmed: true, operation_id: crypto.randomUUID() })
        }}
      >
        <fieldset disabled={busy || !!payload} className="cloud-company-create-fields">
          <Field label="Nombre de empresa">
            <input name="company_name" required maxLength={120} />
          </Field>
          <Field label="Tipo de negocio">
            <select name="business_type">
              <option value="restaurant">Restaurante</option>
              <option value="pizzeria">Pizzeria</option>
              <option value="cafe">Cafe</option>
              <option value="fast_food">Comida rapida</option>
              <option value="bar">Bar</option>
              <option value="bakery">Panaderia</option>
              <option value="other">Otro</option>
            </select>
          </Field>
          <Field label="Moneda inicial">
            <select name="currency" defaultValue="COP">
              <option value="COP">COP</option>
              <option value="USD">USD</option>
              <option value="EUR">EUR</option>
            </select>
          </Field>
          <Field label="Zona horaria inicial">
            <input name="timezone" required defaultValue="America/Bogota" maxLength={64} />
          </Field>
          <Field label="Idioma inicial">
            <select name="locale">
              <option value="es-CO">Espanol (Colombia)</option>
            </select>
          </Field>
          <Field label="Primera sucursal">
            <input name="branch_name" required maxLength={100} />
          </Field>
          <Field label="Nombre del propietario">
            <input name="name" required maxLength={100} autoComplete="off" />
          </Field>
          <Field label="Correo del propietario">
            <input name="email" type="email" required maxLength={190} autoComplete="off" />
          </Field>
          <Field label="Contrasena inicial">
            <input
              name="password"
              type="password"
              required
              minLength={12}
              maxLength={72}
              autoComplete="new-password"
            />
          </Field>
          <Field label="Repetir contrasena inicial">
            <input
              name="password_confirmation"
              type="password"
              required
              minLength={12}
              maxLength={72}
              autoComplete="new-password"
            />
          </Field>
          <p>
            Minimo 12 caracteres con mayusculas, minusculas y numeros. Comunica las credenciales al
            propietario por un canal seguro.
          </p>
          <Field label="Motivo del alta">
            <input name="reason" required maxLength={500} />
          </Field>
          <label>
            <input type="checkbox" required /> Confirmo el alta de esta empresa y su propietario.
          </label>
        </fieldset>
        {!!payload && !busy && (
          <p>No se confirmo el resultado. Reintenta la misma operacion sin cambiar sus datos.</p>
        )}
        <button className="cloud-action" disabled={busy} type="submit">
          {busy ? 'Creando empresa...' : payload ? 'Reintentar alta' : 'Crear empresa'}
        </button>
      </form>
    </Modal>
  )
}
