import { useState } from 'react'
import {
  Check,
  ChefHat,
  Grid2X2,
  LayoutTemplate,
  Pizza,
  Plus,
  ReceiptText,
  UtensilsCrossed,
} from 'lucide-react'

export const previewTabs = [
  'Terminal POS',
  'Mesas y salones',
  'Cocina KDS',
  'Nexora Payments',
  'Inventario',
  'Nexora Analytics',
  'Nexora Studio',
]
export function ProductPreview({ tab = 'Terminal POS' }: { tab?: string }) {
  const [compact, setCompact] = useState(true)
  return (
    <div
      className={`product-preview ${compact ? 'cm-preview-compact' : ''}`}
      aria-label={`Demostración visual de ${tab}`}
    >
      <div className="cm-preview-top">
        <span>
          <UtensilsCrossed size={13} /> NEXORA{' '}
          <b>{tab === 'Cocina KDS' ? 'KITCHEN' : 'TERMINAL'}</b>
        </span>
        <span className="cm-preview-demo">Datos ficticios</span>
      </div>
      {tab === 'Mesas y salones' ? (
        <>
          <div className="cm-preview-toolbar">
            <b>Salón principal</b>
            <span>12 mesas · vista de ejemplo</span>
          </div>
          <div className="cm-preview-tables">
            {Array.from({ length: 12 }, (_, i) => (
              <div key={i} className={i % 4 === 0 ? 'table-busy' : 'table-free'}>
                <strong>Mesa {String(i + 1).padStart(2, '0')}</strong>
                <Grid2X2 size={22} />
                <span>{i % 4 === 0 ? 'Ocupada · $ 48.000' : 'Desocupada'}</span>
              </div>
            ))}
          </div>
        </>
      ) : tab === 'Cocina KDS' ? (
        <div className="cm-preview-kds">
          {['Nuevas', 'En preparación', 'Terminadas'].map((s, i) => (
            <div key={s}>
              <b className={`kds-head kds-${i}`}>{s}</b>
              {[1, 2].map((n) => (
                <article key={n}>
                  <strong>
                    Mesa {n + i * 2} · #{104 + n}
                  </strong>
                  <small>{n + 1}:30</small>
                  <p>2 × Pizza clásica</p>
                  <p>1 × Limonada</p>
                  <em>Sin cebolla · para mesa</em>
                  <span className={`kds-head kds-${i}`}>
                    {['Recibir', 'Terminar', 'Entregar'][i]}
                  </span>
                </article>
              ))}
            </div>
          ))}
        </div>
      ) : tab === 'Nexora Payments' ? (
        <div className="cm-preview-payment">
          <div>
            <ReceiptText size={25} />
            <p>Cuenta de Mesa 04</p>
            <h3>$ 68.000</h3>
            <p>Pizza clásica × 2</p>
            <p>Limonada × 2</p>
            <small>Ejemplo ficticio. Sin transacción bancaria.</small>
          </div>
          <div>
            <b>Total a pagar</b>
            <h3>$ 68.000</h3>
            <div className="cm-preview-methods">
              <span>Efectivo</span>
              <span>Transferencia</span>
              <span>Datáfono</span>
            </div>
            <p className="received">
              Efectivo recibido <strong>$ 70.000</strong>
            </p>
            <div className="cm-preview-numbers">
              {'123456789C0✓'.split('').map((x) => (
                <span key={x}>{x}</span>
              ))}
            </div>
            <p className="cm-preview-change">
              Cambio a devolver <b>$ 2.000</b>
            </p>
          </div>
        </div>
      ) : tab === 'Inventario' ? (
        <div className="cm-preview-report">
          <div className="cm-preview-toolbar">
            <b>Ingredientes e insumos</b>
            <span>Kardex · Lotes · Costos</span>
          </div>
          <table>
            <thead>
              <tr>
                <th>Ingrediente</th>
                <th>Existencia</th>
                <th>Unidad</th>
                <th>Estado</th>
              </tr>
            </thead>
            <tbody>
              {[
                ['Harina', '25,0', 'kg'],
                ['Queso mozzarella', '12,5', 'kg'],
                ['Salsa de tomate', '8,0', 'L'],
                ['Champiñones', '4,2', 'kg'],
              ].map((r) => (
                <tr key={r[0]}>
                  {r.map((x) => (
                    <td key={x}>{x}</td>
                  ))}
                  <td>
                    <span className="inventory-ok">Disponible</span>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
          <p className="cm-preview-note">Ejemplo de existencias. No conectado a un restaurante.</p>
        </div>
      ) : tab === 'Nexora Analytics' ? (
        <div className="cm-preview-report">
          <div className="cm-preview-toolbar">
            <b>Una mirada a tu operación</b>
            <span>Semana de demostración</span>
          </div>
          <div className="cm-preview-metrics">
            <span>
              Ventas ficticias<strong>$ 3.480.000</strong>
            </span>
            <span>
              Pedidos de ejemplo<strong>64</strong>
            </span>
            <span>
              Ticket ilustrativo<strong>$ 54.375</strong>
            </span>
          </div>
          <svg
            viewBox="0 0 500 140"
            role="img"
            aria-label="Gráfico con datos ficticios de una semana"
          >
            {[62, 85, 70, 105, 95, 125, 115].map((h, i) => (
              <g key={i}>
                <rect
                  x={25 + i * 68}
                  y={135 - h}
                  width="40"
                  height={h}
                  rx="5"
                  fill={i === 5 ? '#1769cb' : '#c9def6'}
                />
              </g>
            ))}
          </svg>
          <div className="cm-preview-week">
            {'L M M J V S D'.split(' ').map((x, i) => (
              <span key={i}>{x}</span>
            ))}
          </div>
        </div>
      ) : (
        <div className="cm-preview-pos">
          <div className="cm-preview-actions">
            {['Mesas', 'Cliente', 'Pedidos', 'Nota', 'Imprimir'].map((x) => (
              <span key={x}>{x}</span>
            ))}
          </div>
          <div className="cm-preview-order">
            <div className="cm-preview-toolbar">
              <b>Mesa 04</b>
              <span>Pedido #104</span>
            </div>
            <div className="cm-preview-line">
              <b>2</b>
              <span>
                Pizza clásica<small>Para mesa · mediana</small>
              </span>
              <strong>$ 56.000</strong>
            </div>
            <div className="cm-preview-line">
              <b>2</b>
              <span>
                Limonada<small>Sin azúcar</small>
              </span>
              <strong>$ 12.000</strong>
            </div>
            <div className="cm-preview-order-bottom">
              <span>
                Total <strong>$ 68.000</strong>
              </span>
              <div>
                <span>
                  <ChefHat size={11} /> Cocina
                </span>
                <span>
                  <Check size={11} /> Cobrar
                </span>
              </div>
            </div>
          </div>
          <div className="cm-preview-categories">
            {['Todos', 'Pizzas', 'Hamburguesas', 'Bebidas'].map((x, i) => (
              <span key={x} className={i === 1 ? 'selected' : ''}>
                {x}
              </span>
            ))}
          </div>
          <div className="cm-preview-products">
            {['Clásica', 'Pepperoni', 'Hawaiana', 'Vegetariana', 'Hamburguesa', 'Limonada'].map(
              (x, i) => (
                <div key={x}>
                  <div className={`food-symbol food-${i}`}>
                    <Pizza size={24} />
                  </div>
                  <b>{x}</b>
                  <span>
                    {i < 4 ? 'Desde $ 28.000' : '$ 12.000'}
                    <Plus size={12} />
                  </span>
                </div>
              ),
            )}
          </div>
        </div>
      )}
      {tab === 'Nexora Studio' && (
        <div className="studio-controls">
          <LayoutTemplate size={16} />
          <span>Vista previa del diseño</span>
          <button onClick={() => setCompact(!compact)}>
            {compact ? 'Probar distribución amplia' : 'Probar distribución compacta'}
          </button>
        </div>
      )}
      <div className="cm-preview-caption">
        Representación del software · datos y precios ficticios · sin conexión a la operación real
      </div>
    </div>
  )
}
