import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { api } from '../../lib/api'
import { ErrorNotice } from '../../components/ui'
import { Pagination } from '../catalog/catalog-ui'
import type { CatalogPage } from '../catalog/types'

type Entry = {
  id: number
  sale_id: number
  kind: 'earn' | 'reverse'
  points: string
  created_at: string
}

export function CustomerPoints({ customerId, timezone }: { customerId: number; timezone: string }) {
  const [page, setPage] = useState(1)
  const q = useQuery({
    queryKey: ['customer-points', customerId, page],
    queryFn: ({ signal }) =>
      api<CatalogPage<Entry> & { balance: string }>(
        `customers/${customerId}/loyalty?page=${page}`,
        { signal },
      ),
  })
  return (
    <section aria-label="Puntos del cliente">
      <h3>Puntos registrados</h3>
      <p>
        Se acreditan al saldar una venta vinculada a la libreta. Cualquier devolución revierte todos
        los puntos de esa venta. El canje todavía no está habilitado; los puntos no son dinero.
      </p>
      <ErrorNotice error={q.error} />
      {q.data && !q.error && (
        <>
          <strong>Saldo de puntos: {q.data.balance}</strong>
          <div className="table-scroll">
            <table aria-label="Movimientos de puntos">
              <thead>
                <tr>
                  <th>Movimiento</th>
                  <th>Puntos</th>
                  <th>Venta</th>
                  <th>Fecha</th>
                </tr>
              </thead>
              <tbody>
                {q.data.data.map((e) => (
                  <tr key={e.id}>
                    <td>{e.kind === 'earn' ? 'Acumulación' : 'Reversión por devolución'}</td>
                    <td>
                      {e.kind === 'earn' ? '+' : '−'}
                      {e.points}
                    </td>
                    <td>#{e.sale_id}</td>
                    <td>
                      {new Date(e.created_at).toLocaleString('es-CO', { timeZone: timezone })}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          {q.data.data.length === 0 && <p>Sin movimientos de puntos.</p>}
          <Pagination meta={q.data.meta} onPage={setPage} pending={q.isFetching} />
        </>
      )}
    </section>
  )
}
