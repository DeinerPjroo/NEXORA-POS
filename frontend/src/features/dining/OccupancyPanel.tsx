import { PaymentIndicators, type PaymentIndicator } from '../sales/PaymentIndicators'
import { formatMoney } from '../../lib/money'
import { useOperationalRealtime } from '../operations/useOperationalRealtime'
import { useEffect, useState, type ReactNode } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import { History, LayoutGrid, RefreshCw, Search } from 'lucide-react'
import { useQuery } from '@tanstack/react-query'
import { api } from '../../lib/api'
import { ErrorNotice, Loading } from '../../components/ui'
import { useCan, useSession } from '../auth/SessionProvider'
import type { DiningRoom } from './types'
import type { DiningSelection, TableChoice } from './session-types'
import { SessionEditor } from './SessionEditor'
import { ReleaseTable } from './ReleaseTable'
import './digital-tables.css'
import { useTablesLayout } from '../studio/useTablesLayout'
import { tablesStyle, type TablesLayout } from '../studio/tables-layout'
import '../studio/tables-layout.css'

type Total = { currency: string; total: string | null; due: string | null; estimated: boolean }
type Occupancy = {
  state: 'available' | 'occupied' | 'paid' | 'billing' | 'reserved' | 'blocked'
  history: { totals: Total[]; label: string } | null
  table: TableChoice
  session: {
    id: number
    revision: number
    guest_count: number | null
    waiter_name: string | null
    opened_at: string
    totals: Total[]
    authors: { id: number; name: string }[]
    opener_name: string
    kitchen: Record<string, number>
    can_release: boolean
    release_block_reason?: string | null
    payment_checks?: PaymentIndicator[]
    paid_occupied: boolean
  } | null
}
export function OccupancyPanel({
  room,
  onSelect,
  digital = false,
  studioPreview,
}: {
  room: DiningRoom
  onSelect?: (selection: DiningSelection) => void
  digital?: boolean
  studioPreview?: TablesLayout
}) {
  const can = useCan()
  const { screenBlocked } = useSession()
  const [view, setView] = useState<'compact' | 'detailed' | 'touch' | 'plan'>(
    onSelect ? 'compact' : 'detailed',
  )
  const navigate = useNavigate()
  const [filter, setFilter] = useState<'all' | 'available' | 'occupied'>('all')
  const [search, setSearch] = useState('')
  const [opening, setOpening] = useState<TableChoice | null>(null)
  const [releasing, setReleasing] = useState<{
    session: NonNullable<Occupancy['session']>
    label: string
  } | null>(null)
  const layout = useTablesLayout(digital, !!opening || !!releasing, studioPreview)
  const frozen = !!opening || !!releasing || screenBlocked
  const live = useOperationalRealtime(String(room.branch_id), !!studioPreview || frozen, 'dining')
  useOperationalRealtime(String(room.branch_id), !!studioPreview || frozen, 'payments')
  const [clock, setClock] = useState(Date.now())
  useEffect(() => {
    if (screenBlocked || studioPreview) return
    const timer = setInterval(() => setClock(Date.now()), 30000)
    return () => clearInterval(timer)
  }, [screenBlocked, studioPreview])
  const query = useQuery({
    queryKey: ['dining-occupancy', room.id, room.branch_id, !!layout?.options.history],
    queryFn: ({ signal }) =>
      api<{ data: Occupancy[]; as_of: string }>(
        'dining-rooms/' + room.id + '/occupancy' + (layout?.options.history ? '?history=1' : ''),
        { signal },
      ),
    enabled: !frozen,
    refetchInterval: studioPreview || frozen ? false : 5000,
  })
  const entries = query.data?.data ?? []
  const occupied = entries.filter((entry) => entry.session).length
  const visible = entries.filter(
    (entry) =>
      (filter === 'all' ||
        (filter === 'available' ? entry.state === 'available' : !!entry.session)) &&
      entry.table.name.toLocaleLowerCase().includes(search.trim().toLocaleLowerCase()),
  )
  if (screenBlocked) return null
  return (
    <section
      className={'panel dining-layout' + (digital ? ' digital-floor' : '')}
      data-view={view}
      data-fixed-columns={!!layout?.tokens.columns}
      data-studio-tables={!!layout}
      data-studio-symbol={layout?.options.symbol}
      data-studio-capacity={layout?.options.capacity}
      style={
        layout
          ? tablesStyle({
              ...layout,
              tokens: {
                ...layout.tokens,
                card_width:
                  view === 'compact'
                    ? Math.min(layout.tokens.card_width, 170)
                    : layout.tokens.card_width,
                card_height:
                  view === 'compact'
                    ? Math.min(layout.tokens.card_height, 150)
                    : view === 'touch'
                      ? Math.max(layout.tokens.card_height, 260)
                      : layout.tokens.card_height,
              },
            })
          : undefined
      }
    >
      {digital && (
        <>
          <div className="digital-table-toolbar">
            <div className="digital-floor-heading">
              <div>
                <span className="digital-floor-eyebrow">MAPA DE MESAS</span>
                <strong>{room.name}</strong>
                <small role="status">
                  {studioPreview
                    ? 'Vista previa'
                    : frozen
                      ? 'Pausada'
                      : live
                        ? 'En vivo'
                        : 'Auto 5 s'}
                  <span className="table-update-time">
                    {query.data && ` · ${new Date(query.data.as_of).toLocaleTimeString('es-CO')}`}
                  </span>
                  {query.error && ' · Sin actualizar'}
                </small>
              </div>
              <button
                type="button"
                className="digital-refresh"
                disabled={query.isFetching}
                onClick={() => void query.refetch()}
                aria-label="Actualizar ocupación"
              >
                <RefreshCw size={15} className={query.isFetching ? 'spin' : undefined} />
                <span>
                  {query.isFetching ? 'Actualizando' : query.error ? 'Reintentar' : 'Actualizar'}
                </span>
              </button>
            </div>
            <div className="digital-floor-filters" role="group" aria-label="Filtrar ocupación">
              {(['all', 'available', 'occupied'] as const).map((value, index) => (
                <button
                  type="button"
                  key={value}
                  data-state={value}
                  aria-pressed={filter === value}
                  onClick={() => setFilter(value)}
                >
                  <span>{['Todas', 'Libres', 'Ocupadas'][index]}</span>
                  <strong>
                    {query.data
                      ? [
                          entries.length,
                          entries.filter((e) => e.state === 'available').length,
                          occupied,
                        ][index]
                      : '—'}
                  </strong>
                </button>
              ))}
            </div>
            <label className="table-view-picker">
              <span className="sr-only">Vista de mesas</span>
              <select
                aria-label="Vista de mesas"
                value={view}
                onChange={(event) => setView(event.target.value as typeof view)}
              >
                <option value="compact">Compacta</option>
                <option value="detailed">Detallada</option>
                <option value="touch">Tactil</option>
                <option value="plan">Plano</option>
              </select>
            </label>
            <label className="digital-table-search">
              <Search size={15} />
              <input
                aria-label="Buscar mesa"
                value={search}
                onChange={(event) => setSearch(event.target.value)}
                placeholder="Buscar mesa por nombre o número…"
              />
            </label>
            <Link
              className="table-history-link"
              to="/salones/atenciones"
              aria-label="Historial de atenciones"
              title="Historial de atenciones"
            >
              <History size={15} />
            </Link>
          </div>
        </>
      )}
      <div className="dining-layout-heading">
        <div>
          <h2>Atención en mesas</h2>
          <p className="muted">Ocupación actual · Una atención puede agrupar varias mesas.</p>
        </div>
        <button className="button secondary" onClick={() => void query.refetch()}>
          Actualizar ocupación
        </button>
      </div>
      <ErrorNotice error={query.error} />
      {query.isPending ? (
        <Loading />
      ) : (
        <div className="dining-occupancy-grid">
          {digital &&
            view === 'plan' &&
            room.objects.map((object) => (
              <span
                aria-hidden="true"
                className="operational-floor-object"
                key={object.id}
                style={{
                  left: object.x * 2,
                  top: object.y * 2,
                  width: object.width * 2,
                  height: object.height * 2,
                  background: object.color,
                  transform: `rotate(${object.rotation}deg)`,
                }}
              >
                {object.label}
              </span>
            ))}
          {(digital ? visible : entries).map((entry) => {
            const { table, session } = entry
            return digital ? (
              <DigitalTable
                key={table.id}
                entry={entry}
                layout={layout}
                view={view}
                clock={clock}
                selectable={Boolean(onSelect)}
                canSeeOrders={can('orders.view')}
                onRelease={
                  session && can('dining.operate') && !studioPreview
                    ? () => setReleasing({ session, label: table.name })
                    : undefined
                }
                disabled={
                  !session &&
                  (!can('dining.operate') ||
                    !room.is_active ||
                    !room.branch.is_active ||
                    entry.state === 'reserved' ||
                    entry.state === 'blocked')
                }
                onClick={() => {
                  if (studioPreview) return
                  if (!session) {
                    setOpening(structuredClone(table))
                    return
                  }
                  if (onSelect)
                    onSelect({
                      id: session.id,
                      revision: session.revision,
                      branch_id: room.branch_id,
                      label: table.name + ' · Atención #' + session.id,
                    })
                  else navigate('/salones/atenciones/' + session.id)
                }}
              />
            ) : (
              <article className="dining-occupancy-card" key={table.id} data-state={entry.state}>
                <div>
                  <strong>{table.name}</strong>
                  <span className={'pill ' + (session ? 'neutral' : 'green')}>
                    {stateLabels[entry.state]}
                  </span>
                </div>
                {session && (
                  <>
                    <strong>
                      {session.totals
                        .map((g) =>
                          g.total === null
                            ? 'Total no disponible'
                            : formatMoney(g.total, g.currency),
                        )
                        .join(' · ') || 'Sin pedido visible'}
                    </strong>
                    <p>
                      <PaymentIndicators checks={session.payment_checks} />
                      Registro:{' '}
                      {session.authors.map((a) => a.name).join(', ') || session.opener_name}
                    </p>
                  </>
                )}
                <p>
                  {table.capacity} plazas{session && ' · Atención #' + session.id}
                </p>
                {session ? (
                  <>
                    <p className="muted">
                      {session.guest_count ?? 'Sin registrar'} personas en la atención ·{' '}
                      {session.waiter_name ?? 'Sin mesero asignado'}
                    </p>
                    <Link className="button secondary" to={'/salones/atenciones/' + session.id}>
                      Ver atención #{session.id}
                    </Link>
                    {onSelect && (
                      <button
                        type="button"
                        className="button primary"
                        onClick={() =>
                          onSelect({
                            id: session.id,
                            revision: session.revision,
                            branch_id: room.branch_id,
                            label: table.name + ' · Atención #' + session.id,
                          })
                        }
                      >
                        Seleccionar {table.name}
                      </button>
                    )}
                  </>
                ) : (
                  can('dining.operate') &&
                  room.is_active &&
                  room.branch.is_active && (
                    <button
                      className="button primary"
                      onClick={() => setOpening(structuredClone(table))}
                      aria-label={'Ocupar ' + table.name}
                    >
                      Ocupar mesa
                    </button>
                  )
                )}
              </article>
            )
          })}
        </div>
      )}
      {digital && !query.isPending && !query.error && !visible.length && (
        <p className="digital-floor-empty">
          <LayoutGrid size={22} />
          No hay mesas para este filtro.
        </p>
      )}
      {!digital && (
        <Link className="text-button" to="/salones/atenciones">
          Historial de atenciones
        </Link>
      )}
      {releasing && (
        <ReleaseTable
          key={releasing.session.id}
          session={releasing.session}
          label={releasing.label}
          blockedReason={
            releasing.session.can_release
              ? null
              : (releasing.session.release_block_reason ??
                'Hay pedidos sin cobrar o saldo pendiente. Cobra o cancela los pedidos antes de liberar la mesa.')
          }
          onClose={() => setReleasing(null)}
        />
      )}
      {opening && (
        <SessionEditor
          branchId={room.branch_id}
          initialTable={opening}
          onClose={() => setOpening(null)}
          onSaved={
            onSelect
              ? (session) =>
                  onSelect({
                    id: session.id,
                    revision: session.revision,
                    branch_id: session.branch_id,
                    label:
                      session.tables
                        .filter((t) => !t.released_at)
                        .map((t) => t.table_name)
                        .join(', ') +
                      ' · Atención #' +
                      session.id,
                  })
              : undefined
          }
        />
      )}
    </section>
  )
}

const stateLabels = {
  available: 'Desocupada',
  occupied: 'Ocupada',
  paid: 'Pagada · pendiente de liberar',
  billing: 'Cuenta pendiente',
  reserved: 'Reservada',
  blocked: 'Inactiva · no operativa',
}
function DigitalTable({
  entry,
  selectable,
  canSeeOrders,
  onRelease,
  disabled,
  onClick,
  layout,
  view,
  clock,
}: {
  entry: Occupancy
  selectable: boolean
  canSeeOrders: boolean
  onRelease?: () => void
  disabled: boolean
  onClick: () => void
  layout: TablesLayout | null
  view: string
  clock: number
}) {
  const { table, session, history } = entry
  const free = entry.state === 'available'
  const options = layout?.options
  const authors = session?.authors ?? []
  const totalText = (g: Total) =>
    g.total === null ? 'Total no disponible' : formatMoney(g.total, g.currency)
  const elapsed = session
    ? Math.max(0, Math.floor((clock - Date.parse(session.opened_at)) / 60000))
    : 0
  const kitchenLabels: Record<string, string> = {
    new: 'Nuevas',
    preparing: 'Preparando',
    ready: 'Listas',
    delivered: 'Entregadas',
    cancelled: 'Canceladas',
  }
  const fields: Record<string, ReactNode> = {
    capacity: session
      ? session.guest_count === null
        ? 'Personas sin registrar'
        : `${session.guest_count} personas`
      : `${table.capacity} plazas`,
    waiter: session?.waiter_name ? `Mesero: ${session.waiter_name}` : null,
    elapsed: session ? `${elapsed} min de atencion` : null,
    kitchen:
      session && Object.keys(session.kitchen).length
        ? Object.entries(session.kitchen)
            .map(([state, count]) => `${kitchenLabels[state] ?? state}: ${count}`)
            .join(' · ')
        : null,
    due: session?.totals
      .filter((g) => g.due !== null)
      .map((g) => `Saldo: ${formatMoney(g.due!, g.currency)}`)
      .join(' · '),
    history:
      !session && history?.totals.length
        ? `Historico · ${history.totals.map(totalText).join(' · ')}`
        : null,
  }
  return (
    <article
      className="dining-occupancy-card digital-table"
      data-state={entry.state}
      data-has-total={!!session?.totals.length}
      data-releasable={!!onRelease}
      style={
        view === 'plan'
          ? { position: 'absolute', left: table.x! * 2, top: table.y! * 2 }
          : undefined
      }
    >
      <button
        type="button"
        className="digital-table-hit"
        disabled={disabled}
        onClick={onClick}
        aria-label={
          session
            ? selectable
              ? 'Seleccionar ' + table.name
              : 'Ver atencion #' + session.id
            : 'Ocupar ' + table.name
        }
      >
        <span className="digital-table-top">
          <strong title={table.name}>
            {!free && layout?.options.symbol && <LayoutGrid size={14} />} {table.name}
          </strong>
          <span className="digital-state-dot" />
        </span>
        {free && (
          <span className="digital-table-symbol" aria-hidden="true">
            <i />
            <b>{table.name.match(/\d+/)?.[0]?.padStart(2, '0') ?? <LayoutGrid size={22} />}</b>
            <i />
          </span>
        )}
        <span className="digital-table-state">{stateLabels[entry.state]}</span>
        {!free && (
          <>
            <span className="digital-table-total">
              {session
                ? session.totals.length
                  ? session.totals.map((g) => (
                      <strong key={g.currency}>
                        {totalText(g)}
                        {g.estimated && (
                          <small title="Total estimado" aria-label="estimado">
                            {' '}
                            est.
                          </small>
                        )}
                      </strong>
                    ))
                  : canSeeOrders
                    ? 'Sin productos'
                    : 'Importe restringido'
                : 'Sin pedido activo'}
            </span>
            <span
              className="digital-table-author"
              title={authors.map((a) => a.name).join(', ') || session?.opener_name}
            >
              {session
                ? authors.length
                  ? `Registro: ${authors.map((a) => a.name).join(', ')}`
                  : `Abrio mesa: ${session.opener_name}`
                : 'Lista para una nueva atencion'}
            </span>
            <PaymentIndicators checks={session?.payment_checks} />
            <span className="digital-table-facts">
              {(layout?.field_order ?? ['capacity'])
                .filter((key) => options?.[key as keyof typeof options] ?? key === 'capacity')
                .map((key) =>
                  fields[key] ? (
                    <span key={key} title={String(fields[key])}>
                      {fields[key]}
                    </span>
                  ) : null,
                )}
            </span>
          </>
        )}
      </button>
      {onRelease && (
        <button
          type="button"
          className="digital-table-release"
          aria-label={`Liberar ${table.name}`}
          onClick={onRelease}
        >
          Liberar mesa
        </button>
      )}
    </article>
  )
}
