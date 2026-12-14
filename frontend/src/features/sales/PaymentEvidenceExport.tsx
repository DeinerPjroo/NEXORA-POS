import { useEffect, useRef, useState, type FormEvent } from 'react'
import { createPortal } from 'react-dom'
import { api } from '../../lib/api'
import { ErrorNotice, Field, Modal } from '../../components/ui'
import { useCan, useSession } from '../auth/SessionProvider'

export function PaymentEvidenceExport({ evidenceId }: { evidenceId: number }) {
  const can = useCan()
  const { screenBlocked } = useSession()
  const [open, setOpen] = useState(false)
  const [password, setPassword] = useState('')
  const [reason, setReason] = useState('')
  const [pending, setPending] = useState(false)
  const [error, setError] = useState<unknown>(null)
  const request = useRef<AbortController | null>(null)
  const allowed =
    can('payments.evidence.view') && can('payments.reports.view') && can('payments.reports.export')
  function close() {
    request.current?.abort()
    setOpen(false)
    setPassword('')
    setReason('')
    setError(null)
    setPending(false)
  }
  useEffect(() => {
    if (screenBlocked || !allowed) close()
    return () => request.current?.abort()
  }, [screenBlocked, allowed])
  if (!allowed || screenBlocked) return null
  async function send(event: FormEvent) {
    event.preventDefault()
    if (pending) return
    const controller = new AbortController()
    request.current = controller
    setPending(true)
    setError(null)
    try {
      const result = await api<{ data: { archive_base64: string; file_name: string } }>(
        'payment-evidence/export',
        {
          method: 'POST',
          signal: controller.signal,
          body: { evidence_ids: [evidenceId], password, reason },
        },
      )
      if (controller.signal.aborted) return
      const bytes = Uint8Array.from(atob(result.data.archive_base64), (char) => char.charCodeAt(0))
      const url = URL.createObjectURL(new Blob([bytes], { type: 'application/zip' }))
      const anchor = document.createElement('a')
      anchor.href = url
      anchor.download = result.data.file_name
      anchor.click()
      setTimeout(() => URL.revokeObjectURL(url), 1000)
      close()
    } catch (failure) {
      if (!controller.signal.aborted) setError(failure)
    } finally {
      if (!controller.signal.aborted) setPending(false)
    }
  }
  return (
    <>
      <button className="text-button" type="button" onClick={() => setOpen(true)}>
        Exportar comprobante cifrado
      </button>
      {open &&
        createPortal(
          <Modal title="Copia privada del comprobante" onClose={close}>
            <form className="form-stack" onSubmit={send}>
              <p>
                Se descarga un ZIP cifrado con AES-256. Conserva la clave en un lugar seguro; Nexora
                no la guarda. El original permanece disponible y no se elimina automaticamente.
              </p>
              <Field label="Clave del archivo (minimo 32 caracteres)">
                <input
                  type="password"
                  autoComplete="new-password"
                  minLength={32}
                  maxLength={256}
                  required
                  value={password}
                  onChange={(event) => setPassword(event.target.value)}
                  disabled={pending}
                />
              </Field>
              <Field label="Motivo de la copia">
                <input
                  minLength={3}
                  maxLength={500}
                  required
                  value={reason}
                  onChange={(event) => setReason(event.target.value)}
                  disabled={pending}
                />
              </Field>
              <ErrorNotice error={error} />
              <div className="form-actions">
                <button type="button" onClick={close}>
                  Cancelar
                </button>
                <button className="button primary" disabled={pending}>
                  {pending ? 'Preparando copia...' : 'Descargar ZIP cifrado'}
                </button>
              </div>
            </form>
          </Modal>,
          document.body,
        )}
    </>
  )
}
