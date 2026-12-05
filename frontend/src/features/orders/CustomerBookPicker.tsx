import { useEffect, useRef, useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { api } from '../../lib/api'
import { ErrorNotice, Field } from '../../components/ui'
import { useDebounce } from '../catalog/catalog-ui'
import type { CatalogPage } from '../catalog/types'

export type BookCustomer = { id: number; name: string; revision: number }

export function CustomerBookPicker({
  branchId,
  initial = null,
  disabled = false,
  onChange,
}: {
  branchId: number | null
  initial?: BookCustomer | null
  disabled?: boolean
  onChange?: (customer: BookCustomer | null) => void
}) {
  const root = useRef<HTMLDivElement>(null)
  const [selected, setSelected] = useState<BookCustomer | null>(initial)
  const selectedRef = useRef(selected)
  selectedRef.current = selected
  const [search, setSearch] = useState('')
  const text = useDebounce(search)
  const q = useQuery({
    queryKey: ['order-customer-book', branchId, text],
    enabled: !!branchId && !disabled && text.trim().length >= 2,
    queryFn: ({ signal }) =>
      api<CatalogPage<BookCustomer & { phone: string }>>(
        `customers?branch_id=${branchId}&search=${encodeURIComponent(text)}`,
        { signal },
      ),
    refetchOnWindowFocus: false,
    refetchOnReconnect: false,
  })
  useEffect(() => {
    const form = root.current?.closest('form')
    const name = form?.elements.namedItem('customer_name') as HTMLInputElement | null
    if (name) {
      name.readOnly = !!selected
      if (selected) name.value = selected.name
    }
  }, [selected])
  useEffect(() => {
    const form = root.current?.closest('form')
    const reset = () => {
      setSelected(null)
      setSearch('')
    }
    form?.addEventListener('reset', reset)
    return () => {
      form?.removeEventListener('reset', reset)
      const name = form?.elements.namedItem('customer_name') as HTMLInputElement | null
      if (name) {
        name.readOnly = false
        if (selectedRef.current && name.value === selectedRef.current.name) name.value = ''
      }
    }
  }, [])
  return (
    <div ref={root} className="delivery-address-options" aria-label="Cliente de la libreta">
      <small>
        Selecciona un cliente para vincular su historial y puntos. Un nombre libre no vincula la
        libreta.
      </small>
      {selected ? (
        <>
          <strong>Vinculado: {selected.name}</strong>
          <button
            type="button"
            disabled={disabled}
            onClick={() => {
              setSelected(null)
              setSearch('')
              onChange?.(null)
            }}
          >
            Usar nombre libre
          </button>
        </>
      ) : (
        <>
          <Field label="Buscar cliente en libreta">
            <input
              value={search}
              maxLength={100}
              disabled={disabled}
              placeholder="Nombre o teléfono · mínimo 2 caracteres"
              onChange={(e) => setSearch(e.target.value)}
            />
          </Field>
          <ErrorNotice error={q.error} />
          {text.trim().length >= 2 && q.data && !q.error && (
            <>
              <small>Hasta 20 coincidencias de esta sucursal; afina la búsqueda.</small>
              {q.data.data.map((c) => (
                <button
                  type="button"
                  key={c.id}
                  disabled={disabled}
                  onClick={() => {
                    const chosen = { id: c.id, revision: c.revision, name: c.name }
                    setSelected(chosen)
                    setSearch('')
                    onChange?.(chosen)
                  }}
                >
                  {c.name} · {c.phone}
                </button>
              ))}
              {q.data.data.length === 0 && <small>Sin clientes activos con esa búsqueda.</small>}
            </>
          )}
        </>
      )}
      <input type="hidden" name="book_customer_id" value={selected?.id ?? ''} />
      <input type="hidden" name="book_customer_revision" value={selected?.revision ?? ''} />
    </div>
  )
}
