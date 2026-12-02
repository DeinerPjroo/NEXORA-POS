import { useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { api } from '../../lib/api'
import { ErrorNotice, Field, Modal, PageTitle } from '../../components/ui'
import { useCan } from '../auth/SessionProvider'
import { useOperation } from '../operations/useOperation'
import { OperationNotice } from '../operations/OperationNotice'
import { Pagination, useDebounce } from '../catalog/catalog-ui'
import type { CatalogPage } from '../catalog/types'
import { localMinute, reservationTimes } from '../dining/reservation-time'

type Context = { timezone: string; branches: { id: number; name: string; is_active: boolean }[] }
type Staff = { id: number; name: string; employee_revision: number }
type Shift = {
  id: number
  revision: number
  employee_name: string
  timezone: string
  starts_at: string
  ends_at: string
  reason: string
  cancellation: { reason: string; actor_id: number; created_at: string } | null
}

export function EmployeeShiftsPage() {
  const can = useCan()
  const [branch, setBranch] = useState<number | null>(null)
  const [from, setFrom] = useState('')
  const [to, setTo] = useState('')
  const [page, setPage] = useState(1)
  const [editing, setEditing] = useState<{ branch: number; timezone: string } | null>(null)
  const [cancelling, setCancelling] = useState<Shift | null>(null)
  const context = useQuery({
    queryKey: ['employee-shift-context'],
    queryFn: () => api<Context>('employee-shifts/context'),
    enabled: !editing && !cancelling,
    refetchOnWindowFocus: false,
    refetchOnReconnect: false,
  })
  const selected = branch ?? context.data?.branches[0]?.id ?? null
  const timezone = context.data?.timezone
  const today = timezone ? localMinute(Date.now(), timezone).slice(0, 10) : ''
  const first = from || today
  const last = to || first
  const q = useQuery({
    queryKey: ['employee-shifts', selected, first, last, timezone, page],
    enabled: !!selected && !!timezone && !editing && !cancelling,
    queryFn: ({ signal }) =>
      api<CatalogPage<Shift>>(
        `employee-shifts?${new URLSearchParams({ branch_id: String(selected), from: first, to: last, expected_timezone: timezone!, page: String(page) })}`,
        { signal },
      ),
    refetchOnWindowFocus: false,
    refetchOnReconnect: false,
  })
  return (
    <>
      <PageTitle
        eyebrow="NEXORA ADMIN · EMPLEADOS"
        title="Turnos programados"
        description="Planificación por empleado y sucursal. No registra asistencia, horas trabajadas, comisiones ni pagos."
        action={
          can('shifts.manage') &&
          selected &&
          context.data && (
            <button
              className="button primary"
              disabled={
                context.isFetching ||
                !context.data.branches.find((b) => b.id === selected)?.is_active
              }
              onClick={() => setEditing({ branch: selected, timezone: context.data!.timezone })}
            >
              Programar turno
            </button>
          )
        }
      />
      <div className="catalog-toolbar">
        <Field label="Sucursal de turnos">
          <select
            value={selected ?? ''}
            onChange={(e) => {
              setBranch(Number(e.target.value))
              setPage(1)
            }}
          >
            {context.data?.branches.map((b) => (
              <option value={b.id} key={b.id}>
                {b.name}
                {b.is_active ? '' : ' · Inactiva'}
              </option>
            ))}
          </select>
        </Field>
        <Field label="Turnos desde">
          <input
            type="date"
            value={first}
            onChange={(e) => {
              setFrom(e.target.value)
              setPage(1)
            }}
          />
        </Field>
        <Field label="Turnos hasta">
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
          Actualizar turnos
        </button>
      </div>
      <p>
        Zona de consulta: {timezone ?? 'Cargando…'}. Hasta 31 días por consulta. Cada turno conserva
        su zona original.
      </p>
      <ErrorNotice error={context.error ?? q.error} />
      {!q.error && q.data && (
        <>
          <div className="table-scroll">
            <table aria-label="Turnos de empleados">
              <thead>
                <tr>
                  <th>Empleado</th>
                  <th>Inicio</th>
                  <th>Fin</th>
                  <th>Planificación</th>
                  <th>Motivo</th>
                  <th>Acciones</th>
                </tr>
              </thead>
              <tbody>
                {q.data.data.map((s) => (
                  <tr key={s.id}>
                    <td>
                      <strong>{s.employee_name}</strong>
                    </td>
                    <td>
                      {new Date(s.starts_at).toLocaleString('es-CO', { timeZone: s.timezone })}
                      <br />
                      <small>{s.timezone}</small>
                    </td>
                    <td>{new Date(s.ends_at).toLocaleString('es-CO', { timeZone: s.timezone })}</td>
                    <td>{s.cancellation ? 'Cancelado' : 'Programado'}</td>
                    <td>
                      {s.reason}
                      {s.cancellation && (
                        <p>
                          Cancelación: {s.cancellation.reason} · Empleado #{s.cancellation.actor_id}
                        </p>
                      )}
                    </td>
                    <td>
                      {can('shifts.manage') && !s.cancellation && (
                        <button
                          type="button"
                          disabled={q.isFetching}
                          onClick={() => setCancelling(s)}
                        >
                          Cancelar turno
                        </button>
                      )}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          {q.data.data.length === 0 && <p>Sin turnos programados en este periodo.</p>}
          <Pagination meta={q.data.meta} onPage={setPage} pending={q.isFetching} />
        </>
      )}
      {editing && (
        <ShiftEditor
          {...editing}
          onClose={() => setEditing(null)}
          onSaved={(a, b) => {
            setFrom(a)
            setTo(b)
            setPage(1)
            setEditing(null)
          }}
        />
      )}
      {cancelling && <CancelShift shift={cancelling} onClose={() => setCancelling(null)} />}
    </>
  )
}

function TimeField({
  label,
  value,
  setValue,
  timezone,
  choice,
  setChoice,
}: {
  label: string
  value: string
  setValue: (value: string) => void
  timezone: string
  choice: string
  setChoice: (value: string) => void
}) {
  const options = reservationTimes(value, timezone)
  return (
    <Field label={label}>
      <input
        required
        type="datetime-local"
        value={value}
        onChange={(e) => {
          setValue(e.target.value)
          setChoice('')
        }}
      />
      {value && options.length === 0 && <small>Esta hora no existe en la zona seleccionada.</small>}
      {options.length > 1 && (
        <select
          required
          aria-label={`Desplazamiento de ${label}`}
          value={choice}
          onChange={(e) => setChoice(e.target.value)}
        >
          <option value="">Elige el desplazamiento de esta hora repetida</option>
          {options.map((option) => (
            <option key={option} value={option}>
              {option}
            </option>
          ))}
        </select>
      )}
    </Field>
  )
}

function ShiftEditor({
  branch,
  timezone,
  onClose,
  onSaved,
}: {
  branch: number
  timezone: string
  onClose: () => void
  onSaved: (from: string, to: string) => void
}) {
  const client = useQueryClient()
  const [search, setSearch] = useState('')
  const debounced = useDebounce(search)
  const [page, setPage] = useState(1)
  const [employee, setEmployee] = useState<Staff | null>(null)
  const [start, setStart] = useState('')
  const [end, setEnd] = useState('')
  const [startChoice, setStartChoice] = useState('')
  const [endChoice, setEndChoice] = useState('')
  const [reason, setReason] = useState('')
  const operation = useOperation('employee-shifts', async () => {
    await client.invalidateQueries({ queryKey: ['employee-shifts'] })
    onSaved(start.slice(0, 10), end.slice(0, 10))
  })
  const q = useQuery({
    queryKey: ['shift-employees', branch, debounced, page],
    queryFn: ({ signal }) =>
      api<CatalogPage<Staff>>(
        `employee-shifts/employees?${new URLSearchParams({ branch_id: String(branch), search: debounced, page: String(page) })}`,
        { signal },
      ),
    staleTime: Infinity,
    gcTime: 0,
    retry: false,
    refetchOnWindowFocus: false,
    refetchOnReconnect: false,
  })
  const starts = reservationTimes(start, timezone)
  const ends = reservationTimes(end, timezone)
  const startsAt = starts.length === 1 ? starts[0] : starts.includes(startChoice) ? startChoice : ''
  const endsAt = ends.length === 1 ? ends[0] : ends.includes(endChoice) ? endChoice : ''
  return (
    <Modal title="Programar turno" onClose={onClose} locked={operation.locked}>
      <ErrorNotice error={q.error ?? operation.error} />
      <OperationNotice uncertain={operation.uncertain} />
      <form
        className="form-stack"
        onSubmit={(e) => {
          e.preventDefault()
          if (!employee || !startsAt || !endsAt) return
          operation.send({
            branch_id: branch,
            employee_id: employee.id,
            employee_revision: employee.employee_revision,
            expected_timezone: timezone,
            starts_at: startsAt,
            ends_at: endsAt,
            reason,
          })
        }}
      >
        <fieldset className="form-stack" disabled={operation.locked}>
          <p>Turno futuro de hasta 24 horas, dentro de los próximos 366 días. Zona: {timezone}.</p>
          <Field label="Buscar empleado para turno">
            <input
              maxLength={80}
              value={search}
              onChange={(e) => {
                setSearch(e.target.value)
                setPage(1)
              }}
            />
          </Field>
          {q.data && !q.error && (
            <>
              <Field label="Empleado del turno">
                <select
                  value={employee?.id ?? ''}
                  onChange={(e) =>
                    setEmployee(q.data.data.find((s) => s.id === Number(e.target.value)) ?? null)
                  }
                >
                  <option value="">Selecciona un empleado</option>
                  {employee && !q.data.data.some((s) => s.id === employee.id) && (
                    <option value={employee.id}>{employee.name} · seleccionado</option>
                  )}
                  {q.data.data.map((s) => (
                    <option key={s.id} value={s.id}>
                      {s.name}
                    </option>
                  ))}
                </select>
              </Field>
              <Pagination
                meta={q.data.meta}
                onPage={setPage}
                pending={q.isFetching || operation.locked}
              />
            </>
          )}
          <button
            type="button"
            disabled={q.isFetching}
            onClick={() => {
              operation.reset()
              setEmployee(null)
              void q.refetch()
            }}
          >
            Actualizar empleados disponibles
          </button>
          <TimeField
            label="Inicio del turno"
            value={start}
            setValue={setStart}
            timezone={timezone}
            choice={startChoice}
            setChoice={setStartChoice}
          />
          <TimeField
            label="Fin del turno"
            value={end}
            setValue={setEnd}
            timezone={timezone}
            choice={endChoice}
            setChoice={setEndChoice}
          />
          <Field label="Motivo de programación">
            <textarea
              required
              minLength={3}
              maxLength={250}
              value={reason}
              onChange={(e) => setReason(e.target.value)}
            />
          </Field>
          <button
            type="submit"
            className="button primary"
            disabled={!employee || !startsAt || !endsAt || q.isFetching}
          >
            Guardar turno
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

function CancelShift({ shift, onClose }: { shift: Shift; onClose: () => void }) {
  const client = useQueryClient()
  const [reason, setReason] = useState('')
  const operation = useOperation(`employee-shifts/${shift.id}/cancel`, async () => {
    await client.invalidateQueries({ queryKey: ['employee-shifts'] })
    onClose()
  })
  return (
    <Modal title="Cancelar turno programado" onClose={onClose} locked={operation.locked}>
      <ErrorNotice error={operation.error} />
      <OperationNotice uncertain={operation.uncertain} />
      <form
        className="form-stack"
        onSubmit={(e) => {
          e.preventDefault()
          operation.send({ revision: shift.revision, reason })
        }}
      >
        <p>
          {shift.employee_name}. Solo se puede cancelar antes del inicio; el turno original se
          conserva.
        </p>
        <fieldset className="form-stack" disabled={operation.locked}>
          <Field label="Motivo de cancelación del turno">
            <textarea
              required
              minLength={3}
              maxLength={250}
              value={reason}
              onChange={(e) => setReason(e.target.value)}
            />
          </Field>
          <button className="button danger" type="submit">
            Confirmar cancelación del turno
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
