import { useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { api } from '../../lib/api'
import { ErrorNotice, Field, Modal, PageTitle } from '../../components/ui'
import { useCan } from '../auth/SessionProvider'
import { useOperation } from '../operations/useOperation'
import { OperationNotice } from '../operations/OperationNotice'
import { Pagination, useDebounce } from '../catalog/catalog-ui'
import type { CatalogPage } from '../catalog/types'
import { localMinute } from '../dining/reservation-time'

type Context = { timezone: string; branches: { id: number; name: string; is_active: boolean }[] }
type Staff = { id: number; name: string; employee_revision: number }
type Shift = { id: number; revision: number; starts_at: string; ends_at: string; timezone: string }
type Entry = {
  id: number
  revision: number
  employee_name: string
  actor_id: number
  employee_shift_id: number | null
  timezone: string
  started_at: string
  reason: string
  departure: { ended_at: string; elapsed_seconds: number; actor_id: number; reason: string } | null
}

export function EmployeeAttendancePage() {
  const can = useCan()
  const [branch, setBranch] = useState<number | null>(null)
  const [from, setFrom] = useState('')
  const [to, setTo] = useState('')
  const [page, setPage] = useState(1)
  const [entering, setEntering] = useState<{ branch: number; timezone: string } | null>(null)
  const [leaving, setLeaving] = useState<Entry | null>(null)
  const context = useQuery({
    queryKey: ['attendance-context'],
    queryFn: () => api<Context>('employee-attendances/context'),
    enabled: !entering && !leaving,
    refetchOnWindowFocus: false,
    refetchOnReconnect: false,
  })
  const selected = branch ?? context.data?.branches[0]?.id ?? null
  const timezone = context.data?.timezone
  const first = from || (timezone ? localMinute(Date.now(), timezone).slice(0, 10) : '')
  const last = to || first
  const q = useQuery({
    queryKey: ['employee-attendances', selected, first, last, timezone, page],
    enabled: !!selected && !!timezone && !entering && !leaving,
    queryFn: ({ signal }) =>
      api<CatalogPage<Entry>>(
        `employee-attendances?${new URLSearchParams({ branch_id: String(selected), from: first, to: last, expected_timezone: timezone!, page: String(page) })}`,
        { signal },
      ),
    refetchOnWindowFocus: false,
    refetchOnReconnect: false,
  })
  return (
    <>
      <PageTitle
        eyebrow="NEXORA ADMIN · EMPLEADOS"
        title="Asistencia registrada"
        description="Entradas y salidas confirmadas por un supervisor con la hora del servidor. El tiempo entre marcas no descuenta pausas ni equivale a tiempo pagado."
        action={
          can('attendance.manage') &&
          selected &&
          context.data && (
            <button
              type="button"
              className="button primary"
              disabled={
                context.isFetching ||
                !context.data.branches.find((b) => b.id === selected)?.is_active
              }
              onClick={() => setEntering({ branch: selected, timezone: context.data!.timezone })}
            >
              Registrar entrada
            </button>
          )
        }
      />
      <div className="catalog-toolbar">
        <Field label="Sucursal de asistencia">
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
                {b.is_active ? '' : ' · Inactiva'}
              </option>
            ))}
          </select>
        </Field>
        <Field label="Asistencia desde">
          <input
            type="date"
            value={first}
            onChange={(e) => {
              setFrom(e.target.value)
              setPage(1)
            }}
          />
        </Field>
        <Field label="Asistencia hasta">
          <input
            type="date"
            min={first}
            value={last}
            onChange={(e) => {
              setTo(e.target.value)
              setPage(1)
            }}
          />
        </Field>
        <button
          type="button"
          disabled={q.isFetching}
          onClick={() => {
            void context.refetch()
            void q.refetch()
          }}
        >
          Actualizar asistencia
        </button>
      </div>
      <p>
        Zona de consulta: {timezone ?? 'Cargando…'}. Hasta 31 días por consulta; cada entrada
        conserva su zona original.
      </p>
      <ErrorNotice error={context.error ?? q.error} />
      {!q.error && q.data && (
        <>
          <div className="table-scroll">
            <table aria-label="Marcas de asistencia">
              <thead>
                <tr>
                  <th>Empleado</th>
                  <th>Entrada</th>
                  <th>Salida</th>
                  <th>Tiempo entre marcas</th>
                  <th>Registro</th>
                  <th>Acciones</th>
                </tr>
              </thead>
              <tbody>
                {q.data.data.map((e) => (
                  <tr key={e.id}>
                    <td>
                      <strong>{e.employee_name}</strong>
                      <br />
                      {e.employee_shift_id
                        ? `Turno #${e.employee_shift_id}`
                        : 'Sin turno vinculado'}
                    </td>
                    <td>
                      {new Date(e.started_at).toLocaleString('es-CO', { timeZone: e.timezone })}
                      <br />
                      <small>{e.timezone}</small>
                    </td>
                    <td>
                      {e.departure
                        ? new Date(e.departure.ended_at).toLocaleString('es-CO', {
                            timeZone: e.timezone,
                          })
                        : 'Entrada abierta'}
                    </td>
                    <td>
                      {e.departure
                        ? `${Math.floor(e.departure.elapsed_seconds / 3600)} h ${Math.floor((e.departure.elapsed_seconds % 3600) / 60)} min ${e.departure.elapsed_seconds % 60} s`
                        : 'Pendiente de salida'}
                    </td>
                    <td>
                      Entrada: {e.reason} · Supervisor #{e.actor_id}
                      {e.departure && (
                        <p>
                          Salida: {e.departure.reason} · Supervisor #{e.departure.actor_id}
                        </p>
                      )}
                    </td>
                    <td>
                      {can('attendance.manage') && !e.departure && (
                        <button type="button" disabled={q.isFetching} onClick={() => setLeaving(e)}>
                          Registrar salida
                        </button>
                      )}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          {q.data.data.length === 0 && <p>Sin marcas de asistencia en este periodo.</p>}
          <Pagination meta={q.data.meta} onPage={setPage} pending={q.isFetching} />
        </>
      )}
      {entering && (
        <EntryEditor
          {...entering}
          onClose={() => setEntering(null)}
          onSaved={() => {
            setFrom('')
            setTo('')
            setPage(1)
            setEntering(null)
          }}
        />
      )}
      {leaving && <ExitEditor entry={leaving} onClose={() => setLeaving(null)} />}
    </>
  )
}

function EntryEditor({
  branch,
  timezone,
  onClose,
  onSaved,
}: {
  branch: number
  timezone: string
  onClose: () => void
  onSaved: () => void
}) {
  const can = useCan()
  const client = useQueryClient()
  const [employee, setEmployee] = useState<Staff | null>(null)
  const [search, setSearch] = useState('')
  const debounced = useDebounce(search)
  const [page, setPage] = useState(1)
  const [shift, setShift] = useState<Shift | null>(null)
  const [reason, setReason] = useState('')
  const [confirmed, setConfirmed] = useState(false)
  const operation = useOperation('employee-attendances', async () => {
    await client.invalidateQueries({ queryKey: ['employee-attendances'] })
    onSaved()
  })
  const staff = useQuery({
    queryKey: ['attendance-employees', branch, debounced, page],
    queryFn: ({ signal }) =>
      api<CatalogPage<Staff>>(
        `employee-attendances/employees?${new URLSearchParams({ branch_id: String(branch), search: debounced, page: String(page) })}`,
        { signal },
      ),
    enabled: !operation.locked,
    staleTime: Infinity,
    gcTime: 0,
    retry: false,
    refetchOnWindowFocus: false,
    refetchOnReconnect: false,
  })
  const shifts = useQuery({
    queryKey: ['attendance-shifts', branch, employee?.id],
    queryFn: ({ signal }) =>
      api<{ data: Shift[] }>(
        `employee-attendances/shifts?branch_id=${branch}&employee_id=${employee!.id}`,
        { signal },
      ),
    enabled: !!employee && can('shifts.view') && !operation.locked,
    staleTime: Infinity,
    gcTime: 0,
    retry: false,
    refetchOnWindowFocus: false,
    refetchOnReconnect: false,
  })
  return (
    <Modal title="Registrar entrada de empleado" onClose={onClose} locked={operation.locked}>
      <ErrorNotice error={operation.error ?? staff.error ?? shifts.error} />
      <OperationNotice uncertain={operation.uncertain} />
      <form
        className="form-stack"
        onSubmit={(e) => {
          e.preventDefault()
          if (!employee) return
          operation.send({
            branch_id: branch,
            employee_id: employee.id,
            employee_revision: employee.employee_revision,
            expected_timezone: timezone,
            ...(shift ? { employee_shift_id: shift.id, shift_revision: shift.revision } : {}),
            reason,
            confirmed_present: confirmed,
          })
        }}
      >
        <fieldset className="form-stack" disabled={operation.locked}>
          <p>
            Confirma presencia observada ahora. Se guardará la hora del servidor; no se registra una
            entrada retroactiva. Zona: {timezone}.
          </p>
          <Field label="Buscar empleado para asistencia">
            <input
              maxLength={80}
              value={search}
              onChange={(e) => {
                setSearch(e.target.value)
                setPage(1)
              }}
            />
          </Field>
          {staff.data && !staff.error && (
            <>
              <Field label="Empleado de la entrada">
                <select
                  required
                  value={employee?.id ?? ''}
                  onChange={(e) => {
                    setEmployee(
                      staff.data.data.find((s) => s.id === Number(e.target.value)) ?? null,
                    )
                    setShift(null)
                    setConfirmed(false)
                  }}
                >
                  <option value="">Selecciona un empleado</option>
                  {employee && !staff.data.data.some((s) => s.id === employee.id) && (
                    <option value={employee.id}>{employee.name} · seleccionado</option>
                  )}
                  {staff.data.data.map((s) => (
                    <option key={s.id} value={s.id}>
                      {s.name}
                    </option>
                  ))}
                </select>
              </Field>
              <Pagination
                meta={staff.data.meta}
                onPage={setPage}
                pending={staff.isFetching || operation.locked}
              />
            </>
          )}
          {can('shifts.view') && employee && (
            <Field label="Turno vinculado a la entrada">
              <select
                value={shift?.id ?? ''}
                onChange={(e) => {
                  setShift(shifts.data?.data.find((s) => s.id === Number(e.target.value)) ?? null)
                  setConfirmed(false)
                }}
              >
                <option value="">Sin turno vinculado</option>
                {shifts.data?.data.map((s) => (
                  <option key={s.id} value={s.id}>
                    Turno #{s.id} ·{' '}
                    {new Date(s.starts_at).toLocaleString('es-CO', { timeZone: s.timezone })} (
                    {s.timezone})
                  </option>
                ))}
              </select>
            </Field>
          )}
          <button
            type="button"
            disabled={staff.isFetching || shifts.isFetching}
            onClick={() => {
              operation.reset()
              setEmployee(null)
              setShift(null)
              setConfirmed(false)
              void staff.refetch()
            }}
          >
            Actualizar empleados de asistencia
          </button>
          <Field label="Motivo de entrada">
            <textarea
              required
              minLength={3}
              maxLength={250}
              value={reason}
              onChange={(e) => setReason(e.target.value)}
            />
          </Field>
          <label>
            <input
              required
              type="checkbox"
              checked={confirmed}
              onChange={(e) => setConfirmed(e.target.checked)}
            />
            Confirmo que el empleado está presente ahora.
          </label>
          <button
            className="button primary"
            type="submit"
            disabled={!employee || !confirmed || staff.isFetching || shifts.isFetching}
          >
            Confirmar entrada observada
          </button>
        </fieldset>
        {operation.uncertain && (
          <button type="button" disabled={operation.isPending} onClick={() => operation.send({})}>
            Reintentar exactamente
          </button>
        )}
      </form>
    </Modal>
  )
}

function ExitEditor({ entry, onClose }: { entry: Entry; onClose: () => void }) {
  const client = useQueryClient()
  const [reason, setReason] = useState('')
  const [confirmed, setConfirmed] = useState(false)
  const operation = useOperation(`employee-attendances/${entry.id}/leave`, async () => {
    await client.invalidateQueries({ queryKey: ['employee-attendances'] })
    onClose()
  })
  return (
    <Modal title="Registrar salida de empleado" onClose={onClose} locked={operation.locked}>
      <ErrorNotice error={operation.error} />
      <OperationNotice uncertain={operation.uncertain} />
      <form
        className="form-stack"
        onSubmit={(e) => {
          e.preventDefault()
          operation.send({ revision: entry.revision, reason, confirmed_departure: confirmed })
        }}
      >
        <p>
          {entry.employee_name}. Se guardará la hora del servidor y se conservará la entrada
          original.
        </p>
        <fieldset className="form-stack" disabled={operation.locked}>
          <Field label="Motivo de salida">
            <textarea
              required
              minLength={3}
              maxLength={250}
              value={reason}
              onChange={(e) => setReason(e.target.value)}
            />
          </Field>
          <label>
            <input
              required
              type="checkbox"
              checked={confirmed}
              onChange={(e) => setConfirmed(e.target.checked)}
            />
            Confirmo que el empleado salió realmente.
          </label>
          <button className="button primary" type="submit" disabled={!confirmed}>
            Confirmar salida observada
          </button>
        </fieldset>
        {operation.uncertain && (
          <button type="button" disabled={operation.isPending} onClick={() => operation.send({})}>
            Reintentar exactamente
          </button>
        )}
      </form>
    </Modal>
  )
}
