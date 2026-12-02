import { useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { api } from '../../lib/api'
import { ErrorNotice, Field, Modal, PageTitle } from '../../components/ui'
import { Pagination, useDebounce } from '../catalog/catalog-ui'
import type { CatalogPage } from '../catalog/types'
import { useCan } from '../auth/SessionProvider'
import { useOperation } from '../operations/useOperation'
import { OperationNotice } from '../operations/OperationNotice'

type Supplier = {
  id: number
  revision: number
  code: string
  name: string
  tax_id: string | null
  contact_name: string | null
  email: string | null
  phone: string | null
  address: string | null
  notes: string | null
  is_active: boolean
}
export function SuppliersPage() {
  const can = useCan()
  const [search, setSearch] = useState('')
  const term = useDebounce(search)
  const [status, setStatus] = useState('all')
  const [page, setPage] = useState(1)
  const [editing, setEditing] = useState<{ supplier?: Supplier } | null>(null)
  const q = useQuery({
    queryKey: ['suppliers', term, status, page],
    queryFn: ({ signal }) =>
      api<CatalogPage<Supplier>>(
        `suppliers?search=${encodeURIComponent(term)}&status=${status}&page=${page}`,
        { signal },
      ),
  })
  return (
    <>
      <PageTitle
        eyebrow="NEXORA ADMIN · COMPRAS"
        title="Proveedores"
        description="Directorio de la empresa. Registrar o editar un proveedor no crea compras, deuda ni movimientos de inventario."
        action={
          can('suppliers.manage') ? (
            <button className="button primary" onClick={() => setEditing({})}>
              Nuevo proveedor
            </button>
          ) : undefined
        }
      />
      <div className="catalog-toolbar">
        <input
          aria-label="Buscar proveedores"
          placeholder="Nombre, código o identificación"
          value={search}
          onChange={(e) => {
            setSearch(e.target.value)
            setPage(1)
          }}
        />
        <select
          aria-label="Estado del proveedor"
          value={status}
          onChange={(e) => {
            setStatus(e.target.value)
            setPage(1)
          }}
        >
          <option value="all">Todos los estados</option>
          <option value="active">Activos</option>
          <option value="inactive">Inactivos</option>
        </select>
        <button disabled={q.isFetching} onClick={() => void q.refetch()}>
          Actualizar
        </button>
      </div>
      <ErrorNotice error={q.error} />
      <div className="table-scroll">
        <table>
          <thead>
            <tr>
              <th>Código</th>
              <th>Proveedor</th>
              <th>Identificación</th>
              <th>Contacto</th>
              <th>Estado</th>
              <th>Acciones</th>
            </tr>
          </thead>
          <tbody>
            {q.data?.data.map((s) => (
              <tr key={s.id}>
                <td>{s.code}</td>
                <td>
                  <strong>{s.name}</strong>
                </td>
                <td>{s.tax_id ?? 'Sin registrar'}</td>
                <td>
                  {s.contact_name ?? 'Sin contacto'}
                  <br />
                  {s.phone ?? s.email ?? ''}
                </td>
                <td>{s.is_active ? 'Activo' : 'Inactivo'}</td>
                <td>
                  <button onClick={() => setEditing({ supplier: s })}>
                    {can('suppliers.manage') ? 'Editar proveedor' : 'Consultar proveedor'}
                  </button>
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
      {q.isPending && <p role="status">Cargando proveedores…</p>}
      {q.data && !q.data.data.length && <p>Sin proveedores para estos filtros.</p>}
      {q.data && <Pagination meta={q.data.meta} pending={q.isFetching} onPage={setPage} />}
      {editing && (
        <SupplierEditor
          supplier={editing.supplier}
          editable={can('suppliers.manage')}
          onClose={() => setEditing(null)}
        />
      )}
    </>
  )
}
function SupplierEditor({
  supplier,
  editable,
  onClose,
}: {
  supplier?: Supplier
  editable: boolean
  onClose: () => void
}) {
  const [form, setForm] = useState({
    code: supplier?.code ?? '',
    name: supplier?.name ?? '',
    tax_id: supplier?.tax_id ?? '',
    contact_name: supplier?.contact_name ?? '',
    email: supplier?.email ?? '',
    phone: supplier?.phone ?? '',
    address: supplier?.address ?? '',
    notes: supplier?.notes ?? '',
    is_active: supplier?.is_active ?? true,
  })
  const [reason, setReason] = useState('')
  const client = useQueryClient()
  const operation = useOperation(
    `suppliers${supplier ? `/${supplier.id}` : ''}`,
    async () => {
      onClose()
      await client.invalidateQueries({ queryKey: ['suppliers'] })
    },
    supplier ? 'PUT' : 'POST',
  )
  const fields = [
    ['code', 'Código', 40],
    ['name', 'Nombre del proveedor', 160],
    ['tax_id', 'Identificación tributaria (opcional)', 40],
    ['contact_name', 'Persona de contacto', 120],
    ['email', 'Correo electrónico', 254],
    ['phone', 'Teléfono', 40],
    ['address', 'Dirección', 300],
  ] as const
  return (
    <Modal
      title={supplier ? `${editable ? 'Editar' : 'Consultar'} proveedor` : 'Nuevo proveedor'}
      onClose={onClose}
      locked={operation.locked}
    >
      <ErrorNotice error={operation.error} />
      <OperationNotice uncertain={operation.uncertain} />
      <form
        onSubmit={(e) => {
          e.preventDefault()
          if (editable)
            operation.send({
              ...form,
              tax_id: form.tax_id || null,
              contact_name: form.contact_name || null,
              email: form.email || null,
              phone: form.phone || null,
              address: form.address || null,
              notes: form.notes || null,
              revision: supplier?.revision ?? 0,
              reason,
            })
        }}
      >
        <fieldset className="form-stack" disabled={operation.locked || !editable}>
          <div className="form-grid">
            {fields.map(([key, label, max]) => (
              <Field label={label} key={key}>
                <input
                  required={key === 'code' || key === 'name'}
                  maxLength={max}
                  type={key === 'email' ? 'email' : 'text'}
                  value={form[key]}
                  onChange={(e) =>
                    setForm({
                      ...form,
                      [key]: key === 'code' ? e.target.value.toUpperCase() : e.target.value,
                    })
                  }
                />
              </Field>
            ))}
          </div>
          <Field label="Notas internas">
            <textarea
              maxLength={1000}
              rows={2}
              value={form.notes}
              onChange={(e) => setForm({ ...form, notes: e.target.value })}
            />
          </Field>
          <label>
            <input
              type="checkbox"
              checked={form.is_active}
              onChange={(e) => setForm({ ...form, is_active: e.target.checked })}
            />
            Proveedor activo
          </label>
          {editable && (
            <Field label="Motivo del registro o cambio">
              <textarea
                required
                minLength={3}
                maxLength={250}
                rows={2}
                value={reason}
                onChange={(e) => setReason(e.target.value)}
              />
            </Field>
          )}
        </fieldset>
        <div className="form-actions">
          <button type="button" disabled={operation.locked} onClick={onClose}>
            Volver
          </button>
          {editable && (
            <button className="button primary" disabled={operation.isPending}>
              {operation.uncertain ? 'Reintentar exactamente' : 'Guardar proveedor'}
            </button>
          )}
        </div>
      </form>
    </Modal>
  )
}
