import { Link } from 'react-router-dom'
import { useCan } from '../auth/SessionProvider'
import { CashTenderKeypad } from '../pos/CashTenderKeypad'
import { ChangeDueDisplay } from '../pos/ChangeDueDisplay'
import { MethodVisual } from '../sales/MethodVisual'
import type { PaymentMethod } from '../sales/types'
import { OperationalStudioPage, type SurfaceDefinition } from './OperationalStudioPage'
import {
  defaultPaymentsLayout,
  paymentBounds,
  parsePaymentsLayout,
  paymentPresentationStyle,
  type PaymentsLayout,
} from './payments-layout'
import '../pos/terminal-checkout.css'

const labels: Record<keyof typeof paymentBounds, string> = {
  method_columns: 'Columnas de metodos',
  method_height: 'Altura minima de metodo',
  font_size: 'Texto de metodos',
  gap: 'Separacion de metodos',
  radius: 'Esquinas de controles',
  change_size: 'Tamano del cambio',
  keypad_font_size: 'Texto del teclado',
}
const samples: PaymentMethod[] = ['Efectivo', 'Transferencia', 'Datafono'].map((name, index) => ({
  id: index + 1,
  name,
  code: `example-${index}`,
  kind: index === 0 ? 'cash' : 'non_cash',
  is_active: true,
  is_system: false,
  revision: 1,
  provenance: 'operator',
}))
function Preview({ config }: { config: PaymentsLayout }) {
  return (
    <fieldset
      disabled
      className="studio-payment-controls studio-payment-preview"
      style={paymentPresentationStyle(config)}
    >
      <legend>Ejemplo visual: no consulta ni registra pagos</legend>
      <div className="digital-payment-methods" role="group" aria-label="Metodos de ejemplo">
        {samples.map((method) => (
          <button key={method.id} type="button" aria-pressed={method.id === 1}>
            <MethodVisual method={method} />
            <span>{method.name}</span>
            <small>Ejemplo</small>
          </button>
        ))}
      </div>
      <div className="payment-tender-dock">
        <label>
          Efectivo recibido de ejemplo
          <input value="10000" readOnly />
        </label>
        <CashTenderKeypad value="10000" onChange={() => {}} />
      </div>
      <ChangeDueDisplay amount="5000" currency="COP" />
      <button className="button primary studio-payment-confirm" type="button">
        Confirmar · ejemplo inactivo
      </button>
    </fieldset>
  )
}
const definition: SurfaceDefinition<PaymentsLayout> = {
  surface: 'payments',
  title: 'Disena los controles de cobro',
  eyebrow: 'NEXORA STUDIO / PAGOS',
  description:
    'Presentacion compartida para cobros y abonos de Terminal. Los datos financieros y permisos permanecen en sus servicios actuales.',
  editorName: 'Editor de cobros',
  previewName: 'Vista previa de controles de cobro',
  propertiesName: 'Metodos, efectivo, cambio y teclado',
  permission: 'studio.view',
  help: 'Solo modifica presentacion. Iconos, colores y orden individuales se configuran en Metodos de pago. No oculta importes, teclado, aprobaciones ni comprobantes obligatorios. En movil se limita la cuadricula a dos columnas.',
  defaults: defaultPaymentsLayout,
  parse: parsePaymentsLayout,
  numbers: Object.fromEntries(
    Object.entries(paymentBounds).map(([key, [min, max]]) => [
      key,
      { label: labels[key as keyof typeof labels], min, max },
    ]),
  ),
  colors: {
    received_color: 'Color del efectivo recibido',
    change_color: 'Color del cambio',
    confirm_color: 'Color de confirmacion',
  },
  presets: [
    { name: 'Original', configuration: defaultPaymentsLayout },
    {
      name: 'Cobro tactil',
      configuration: {
        ...defaultPaymentsLayout,
        tokens: {
          ...defaultPaymentsLayout.tokens,
          method_columns: 2,
          method_height: 80,
          font_size: 16,
          change_size: 52,
          keypad_font_size: 26,
        },
      },
    },
  ],
  render: (config) => <Preview config={config} />,
}
export function PaymentsStudioPage() {
  const can = useCan()
  return (
    <>
      {can('sales.configure') && (
        <Link className="button secondary" to="/ventas/metodos">
          Configurar identidad y orden de metodos
        </Link>
      )}
      <OperationalStudioPage definition={definition} />
    </>
  )
}
