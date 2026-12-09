import { useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { api } from '../../lib/api'
import { ErrorNotice, Field, Modal, PageTitle } from '../../components/ui'
import { useCan } from '../auth/SessionProvider'
import { Pagination, useDebounce } from '../catalog/catalog-ui'
import type { CatalogPage } from '../catalog/types'
import { useOperation } from '../operations/useOperation'
import { OperationNotice } from '../operations/OperationNotice'
import { formatMoney } from '../../lib/money'

type Coupon = {
  id: number
  revision: number
  code: string
  name: string
  description: string | null
  is_active: boolean
  currency: string
  timezone: string
  discount_amount: string
  minimum_subtotal: string
  maximum_uses: number
  starts_on: string
  ends_on: string
  channels: string[]
}
type Context = {
  branches: { id: number; name: string; is_active: boolean }[]
  currency: string
  timezone: string
}
const channels = { dine_in: 'Mesa', takeaway: 'Recogida', delivery: 'Domicilio' }

export function CouponsPage() {
  const can = useCan()
  const [branch, setBranch] = useState<number | null>(null)
  const [page, setPage] = useState(1)
  const [search, setSearch] = useState('')
  const [status, setStatus] = useState('active')
  const [editing, setEditing] = useState<{
    coupon: Coupon | null
    branch: number
    context: Context
  } | null>(null)
  const term = useDebounce(search)
  const context = useQuery({
    queryKey: ['coupon-context'],
    queryFn: () => api<Context>('coupons/context'),
    enabled: !editing,
    refetchOnWindowFocus: false,
    refetchOnReconnect: false,
  })
  const selected = branch ?? context.data?.branches[0]?.id
  const q = useQuery({
    queryKey: ['coupons', selected, page, term, status],
    enabled: !!selected && !editing,
    queryFn: ({ signal }) =>
      api<CatalogPage<Coupon>>(
        `coupons?branch_id=${selected}&page=${page}&status=${status}&search=${encodeURIComponent(term)}`,
        { signal },
      ),
    refetchOnWindowFocus: false,
    refetchOnReconnect: false,
  })
  return (
    <>
      <PageTitle
        eyebrow="Nexora Admin · Clientes"
        title="Cupones"
        description="Condiciones comerciales por sucursal. Se aplican al cobrar con permiso de cupones. Las devoluciones no reponen usos."
        action={
          can('coupons.manage') &&
          selected &&
          context.data && (
            <button
              className="button-primary"
              disabled={
                q.isFetching ||
                context.isFetching ||
                !context.data.branches.find((b) => b.id === selected)?.is_active
              }
              onClick={() => setEditing({ coupon: null, branch: selected, context: context.data! })}
            >
              Nuevo cupón
            </button>
          )
        }
      />
      <section className="panel">
        <div className="form-grid">
          <Field label="Sucursal">
            <select
              value={selected ?? ''}
              onChange={(e) => {
                setBranch(Number(e.target.value))
                setPage(1)
              }}
            >
              {context.data?.branches.map((b) => (
                <option key={b.id} value={b.id}>
                  {b.name}
                </option>
              ))}
            </select>
          </Field>
          <Field label="Buscar cupón">
            <input
              value={search}
              onChange={(e) => {
                setSearch(e.target.value)
                setPage(1)
              }}
            />
          </Field>
          <Field label="Estado">
            <select
              value={status}
              onChange={(e) => {
                setStatus(e.target.value)
                setPage(1)
              }}
            >
              <option value="active">Activos</option>
              <option value="all">Todos</option>
            </select>
          </Field>
        </div>
        <p>
          El código y las condiciones se conservan. Puedes editar el nombre o archivar el cupón;
          para cambiar el beneficio crea otro código. Los usos se registran al crear la venta en el
          cobro.
        </p>
        <ErrorNotice error={context.error ?? q.error} />
        {q.data && !q.error && (
          <>
            <div className="table-scroll">
              <table aria-label="Cupones">
                <thead>
                  <tr>
                    <th>Código y nombre</th>
                    <th>Descuento / mínimo</th>
                    <th>Vigencia y canales</th>
                    <th>Límite</th>
                    <th>Estado</th>
                    <th>Acciones</th>
                  </tr>
                </thead>
                <tbody>
                  {q.data.data.map((c) => (
                    <tr key={c.id}>
                      <td>
                        <strong>{c.code}</strong>
                        <br />
                        {c.name}
                      </td>
                      <td>
                        {formatMoney(c.discount_amount, c.currency)}
                        <br />
                        Desde {formatMoney(c.minimum_subtotal, c.currency)}
                      </td>
                      <td>
                        {c.starts_on} a {c.ends_on}
                        <br />
                        {c.channels.map((k) => channels[k as keyof typeof channels]).join(' · ')}
                        <br />
                        <small>{c.timezone}</small>
                      </td>
                      <td>{c.maximum_uses} usos máximos</td>
                      <td>{c.is_active ? 'Activo' : 'Archivado'}</td>
                      <td>
                        {can('coupons.manage') && context.data && (
                          <button
                            onClick={() =>
                              setEditing({ coupon: c, branch: selected!, context: context.data! })
                            }
                          >
                            Editar {c.code}
                          </button>
                        )}
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
            <Pagination meta={q.data.meta} onPage={setPage} pending={q.isFetching} />
          </>
        )}
      </section>
      {editing && <CouponEditor {...editing} onClose={() => setEditing(null)} />}
    </>
  )
}

function CouponEditor({
  coupon,
  branch,
  context,
  onClose,
}: {
  coupon: Coupon | null
  branch: number
  context: Context
  onClose: () => void
}) {
  const client = useQueryClient()
  const [code, setCode] = useState('')
  const [name, setName] = useState(coupon?.name ?? '')
  const [description, setDescription] = useState(coupon?.description ?? '')
  const [active, setActive] = useState(coupon?.is_active ?? true)
  const [amount, setAmount] = useState('')
  const [minimum, setMinimum] = useState('')
  const [uses, setUses] = useState('')
  const [start, setStart] = useState('')
  const [end, setEnd] = useState('')
  const [allowed, setAllowed] = useState<string[]>([])
  const [reason, setReason] = useState('')
  const op = useOperation(
    `coupons${coupon ? `/${coupon.id}` : ''}`,
    async () => {
      await client.invalidateQueries({ queryKey: ['coupons'] })
      onClose()
    },
    coupon ? 'PUT' : 'POST',
  )
  return (
    <Modal
      title={coupon ? `Editar cupón ${coupon.code}` : 'Nuevo cupón'}
      locked={op.locked}
      onClose={onClose}
    >
      <form
        onSubmit={(e) => {
          e.preventDefault()
          op.send({
            name,
            description,
            is_active: active,
            reason,
            ...(coupon
              ? { revision: coupon.revision }
              : {
                  branch_id: branch,
                  code,
                  expected_currency: context.currency,
                  expected_timezone: context.timezone,
                  discount_amount: amount,
                  minimum_subtotal: minimum,
                  maximum_uses: Number(uses),
                  starts_on: start,
                  ends_on: end,
                  channels: allowed,
                }),
          })
        }}
      >
        <OperationNotice uncertain={op.uncertain} />
        <ErrorNotice error={op.error} />
        <fieldset disabled={op.locked}>
          <div className="form-grid">
            {!coupon && (
              <Field label="Código">
                <input
                  required
                  maxLength={30}
                  pattern="[A-Z0-9_-]+"
                  value={code}
                  onChange={(e) => setCode(e.target.value.toUpperCase())}
                />
              </Field>
            )}
            <Field label="Nombre">
              <input
                required
                maxLength={80}
                value={name}
                onChange={(e) => setName(e.target.value)}
              />
            </Field>
            <Field label="Descripción">
              <textarea
                maxLength={300}
                value={description}
                onChange={(e) => setDescription(e.target.value)}
              />
            </Field>
            {!coupon && (
              <>
                <Field label={`Descuento fijo (${context.currency})`}>
                  <input
                    required
                    inputMode="decimal"
                    pattern="[0-9]+\.[0-9]{2}"
                    placeholder="5000.00"
                    value={amount}
                    onChange={(e) => setAmount(e.target.value)}
                  />
                </Field>
                <Field label="Compra mínima (subtotal de productos)">
                  <input
                    required
                    inputMode="decimal"
                    pattern="[0-9]+\.[0-9]{2}"
                    placeholder="30000.00"
                    value={minimum}
                    onChange={(e) => setMinimum(e.target.value)}
                  />
                </Field>
                <Field label="Máximo de usos en la sucursal">
                  <input
                    required
                    type="number"
                    min={1}
                    max={1000000}
                    value={uses}
                    onChange={(e) => setUses(e.target.value)}
                  />
                </Field>
                <Field label="Desde">
                  <input
                    required
                    type="date"
                    value={start}
                    onChange={(e) => setStart(e.target.value)}
                  />
                </Field>
                <Field label="Hasta (inclusive)">
                  <input
                    required
                    type="date"
                    value={end}
                    onChange={(e) => setEnd(e.target.value)}
                  />
                </Field>
                <fieldset>
                  <legend>Canales autorizados</legend>
                  {Object.entries(channels).map(([key, label]) => (
                    <label key={key}>
                      <input
                        type="checkbox"
                        checked={allowed.includes(key)}
                        onChange={(e) =>
                          setAllowed(
                            e.target.checked ? [...allowed, key] : allowed.filter((k) => k !== key),
                          )
                        }
                      />
                      {label}{' '}
                    </label>
                  ))}
                </fieldset>
              </>
            )}
          </div>
          <label>
            <input type="checkbox" checked={active} onChange={(e) => setActive(e.target.checked)} />{' '}
            Cupón activo
          </label>
          <Field label="Motivo">
            <textarea
              required
              minLength={3}
              maxLength={250}
              value={reason}
              onChange={(e) => setReason(e.target.value)}
            />
          </Field>
          <p>
            Condiciones monetarias y vigencia inmutables. Guardar no aplica descuentos ni registra
            usos.
          </p>
        </fieldset>
        <div className="form-actions">
          <button type="button" disabled={op.locked} onClick={onClose}>
            Cancelar
          </button>
          <button className="button-primary" disabled={op.isPending}>
            {op.uncertain ? 'Reintentar cupón' : 'Guardar cupón'}
          </button>
        </div>
      </form>
    </Modal>
  )
}
