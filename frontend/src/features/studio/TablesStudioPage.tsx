import { lazy, Suspense } from 'react'
import { Loading } from '../../components/ui'
import { OperationalStudioPage, type SurfaceDefinition } from './OperationalStudioPage'
import {
  compactTablesLayout,
  defaultTablesLayout,
  parseTablesLayout,
  tableBounds,
  type TablesLayout,
} from './tables-layout'
const TerminalTablesPage = lazy(() =>
  import('../dining/TerminalTablesPage').then((module) => ({ default: module.TerminalTablesPage })),
)
const labels = {
  columns: 'Columnas (0 automatico)',
  card_width: 'Ancho de mesa',
  card_height: 'Alto de mesa',
  gap: 'Espacio entre mesas',
  radius: 'Esquinas',
  font_size: 'Tamaño del nombre',
}
const definition: SurfaceDefinition<TablesLayout> = {
  surface: 'tables',
  title: 'Diseña Mesas y salones',
  eyebrow: 'NEXORA STUDIO / MESAS',
  description:
    'Diseño general de tarjetas operativas. El plano físico y la ocupación conservan sus datos y permisos.',
  editorName: 'Editor de Mesas',
  previewName: 'Vista previa real de Mesas',
  propertiesName: 'Tarjetas de mesas',
  permission: 'dining.view',
  help: 'El nombre y el estado real siempre permanecen visibles.',
  defaults: defaultTablesLayout,
  parse: parseTablesLayout,
  numbers: Object.fromEntries(
    Object.entries(tableBounds).map(([key, [min, max]]) => [
      key,
      { label: labels[key as keyof typeof labels], min, max },
    ]),
  ),
  colors: {
    available: 'Color libre',
    occupied: 'Color ocupada',
    paid: 'Color pagada y ocupada',
    billing: 'Color cuenta pendiente',
    reserved: 'Color reservada',
    blocked: 'Color inactiva',
  },
  flags: {
    waiter: 'Mesero actual',
    elapsed: 'Tiempo de atencion',
    kitchen: 'Estado de comandas',
    due: 'Saldo pendiente (requiere ventas)',
    history: 'Ultima atencion cerrada en mesas libres',
    capacity: 'Mostrar personas / capacidad',
    symbol: 'Simbolo adicional en mesas ocupadas',
  },
  presets: [
    { name: 'Original', configuration: defaultTablesLayout },
    { name: 'Mesas Compactas', configuration: compactTablesLayout },
  ],
  extra: (config, change) => (
    <div aria-label="Orden de campos de mesa">
      {config.field_order.map((field, index) => (
        <div key={field} className="operation-actions">
          <span>
            {
              {
                capacity: 'Personas',
                waiter: 'Mesero',
                elapsed: 'Tiempo',
                kitchen: 'Cocina',
                due: 'Saldo',
                history: 'Historico',
              }[field]
            }
          </span>
          <button
            type="button"
            disabled={index === 0}
            aria-label={`Subir ${field}`}
            onClick={() => {
              const order = [...config.field_order]
              ;[order[index - 1], order[index]] = [order[index], order[index - 1]]
              change({ ...config, field_order: order })
            }}
          >
            ↑
          </button>
          <button
            type="button"
            disabled={index === config.field_order.length - 1}
            aria-label={`Bajar ${field}`}
            onClick={() => {
              const order = [...config.field_order]
              ;[order[index + 1], order[index]] = [order[index], order[index + 1]]
              change({ ...config, field_order: order })
            }}
          >
            ↓
          </button>
        </div>
      ))}
    </div>
  ),
  render: (config) => (
    <Suspense fallback={<Loading />}>
      <TerminalTablesPage studioPreview={config} />
    </Suspense>
  ),
}
export function TablesStudioPage() {
  return <OperationalStudioPage definition={definition} />
}
