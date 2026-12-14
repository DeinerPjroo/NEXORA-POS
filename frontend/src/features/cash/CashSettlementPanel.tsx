import { useEffect } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { RefreshCw } from 'lucide-react'
import { Link } from 'react-router-dom'
import { api } from '../../lib/api'
import { formatMoney } from '../../lib/money'
import { ErrorNotice, Loading } from '../../components/ui'
import { useSession } from '../auth/SessionProvider'
import type { CashSession } from '../operations/types'

type Settlement = {
  collections: {
    applied: string
    refunded: string
    net: string
    payment_count: number
    sale_count: number
    partial: { payment_count: number; sale_count: number; amount: string }
    mixed: { payment_count: number; sale_count: number; amount: string }
  }
  session_revision: number
  currency: string
  as_of: string
  basis: string
  physical: {
    opening: string
    income: string
    expense: string
    calculated_expected: string
    recorded_expected: string
    matches_ledger: boolean
  }
  methods: {
    code: string
    name: string | null
    kind: string
    applied: string
    refunded: string
    net: string
    payment_count: number
    refund_count: number
    review_counts_current: Record<string, number>
    tips: {
      applied_known: string
      refunded_known: string
      net_known: string
      payments_without_allocation: number
      refunds_without_allocation: number
    }
  }[]
  pending_verification: { count: number; amount: string }
  custody_current: {
    basis: 'branch_current'
    as_of: string
    float_held: string
    customer_cash_pending: string
    accounts_with_float: number
    collections_pending: number
  } | null
  movement_breakdown: { category: string; direction: string; amount: string; count: number }[]
}
const movementNames: Record<string, string> = {
  sale_collections: 'Cobros de ventas en efectivo',
  sale_refunds: 'Devoluciones de ventas desde caja',
  courier_remittances: 'Cobros entregados por repartidores',
  courier_advances: 'Fondos entregados a repartidores',
  courier_returns: 'Fondos devueltos por repartidores',
  other_income: 'Otras entradas registradas',
  other_expense: 'Otras salidas registradas',
}
const reviewNames: Record<string, string> = {
  pending: 'Sin conciliar',
  matched: 'Conciliados',
  difference: 'Con diferencia',
  stale: 'Revision desactualizada',
}
export function CashSettlementPanel({
  session,
  paused,
}: {
  session: CashSession
  paused: boolean
}) {
  const { session: identity, screenBlocked } = useSession()
  const client = useQueryClient()
  const query = useQuery({
    queryKey: ['cash-settlement', identity?.company.id, identity?.user.id, session.id],
    queryFn: ({ signal }) =>
      api<{ data: Settlement }>(`cash/sessions/${session.id}/settlement`, { signal }),
    enabled: !paused && !screenBlocked,
    refetchInterval: paused || screenBlocked || session.status === 'closed' ? false : 5000,
  })
  useEffect(() => {
    if (
      !paused &&
      !screenBlocked &&
      query.data &&
      query.data.data.session_revision !== session.revision
    )
      void client.invalidateQueries({ queryKey: ['cash-session', String(session.id)] })
  }, [paused, screenBlocked, query.data, session.id, session.revision, client])
  if (screenBlocked) return null
  return (
    <section className="panel cash-ledger" aria-label="Resumen de cobros de caja">
      <div className="panel-heading">
        <h2>Cobros y efectivo</h2>
        <button
          type="button"
          className="button secondary"
          disabled={paused || query.isFetching}
          onClick={() => void query.refetch()}
        >
          <RefreshCw size={16} />
          Actualizar resumen
        </button>
      </div>
      {query.isPending && <Loading />}
      <ErrorNotice error={query.error} />
      {query.data && !query.error && (
        <>
          <p className="small muted">
            Pagos y devoluciones registrados en esta sesion. Las devoluciones de otras sesiones no
            reescriben este desglose.
          </p>
          <div className="cash-session-metrics">
            <section>
              <span>
                Total cobrado registrado ({query.data.data.collections.payment_count} pagos)
              </span>
              <strong>{formatMoney(query.data.data.collections.applied, session.currency)}</strong>
            </section>
            <section>
              <span>Devoluciones registradas aqui</span>
              <strong>{formatMoney(query.data.data.collections.refunded, session.currency)}</strong>
            </section>
            <section>
              <span>Cobros menos devoluciones de esta sesion</span>
              <strong>{formatMoney(query.data.data.collections.net, session.currency)}</strong>
            </section>
          </div>
          <details>
            <summary>Abonos y combinacion de metodos</summary>
            <div className="cash-session-metrics">
              <section>
                <span>
                  No completaban el total original (
                  {query.data.data.collections.partial.payment_count} pagos)
                </span>
                <strong>
                  {formatMoney(query.data.data.collections.partial.amount, session.currency)}
                </strong>
              </section>
              <section>
                <span>
                  Con otro metodo ya registrado ({query.data.data.collections.mixed.payment_count}{' '}
                  pagos)
                </span>
                <strong>
                  {formatMoney(query.data.data.collections.mixed.amount, session.currency)}
                </strong>
              </section>
            </div>
            <p className="small muted">
              Cada cobro se compara con los pagos anteriores de su venta. Los abonos futuros no
              cambian esta clasificacion. Ambos grupos pueden coincidir; no se suman al total ni
              equivalen al estado actual de la cuenta.
            </p>
          </details>
          <div className="cash-session-metrics">
            <section>
              <span>Entradas fisicas</span>
              <strong>{formatMoney(query.data.data.physical.income, session.currency)}</strong>
            </section>
            <section>
              <span>Salidas fisicas, incluidas devoluciones</span>
              <strong>{formatMoney(query.data.data.physical.expense, session.currency)}</strong>
            </section>
            <section>
              <span>Efectivo esperado registrado</span>
              <strong>
                {formatMoney(query.data.data.physical.recorded_expected, session.currency)}
              </strong>
            </section>
            <section>
              <span>Pendiente de verificar ({query.data.data.pending_verification.count})</span>
              <strong>
                {formatMoney(query.data.data.pending_verification.amount, session.currency)}
              </strong>
            </section>
          </div>
          {!query.data.data.physical.matches_ledger && (
            <p className="notice error" role="alert">
              El libro de movimientos no coincide con el efectivo esperado registrado. Revisa los
              movimientos antes de continuar.
            </p>
          )}
          <details>
            <summary>Desglose del efectivo por origen</summary>
            <div className="table-wrap">
              <table>
                <thead>
                  <tr>
                    <th>Origen</th>
                    <th>Movimiento</th>
                    <th>Registros</th>
                    <th>Importe</th>
                  </tr>
                </thead>
                <tbody>
                  {query.data.data.movement_breakdown.map((row) => (
                    <tr key={row.category}>
                      <td>{movementNames[row.category] ?? row.category}</td>
                      <td>{row.direction === 'income' ? 'Entrada' : 'Salida'}</td>
                      <td>{row.count}</td>
                      <td>{formatMoney(row.amount, session.currency)}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
            <p className="small muted">
              Solo efectivo que entro o salio de esta caja. No representa el dinero que permanece en
              custodia del repartidor ni duplica las ventas al recibir una entrega.
            </p>
          </details>
          <div className="table-wrap">
            <table>
              <thead>
                <tr>
                  <th>Metodo registrado</th>
                  <th>Aplicado</th>
                  <th>Devuelto aqui</th>
                  <th>Neto de esta sesion</th>
                  <th>Conciliacion actual</th>
                  <th>Propina desglosada</th>
                </tr>
              </thead>
              <tbody>
                {query.data.data.methods.map((method, index) => (
                  <tr key={index}>
                    <td>
                      {method.name ?? method.code}
                      <small className="table-secondary muted">
                        {' '}
                        {method.kind === 'cash' ? 'Caja fisica' : 'No efectivo'}
                      </small>
                    </td>
                    <td>{formatMoney(method.applied, session.currency)}</td>
                    <td>{formatMoney(method.refunded, session.currency)}</td>
                    <td>{formatMoney(method.net, session.currency)}</td>
                    <td>
                      {method.kind === 'cash'
                        ? 'Arqueo de caja'
                        : Object.entries(method.review_counts_current)
                            .map(([state, count]) => `${reviewNames[state] ?? state}: ${count}`)
                            .join(' | ') || 'Sin pagos de esta sesion'}
                    </td>
                    <td>
                      {method.payment_count === method.tips.payments_without_allocation &&
                      method.refund_count === method.tips.refunds_without_allocation ? (
                        <span>Propina no disponible: sin desglose.</span>
                      ) : (
                        <>
                          <span>
                            Cobrada: {formatMoney(method.tips.applied_known, session.currency)}
                          </span>
                          <small className="table-secondary">
                            Devuelta: {formatMoney(method.tips.refunded_known, session.currency)} ·
                            Neto conocido: {formatMoney(method.tips.net_known, session.currency)}
                          </small>
                        </>
                      )}
                      {(method.tips.payments_without_allocation > 0 ||
                        method.tips.refunds_without_allocation > 0) && (
                        <small className="table-secondary muted">
                          Sin desglose: {method.tips.payments_without_allocation} pagos /{' '}
                          {method.tips.refunds_without_allocation} devoluciones; excluidos de estas
                          propinas.
                        </small>
                      )}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          <p className="small muted">
            Los pagos no efectivos y las solicitudes pendientes no aumentan el efectivo del cajon.
            La conciliacion es una declaracion humana actual, independiente del cierre y de la
            aprobacion previa; no confirma movimientos con el banco.
          </p>
          <Link
            className="button secondary"
            to={`/ventas/historial?cash_session_id=${session.id}&method_kind=non_cash`}
          >
            Revisar pagos no efectivos de esta caja
          </Link>
          {query.data.data.custody_current && (
            <details>
              <summary>Custodia actual de la sucursal</summary>
              <p className="small muted">
                Consulta actual, incluso al revisar una caja cerrada. No es el saldo historico del
                cierre ni efectivo recibido en el cajon. Actualiza el resumen para consultar de
                nuevo.
              </p>
              <div className="cash-session-metrics">
                <section>
                  <span>
                    Fondos aun con repartidores (
                    {query.data.data.custody_current.accounts_with_float})
                  </span>
                  <strong>
                    {formatMoney(query.data.data.custody_current.float_held, session.currency)}
                  </strong>
                </section>
                <section>
                  <span>
                    Cobros pendientes de entrega (
                    {query.data.data.custody_current.collections_pending})
                  </span>
                  <strong>
                    {formatMoney(
                      query.data.data.custody_current.customer_cash_pending,
                      session.currency,
                    )}
                  </strong>
                </section>
              </div>
            </details>
          )}
        </>
      )}
    </section>
  )
}
