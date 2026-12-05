import { useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { api } from '../../lib/api'
import { ErrorNotice, Field, Modal, PageTitle } from '../../components/ui'
import { Pagination } from '../catalog/catalog-ui'
import type { CatalogPage } from '../catalog/types'
import { useCan } from '../auth/SessionProvider'
import { useOperation } from '../operations/useOperation'
import { OperationNotice } from '../operations/OperationNotice'
import type { DeliveryContact } from '../orders/DeliveryCustomerFields'
import { CustomerAddressEditor } from './CustomerAddressEditor'
import { CustomerPoints } from './CustomerPoints'
import {
  CustomerMemberships,
  MembershipEditor,
  type MembershipContext,
} from './CustomerMemberships'

export type Customer = {
  id: number
  branch_id: number
  revision: number
  name: string
  phone: string
  is_active: boolean
  addresses: (DeliveryContact & {
    id: number
    revision: number
    label: string
    is_active: boolean
  })[]
}

export function CustomersPage() {
  const can = useCan()
  const [branch, setBranch] = useState<number | null>(null)
  const [search, setSearch] = useState('')
  const [status, setStatus] = useState('active')
  const [page, setPage] = useState(1)
  const [editing, setEditing] = useState<{ branch: number; customer: Customer | null } | null>(null)
  const [detail, setDetail] = useState<number | null>(null)
  const context = useQuery({
    queryKey: ['customers-context'],
    queryFn: () =>
      api<{ branches: { id: number; name: string; is_active: boolean }[]; timezone: string }>(
        'customers/context',
      ),
    enabled: !editing,
  })
  const selected = branch ?? context.data?.branches[0]?.id ?? null
  const q = useQuery({
    queryKey: ['admin-customers', selected, search, status, page],
    enabled: !!selected && !editing,
    queryFn: ({ signal }) =>
      api<CatalogPage<Customer>>(
        `customers?${new URLSearchParams({ branch_id: String(selected), search, status, page: String(page) })}`,
        { signal },
      ),
    refetchOnWindowFocus: false,
    refetchOnReconnect: false,
  })
  return (
    <>
      <PageTitle
        eyebrow="Nexora Admin"
        title="Clientes"
        description="Libreta por sucursal, datos de contacto e historial de pedidos vinculados."
        action={
          can('customers.manage') &&
          selected &&
          context.data?.branches.find((b) => b.id === selected)?.is_active ? (
            <button
              className="button-primary"
              onClick={() => setEditing({ branch: selected, customer: null })}
            >
              Nuevo cliente
            </button>
          ) : undefined
        }
      />
      <ErrorNotice error={context.error} />
      <section className="panel">
        <div className="catalog-toolbar">
          <Field label="Sucursal de clientes">
            <select
              value={selected ?? ''}
              disabled={!!editing}
              onChange={(e) => {
                setBranch(Number(e.target.value))
                setPage(1)
                setDetail(null)
              }}
            >
              {context.data?.branches.map((b) => (
                <option key={b.id} value={b.id}>
                  {b.name}
                  {!b.is_active ? ' · Inactiva' : ''}
                </option>
              ))}
            </select>
          </Field>
          <Field label="Buscar cliente">
            <input
              maxLength={100}
              value={search}
              onChange={(e) => {
                setSearch(e.target.value)
                setPage(1)
              }}
              placeholder="Nombre o teléfono"
            />
          </Field>
          <Field label="Estado de clientes">
            <select
              value={status}
              onChange={(e) => {
                setStatus(e.target.value)
                setPage(1)
              }}
            >
              <option value="active">Activos</option>
              <option value="inactive">Archivados</option>
              <option value="all">Todos</option>
            </select>
          </Field>
        </div>
        <ErrorNotice error={q.error} />
        {q.isPending && selected && <p>Cargando clientes…</p>}
        {q.data && !q.error && (
          <>
            <div className="table-scroll">
              <table aria-label="Libreta de clientes">
                <thead>
                  <tr>
                    <th>Cliente</th>
                    <th>Teléfono</th>
                    <th>Estado</th>
                    <th>Acciones</th>
                  </tr>
                </thead>
                <tbody>
                  {q.data.data.map((c) => (
                    <tr key={c.id}>
                      <td>
                        <strong>{c.name}</strong>
                      </td>
                      <td>{c.phone}</td>
                      <td>{c.is_active ? 'Activo' : 'Archivado'}</td>
                      <td>
                        <button onClick={() => setDetail(c.id)}>Consultar</button>
                        {can('customers.manage') && (
                          <button onClick={() => setEditing({ branch: c.branch_id, customer: c })}>
                            Editar
                          </button>
                        )}
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
            {q.data.data.length === 0 && <p>No hay clientes con estos filtros.</p>}
            <Pagination meta={q.data.meta} onPage={setPage} pending={q.isFetching} />
          </>
        )}
      </section>
      {editing && <CustomerEditor {...editing} onClose={() => setEditing(null)} />}
      {detail && context.data && (
        <CustomerDetail
          id={detail}
          timezone={context.data.timezone}
          onClose={() => setDetail(null)}
        />
      )}
    </>
  )
}

function CustomerEditor({
  branch,
  customer,
  onClose,
}: {
  branch: number
  customer: Customer | null
  onClose: () => void
}) {
  const cache = useQueryClient()
  const [name, setName] = useState(customer?.name ?? '')
  const [phone, setPhone] = useState(customer?.phone ?? '')
  const [active, setActive] = useState(customer?.is_active ?? true)
  const op = useOperation<Customer>(
    customer ? `customers/${customer.id}` : 'customers',
    async () => {
      await cache.invalidateQueries({ queryKey: ['admin-customers'] })
      await cache.invalidateQueries({ queryKey: ['customer-detail'] })
      onClose()
    },
    customer ? 'PUT' : 'POST',
  )
  return (
    <Modal
      title={customer ? 'Editar cliente' : 'Nuevo cliente'}
      onClose={onClose}
      locked={op.locked}
    >
      <ErrorNotice error={op.error} />
      <OperationNotice uncertain={op.uncertain} />
      <form
        className="form-stack"
        onSubmit={(e) => {
          e.preventDefault()
          op.send({
            ...(customer ? { revision: customer.revision } : { branch_id: branch }),
            name,
            phone,
            is_active: active,
          })
        }}
      >
        <fieldset className="form-stack" disabled={op.locked}>
          <Field label="Nombre del cliente">
            <input
              required
              maxLength={100}
              value={name}
              onChange={(e) => setName(e.target.value)}
            />
          </Field>
          <Field label="Teléfono del cliente">
            <input
              required
              type="tel"
              minLength={3}
              maxLength={30}
              value={phone}
              onChange={(e) => setPhone(e.target.value)}
            />
          </Field>
          <label>
            <input type="checkbox" checked={active} onChange={(e) => setActive(e.target.checked)} />{' '}
            Cliente activo
          </label>
          <small>
            Archivar conserva las direcciones y el historial. Los pedidos anteriores mantienen sus
            datos originales.
          </small>
        </fieldset>
        <div className="form-actions">
          <button type="button" disabled={op.locked} onClick={onClose}>
            Cancelar
          </button>
          <button className="button-primary" disabled={op.isPending}>
            {op.uncertain ? 'Reintentar guardado' : 'Guardar cliente'}
          </button>
        </div>
      </form>
    </Modal>
  )
}

function CustomerDetail({
  id,
  timezone,
  onClose,
}: {
  id: number
  timezone: string
  onClose: () => void
}) {
  const can = useCan()
  const [page, setPage] = useState(1)
  const [editing, setEditing] = useState<{
    customer: Customer
    address: Customer['addresses'][number] | null
  } | null>(null)
  const [membershipEditing, setMembershipEditing] = useState<MembershipContext | null>(null)
  const customer = useQuery({
    queryKey: ['customer-detail', id],
    enabled: !editing && !membershipEditing,
    queryFn: ({ signal }) => api<{ data: Customer }>(`customers/${id}`, { signal }),
  })
  const history = useQuery({
    queryKey: ['customer-history', id, page],
    enabled: can('orders.view') && !editing && !membershipEditing,
    queryFn: ({ signal }) =>
      api<CatalogPage<{ id: number; status: string; created_at: string }>>(
        `customers/${id}/history?page=${page}`,
        { signal },
      ),
  })
  const states: Record<string, string> = {
    pending: 'Pendiente',
    preparing: 'En preparación',
    ready: 'Listo',
    delivered: 'Entregado',
    cancelled: 'Cancelado',
  }
  if (editing) return <CustomerAddressEditor {...editing} onClose={() => setEditing(null)} />
  if (membershipEditing)
    return (
      <MembershipEditor context={membershipEditing} onClose={() => setMembershipEditing(null)} />
    )
  return (
    <Modal title="Detalle del cliente" onClose={onClose}>
      <ErrorNotice error={customer.error} />
      {customer.data && (
        <>
          <h3>{customer.data.data.name}</h3>
          <p>
            {customer.data.data.phone} · {customer.data.data.is_active ? 'Activo' : 'Archivado'}
          </p>
          <h3>Direcciones de la libreta</h3>
          {can('customers.manage') && customer.data.data.is_active && (
            <button onClick={() => setEditing({ customer: customer.data.data, address: null })}>
              Nueva dirección
            </button>
          )}
          {customer.data.data.addresses.map((a) => (
            <p key={a.id}>
              <strong>{a.label}</strong> · {a.address}
              {!a.is_active ? ' · Archivada' : ''}
              {can('customers.manage') && customer.data.data.is_active && (
                <button onClick={() => setEditing({ customer: customer.data.data, address: a })}>
                  Editar dirección · {a.label}
                </button>
              )}
            </p>
          ))}
          {customer.data.data.addresses.length === 0 && <p>Sin direcciones registradas.</p>}
        </>
      )}
      {can('memberships.view') && (
        <CustomerMemberships customerId={id} onEdit={setMembershipEditing} />
      )}
      {can('loyalty.view') && <CustomerPoints customerId={id} timezone={timezone} />}
      {can('orders.view') && (
        <>
          <h3>Pedidos vinculados</h3>
          <p>
            Pedidos de mesa, recogidas y domicilios vinculados a este cliente. No se relacionan
            pedidos por coincidencia de nombre o teléfono. El estado de preparación no indica pago.
          </p>
          <ErrorNotice error={history.error} />
          {history.data && !history.error && (
            <>
              <div className="table-scroll">
                <table aria-label="Pedidos vinculados al cliente">
                  <thead>
                    <tr>
                      <th>Pedido</th>
                      <th>Fecha</th>
                      <th>Estado de preparación</th>
                    </tr>
                  </thead>
                  <tbody>
                    {history.data.data.map((o) => (
                      <tr key={o.id}>
                        <td>#{o.id}</td>
                        <td>
                          {new Date(o.created_at).toLocaleString('es-CO', { timeZone: timezone })}
                        </td>
                        <td>{states[o.status] ?? o.status}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
              {history.data.data.length === 0 && <p>Sin pedidos vinculados.</p>}
              <Pagination meta={history.data.meta} onPage={setPage} pending={history.isFetching} />
            </>
          )}
        </>
      )}
    </Modal>
  )
}
