import { useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { api } from '../../lib/api'
import { ErrorNotice, Field, Modal } from '../../components/ui'
import { Pagination, useDebounce } from '../catalog/catalog-ui'
import type { CatalogPage } from '../catalog/types'
import { useCan } from '../auth/SessionProvider'
import { useOperation } from '../operations/useOperation'
import { OperationNotice } from '../operations/OperationNotice'

type Program = {
  id: number
  branch_id: number
  revision: number
  code: string
  name: string
  description: string | null
  is_active: boolean
}
type Membership = {
  id: number
  action: 'enroll' | 'cancel'
  program_snapshot: { id: number; name: string; code: string }
  valid_until: string | null
  timezone: string
  reason: string
  created_at: string
}
export type MembershipContext = CatalogPage<Membership> & {
  latest: Membership | null
  state: string
  customer: { id: number; branch_id: number; revision: number; name: string; is_active: boolean }
  timezone: string
}
const states: Record<string, string> = {
  none: 'Sin membresía',
  active: 'Vigente',
  expired: 'Vencida',
  cancelled: 'Cancelada',
}

export function CustomerMemberships({
  customerId,
  onEdit,
}: {
  customerId: number
  onEdit: (context: MembershipContext) => void
}) {
  const can = useCan()
  const [page, setPage] = useState(1)
  const q = useQuery({
    queryKey: ['customer-memberships', customerId, page],
    queryFn: ({ signal }) =>
      api<MembershipContext>(`customers/${customerId}/memberships?page=${page}`, { signal }),
    refetchOnWindowFocus: false,
    refetchOnReconnect: false,
  })
  return (
    <section aria-label="Membresía del cliente">
      <h3>Membresía</h3>
      <p>
        Registro y vigencia por sucursal. No genera cobros recurrentes ni descuentos automáticos.
      </p>
      <ErrorNotice error={q.error} />
      {q.data && !q.error && (
        <>
          <strong>
            {states[q.data.state]}
            {q.data.latest ? ` · ${q.data.latest.program_snapshot.name}` : ''}
          </strong>
          {q.data.latest?.valid_until && (
            <p>
              Vigente hasta {q.data.latest.valid_until}, inclusive · {q.data.latest.timezone}
            </p>
          )}
          {can('memberships.manage') && (
            <button disabled={q.isFetching} onClick={() => onEdit(q.data!)}>
              Gestionar membresía
            </button>
          )}
          <div className="table-scroll">
            <table aria-label="Historial de membresías">
              <thead>
                <tr>
                  <th>Programa</th>
                  <th>Acción</th>
                  <th>Vigencia</th>
                  <th>Motivo</th>
                </tr>
              </thead>
              <tbody>
                {q.data.data.map((m) => (
                  <tr key={m.id}>
                    <td>
                      {m.program_snapshot.name} · {m.program_snapshot.code}
                    </td>
                    <td>{m.action === 'enroll' ? 'Asignación' : 'Cancelación'}</td>
                    <td>
                      {m.valid_until ?? 'Sin fecha final'} · {m.timezone}
                    </td>
                    <td>{m.reason}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          <Pagination meta={q.data.meta} onPage={setPage} pending={q.isFetching} />
        </>
      )}
    </section>
  )
}

export function MembershipEditor({
  context,
  onClose,
}: {
  context: MembershipContext
  onClose: () => void
}) {
  const cache = useQueryClient()
  const [action, setAction] = useState<'enroll' | 'cancel'>(
    context.customer.is_active ? 'enroll' : 'cancel',
  )
  const [selected, setSelected] = useState<Program | null>(null)
  const [until, setUntil] = useState('')
  const [reason, setReason] = useState('')
  const [search, setSearch] = useState('')
  const [status, setStatus] = useState('active')
  const [page, setPage] = useState(1)
  const text = useDebounce(search)
  const [programEditor, setProgramEditor] = useState<{ program: Program | null } | null>(null)
  const op = useOperation(`customers/${context.customer.id}/memberships`, async () => {
    await cache.invalidateQueries({ queryKey: ['customer-memberships', context.customer.id] })
    await cache.invalidateQueries({ queryKey: ['customer-detail', context.customer.id] })
    await cache.invalidateQueries({ queryKey: ['admin-customers'] })
    await cache.invalidateQueries({ queryKey: ['delivery-customer-search'] })
    await cache.invalidateQueries({ queryKey: ['order-customer-book'] })
    onClose()
  })
  const programs = useQuery({
    queryKey: ['membership-programs', context.customer.branch_id, text, status, page],
    enabled: action === 'enroll' && !op.locked && !programEditor,
    queryFn: ({ signal }) =>
      api<CatalogPage<Program>>(
        `membership-programs?${new URLSearchParams({ branch_id: String(context.customer.branch_id), search: text, status, page: String(page) })}`,
        { signal },
      ),
    refetchOnWindowFocus: false,
    refetchOnReconnect: false,
  })
  if (programEditor)
    return (
      <ProgramEditor
        branch={context.customer.branch_id}
        program={programEditor.program}
        onClose={() => setProgramEditor(null)}
        onSaved={(p) => {
          setSelected(p.is_active ? p : null)
          setProgramEditor(null)
        }}
      />
    )
  return (
    <Modal title="Gestionar membresía" onClose={onClose} locked={op.locked}>
      <ErrorNotice error={op.error} />
      <OperationNotice uncertain={op.uncertain} />
      <form
        className="form-stack"
        onSubmit={(e) => {
          e.preventDefault()
          if (op.uncertain) {
            op.send({})
            return
          }
          op.send({
            revision: context.customer.revision,
            expected_timezone: context.timezone,
            action,
            reason,
            ...(action === 'enroll' && selected
              ? {
                  membership_program_id: selected.id,
                  program_revision: selected.revision,
                  valid_until: until || null,
                }
              : {}),
          })
        }}
      >
        <fieldset className="form-stack" disabled={op.locked}>
          <p>
            <strong>{context.customer.name}</strong> · Las asignaciones anteriores se conservan.
          </p>
          <Field label="Acción de membresía">
            <select
              value={action}
              onChange={(e) => setAction(e.target.value as 'enroll' | 'cancel')}
            >
              <option value="enroll" disabled={!context.customer.is_active}>
                Asignar o renovar
              </option>
              <option value="cancel" disabled={context.latest?.action !== 'enroll'}>
                Cancelar asignación
              </option>
            </select>
          </Field>
          {action === 'enroll' && (
            <>
              <button type="button" onClick={() => setProgramEditor({ program: null })}>
                Nuevo programa
              </button>
              {selected ? (
                <p>
                  Programa elegido:{' '}
                  <strong>
                    {selected.name} · {selected.code}
                  </strong>{' '}
                  <button type="button" onClick={() => setSelected(null)}>
                    Cambiar programa
                  </button>
                </p>
              ) : (
                <>
                  <Field label="Buscar programa">
                    <input
                      value={search}
                      maxLength={100}
                      onChange={(e) => {
                        setSearch(e.target.value)
                        setPage(1)
                      }}
                    />
                  </Field>
                  <Field label="Estado de programas">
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
                  <ErrorNotice error={programs.error} />
                  {programs.data && !programs.error && (
                    <>
                      <div className="table-scroll">
                        <table aria-label="Programas de membresía">
                          <tbody>
                            {programs.data.data.map((p) => (
                              <tr key={p.id}>
                                <td>
                                  {p.name} · {p.code}
                                  {!p.is_active ? ' · Archivado' : ''}
                                </td>
                                <td>
                                  <button
                                    type="button"
                                    disabled={!p.is_active}
                                    onClick={() => setSelected(p)}
                                  >
                                    Elegir programa {p.name}
                                  </button>
                                  <button
                                    type="button"
                                    onClick={() => setProgramEditor({ program: p })}
                                  >
                                    Editar programa {p.name}
                                  </button>
                                </td>
                              </tr>
                            ))}
                          </tbody>
                        </table>
                      </div>
                      <Pagination
                        meta={programs.data.meta}
                        onPage={setPage}
                        pending={programs.isFetching}
                      />
                    </>
                  )}
                </>
              )}
              <Field label="Vigente hasta (opcional)">
                <input type="date" value={until} onChange={(e) => setUntil(e.target.value)} />
                <small>
                  Incluye ese día en {context.timezone}. Vacío significa sin fecha final.
                </small>
              </Field>
            </>
          )}
          <Field label="Motivo de membresía">
            <textarea
              required
              minLength={3}
              maxLength={250}
              value={reason}
              onChange={(e) => setReason(e.target.value)}
            />
          </Field>
        </fieldset>
        <div className="form-actions">
          <button type="button" disabled={op.locked} onClick={onClose}>
            Cancelar
          </button>
          <button
            className="button-primary"
            disabled={op.isPending || (!op.uncertain && action === 'enroll' && !selected)}
          >
            {op.uncertain ? 'Reintentar membresía' : 'Guardar membresía'}
          </button>
        </div>
      </form>
    </Modal>
  )
}

function ProgramEditor({
  branch,
  program,
  onClose,
  onSaved,
}: {
  branch: number
  program: Program | null
  onClose: () => void
  onSaved: (p: Program) => void
}) {
  const cache = useQueryClient()
  const [name, setName] = useState(program?.name ?? '')
  const [code, setCode] = useState(program?.code ?? '')
  const [description, setDescription] = useState(program?.description ?? '')
  const [active, setActive] = useState(program?.is_active ?? true)
  const [reason, setReason] = useState('')
  const op = useOperation<Program>(
    program ? `membership-programs/${program.id}` : 'membership-programs',
    async (p) => {
      await cache.invalidateQueries({ queryKey: ['membership-programs'] })
      onSaved(p)
    },
    program ? 'PUT' : 'POST',
  )
  return (
    <Modal
      title={program ? 'Editar programa de membresía' : 'Nuevo programa de membresía'}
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
            ...(program ? { revision: program.revision } : { branch_id: branch, code }),
            name,
            description: description || null,
            is_active: active,
            reason,
          })
        }}
      >
        <fieldset className="form-stack" disabled={op.locked}>
          <Field label="Nombre del programa">
            <input required maxLength={80} value={name} onChange={(e) => setName(e.target.value)} />
          </Field>
          <Field label="Código del programa">
            <input
              required
              readOnly={!!program}
              maxLength={30}
              pattern="[A-Z0-9_-]+"
              value={code}
              onChange={(e) => setCode(e.target.value.toUpperCase())}
            />
          </Field>
          <Field label="Descripción del programa">
            <textarea
              maxLength={300}
              value={description}
              onChange={(e) => setDescription(e.target.value)}
            />
          </Field>
          <label>
            <input type="checkbox" checked={active} onChange={(e) => setActive(e.target.checked)} />{' '}
            Programa activo
          </label>
          <small>
            Archivar impide nuevas asignaciones; las membresías existentes mantienen su vigencia. No
            aplica descuentos ni cobros.
          </small>
          <Field label="Motivo del programa">
            <textarea
              required
              minLength={3}
              maxLength={250}
              value={reason}
              onChange={(e) => setReason(e.target.value)}
            />
          </Field>
        </fieldset>
        <div className="form-actions">
          <button type="button" disabled={op.locked} onClick={onClose}>
            Cancelar
          </button>
          <button className="button-primary" disabled={op.isPending}>
            {op.uncertain ? 'Reintentar programa' : 'Guardar programa'}
          </button>
        </div>
      </form>
    </Modal>
  )
}
