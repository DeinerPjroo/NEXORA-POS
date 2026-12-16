import { useState, type ReactNode } from 'react'
import { createPortal } from 'react-dom'
import { Modal } from './ui'
import { useSession } from '../features/auth/SessionProvider'
import '../features/orders/order-print.css'
import './report-print.css'

export function ReportPrintPreview({
  children,
  onClose,
}: {
  children: ReactNode
  onClose: () => void
}) {
  const { session, screenBlocked } = useSession()
  if (!session || screenBlocked) return null
  return <ReportPrintSurface onClose={onClose}>{children}</ReportPrintSurface>
}

export function ReportPrintSurface({
  children,
  onClose,
}: {
  children: ReactNode
  onClose: () => void
}) {
  const [error, setError] = useState('')
  return (
    <>
      <Modal
        title="Vista para imprimir o guardar PDF"
        className="modal report-print-modal"
        onClose={onClose}
      >
        <p>
          Formato A4 horizontal. En el diálogo del navegador selecciona «Guardar como PDF» o tu
          impresora. Abrirlo no confirma una impresión física.
        </p>
        <div className="form-actions">
          <button
            type="button"
            className="button-primary"
            onClick={() => {
              try {
                window.print()
              } catch {
                setError('No se pudo abrir la impresión del navegador.')
              }
            }}
          >
            Imprimir / guardar PDF
          </button>
          <button type="button" onClick={onClose}>
            Cerrar vista
          </button>
        </div>
        {error && <p role="alert">{error}</p>}
        <div className="report-print-preview">{children}</div>
      </Modal>
      {createPortal(
        <div className="operational-print-root report-print-root">
          <style media="print">{'@page { size: A4 landscape; margin: 10mm; }'}</style>
          {children}
        </div>,
        document.body,
      )}
    </>
  )
}
