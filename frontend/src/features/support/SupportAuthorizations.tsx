import { useEffect, useState, type FormEvent } from 'react'
import { useQuery } from '@tanstack/react-query'
import { ErrorNotice, Field, Modal } from '../../components/ui'
import { api, ApiError } from '../../lib/api'
import { randomUuid } from '../../lib/uuid'
import { cloudApi } from '../cloud/cloud-api'

type Grant = {
  id: number
  cloud_user_id: number
  effective: boolean
  expires_at: string
  revoked_at: string | null
}
type Diagnostic = {
  counts: { dining_rooms: number; dining_tables: number; kitchen_stations: number }
  checked_at: string
}

export function SupportAuthorizations({
  ticket,
  cloud,
  cloudUserId,
  canAuthorize,
  canManage,
  scope,
  onBusy,
  onDone,
}: {
  ticket: { id: number; revision: number; status: string; assigned_name?: string }
  cloud: boolean
  cloudUserId?: number
  canAuthorize: boolean
  canManage: boolean
  scope: string
  onBusy: (busy: boolean) => void
  onDone: () => void
}) {
  const [dialog, setDialog] = useState<{ revision: number; grant?: number } | null>(null)
  const [pending, setPending] = useState(false)
  const [payload, setPayload] = useState<Record<string, unknown> | null>(null)
  const [error, setError] = useState<unknown>(null)
  const [diagnostic, setDiagnostic] = useState<{ grant: number; data: Diagnostic } | null>(null)
  const [now, setNow] = useState(Date.now())
  const request = cloud ? cloudApi : api
  const path = `support/tickets/${ticket.id}/authorizations`
  const grants = useQuery({
    queryKey: ['support-authorizations', cloud, scope, ticket.id, ticket.revision],
    queryFn: ({ signal }) => request<{ data: Grant[] }>(path, { signal }),
    refetchInterval: dialog ? false : 5000,
  })
  useEffect(() => {
    const timer = setInterval(() => setNow(Date.now()), 1000)
    return () => clearInterval(timer)
  }, [])
  useEffect(() => {
    onBusy(dialog !== null)
    return () => onBusy(false)
  }, [dialog, onBusy])
  const active = grants.data?.data.find((g) => g.effective && Date.parse(g.expires_at) > now)
  const unreleased = grants.data?.data.find((g) => !g.revoked_at && Date.parse(g.expires_at) > now)
  function close() {
    setDialog(null)
    setPayload(null)
    setError(null)
  }
  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    if (!dialog) return
    const form = new FormData(event.currentTarget)
    const dto = payload ?? {
      idempotency_key: randomUuid(),
      revision: dialog.revision,
      reason: String(form.get('reason')),
      ...(dialog.grant
        ? { kind: 'revoke', grant_id: dialog.grant }
        : { kind: 'grant', minutes: Number(form.get('minutes')) }),
    }
    setPayload(dto)
    setPending(true)
    setError(null)
    try {
      await api(path, { method: 'POST', body: dto })
      close()
      setDiagnostic(null)
      onDone()
      void grants.refetch()
    } catch (err) {
      setError(err)
      if (err instanceof ApiError && [401, 403, 404, 409, 419, 422, 429].includes(err.status))
        setPayload(null)
    } finally {
      setPending(false)
    }
  }
  async function inspect(grant: number) {
    setDiagnostic(null)
    setPending(true)
    setError(null)
    try {
      const result = await cloudApi<{ data: Diagnostic }>(`${path}/${grant}/diagnostics`)
      setDiagnostic({ grant, data: result.data })
    } catch (err) {
      setError(err)
    } finally {
      setPending(false)
    }
  }
  return (
    <section className="panel" aria-label="Autorizacion tecnica temporal">
      <h3>Diagnostico tecnico temporal</h3>
      <p>
        Solo consulta cantidades de salones, mesas y estaciones de cocina de esta sucursal. No
        permite operar el restaurante.
      </p>
      {grants.error && <ErrorNotice error={grants.error} />}
      {error != null && !dialog && <ErrorNotice error={error} />}
      {active ? (
        <p>
          Autorizado hasta {new Date(active.expires_at).toLocaleTimeString('es-CO')} · Tecnico:{' '}
          {ticket.assigned_name}
        </p>
      ) : (
        <p>Sin autorizacion vigente.</p>
      )}
      {!cloud && canAuthorize && !grants.error && grants.data && (
        <div className="operation-toolbar">
          {unreleased ? (
            <button onClick={() => setDialog({ revision: ticket.revision, grant: unreleased.id })}>
              Revocar autorizacion
            </button>
          ) : (
            <button
              disabled={!ticket.assigned_name || ['resolved', 'closed'].includes(ticket.status)}
              onClick={() => setDialog({ revision: ticket.revision })}
            >
              Autorizar diagnostico
            </button>
          )}
        </div>
      )}
      {cloud && canManage && active && active.cloud_user_id === cloudUserId && !grants.error && (
        <button disabled={pending} onClick={() => void inspect(active.id)}>
          Consultar diagnostico autorizado
        </button>
      )}
      {diagnostic && active?.id === diagnostic.grant && !grants.error && cloud && canManage && (
        <div aria-label="Resumen tecnico autorizado">
          <p>
            Salones: {diagnostic.data.counts.dining_rooms} · Mesas:{' '}
            {diagnostic.data.counts.dining_tables} · Estaciones:{' '}
            {diagnostic.data.counts.kitchen_stations}
          </p>
          <small>Consultado: {new Date(diagnostic.data.checked_at).toLocaleString('es-CO')}</small>
        </div>
      )}
      {dialog && (
        <Modal
          title={dialog.grant ? 'Revocar diagnostico temporal' : 'Autorizar diagnostico temporal'}
          locked={!!payload}
          onClose={close}
        >
          <form onSubmit={submit}>
            <p>
              Tecnico asignado: {ticket.assigned_name}. Alcance: cantidades de salones, mesas y
              estaciones de cocina de esta sucursal. Puedes revocarlo en cualquier momento.
            </p>
            {error != null && <ErrorNotice error={error} />}
            <fieldset disabled={pending || !!payload}>
              {!dialog.grant && (
                <Field label="Vigencia del diagnostico">
                  <select name="minutes" defaultValue="15">
                    <option value="15">15 minutos</option>
                    <option value="30">30 minutos</option>
                    <option value="60">60 minutos</option>
                  </select>
                </Field>
              )}
              <Field label="Motivo de autorizacion">
                <textarea name="reason" minLength={5} maxLength={250} required rows={3} />
              </Field>
            </fieldset>
            {payload && (
              <p>
                Conserva esta solicitud y reintenta los mismos datos hasta confirmar el resultado.
              </p>
            )}
            <div className="operation-toolbar">
              <button type="button" disabled={!!payload} onClick={close}>
                Volver
              </button>
              <button disabled={pending}>
                {payload
                  ? 'Reintentar autorizacion'
                  : dialog.grant
                    ? 'Confirmar revocacion'
                    : 'Confirmar autorizacion'}
              </button>
            </div>
          </form>
        </Modal>
      )}
    </section>
  )
}
