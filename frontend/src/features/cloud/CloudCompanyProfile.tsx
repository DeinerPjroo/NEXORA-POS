import { useEffect, useState } from 'react'
import { ErrorNotice, Field, Modal } from '../../components/ui'
import { ApiError } from '../../lib/api'
import { cloudApi } from './cloud-api'

export const profileFields = {
  legal_name: 'Razon social',
  tax_id_type: 'Tipo de identificacion',
  tax_identifier: 'Identificacion tributaria',
  contact_name: 'Contacto comercial',
  contact_email: 'Correo de contacto',
  contact_phone: 'Telefono de contacto',
  address: 'Direccion comercial',
  city: 'Ciudad',
} as const
export type CompanyProfile = Record<keyof typeof profileFields, string | null> & {
  revision: number
  primary_admin_id: number | null
}
export function CloudCompanyProfile({
  company,
  onClose,
  onSaved,
}: {
  company: {
    id: number
    profile: CompanyProfile
    owners: { id: number; name: string; is_active: boolean }[]
  }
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
      await cloudApi(`companies/${context.id}/profile`, { method: 'PUT', body: data })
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
      title="Perfil comercial"
      className="modal cloud-profile-modal"
      onClose={onClose}
      locked={busy || (!!payload && !conflict)}
    >
      <p>
        Datos declarados para la relacion comercial con Nexora. No verifican identidad tributaria ni
        modifican ventas, comprobantes o credenciales.
      </p>
      <ErrorNotice error={error} />
      <form
        onSubmit={(e) => {
          e.preventDefault()
          if (busy || conflict) return
          void save(
            payload ?? {
              ...Object.fromEntries(new FormData(e.currentTarget)),
              revision: context.profile.revision,
              primary_admin_id: new FormData(e.currentTarget).get('primary_admin_id')
                ? Number(new FormData(e.currentTarget).get('primary_admin_id'))
                : null,
              operation_id: crypto.randomUUID(),
              confirmed: true,
            },
          )
        }}
      >
        <fieldset disabled={busy || !!payload} className="cloud-company-create-fields">
          {Object.entries(profileFields).map(([key, label]) => (
            <Field key={key} label={label}>
              <input
                name={key}
                defaultValue={context.profile[key as keyof typeof profileFields] ?? ''}
                type={key === 'contact_email' ? 'email' : 'text'}
                maxLength={
                  key === 'address'
                    ? 255
                    : key === 'legal_name' || key === 'contact_email'
                      ? 190
                      : key === 'tax_id_type' || key === 'contact_phone'
                        ? 30
                        : key === 'tax_identifier'
                          ? 50
                          : 100
                }
              />
            </Field>
          ))}
          <Field label="Administrador principal">
            <select name="primary_admin_id" defaultValue={context.profile.primary_admin_id ?? ''}>
              <option value="">Sin designacion</option>
              {context.owners
                .filter((o) => o.is_active)
                .map((o) => (
                  <option key={o.id} value={o.id}>
                    {o.name}
                  </option>
                ))}
              {context.profile.primary_admin_id &&
                !context.owners.some(
                  (o) => o.id === context.profile.primary_admin_id && o.is_active,
                ) && (
                  <option value={context.profile.primary_admin_id}>
                    Designacion anterior no disponible: selecciona otra o retira la designacion
                  </option>
                )}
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
