import { useState } from 'react'
import { Field } from '../../components/ui'
import { formatMoney } from '../../lib/money'

export type FinancialDay = {
  day: string
  billed: string
  received: string
  reversed: string
  net_received: string
}
const series = {
  billed: 'Documentado',
  received: 'Recibido',
  reversed: 'Revertido',
  net_received: 'Recibido neto',
}
export function CloudFinancialEvolution({
  currency,
  days,
}: {
  currency: string
  days: FinancialDay[]
}) {
  const [metric, setMetric] = useState<keyof typeof series>('net_received')
  // Numeric conversion is only for SVG geometry. Financial values remain server decimals.
  const max = Math.max(0, ...days.map((day) => Math.abs(Number(day[metric]))))
  const x = (i: number) => 20 + (days.length === 1 ? 280 : (560 * i) / (days.length - 1))
  const y = (amount: string) => 100 - (max ? (85 * Number(amount)) / max : 0)
  return (
    <article className="panel" aria-label={`Evolucion financiera ${currency}`}>
      <h3>Evolucion diaria · {currency}</h3>
      <Field label={`Serie financiera ${currency}`}>
        <select value={metric} onChange={(e) => setMetric(e.target.value as keyof typeof series)}>
          {Object.entries(series).map(([key, label]) => (
            <option value={key} key={key}>
              {label}
            </option>
          ))}
        </select>
      </Field>
      <p>
        Documentos por emision; pagos y reversiones por fecha declarada. El neto diario puede ser
        negativo. Sin conversion entre monedas ni reconstruccion de saldos historicos.
      </p>
      {max === 0 ? (
        <p>Sin importes en la serie seleccionada durante el periodo.</p>
      ) : (
        <svg
          viewBox="0 0 600 200"
          style={{ width: '100%', maxHeight: 240 }}
          role="img"
          aria-label={`${series[metric]} diario en ${currency}`}
        >
          <line x1="20" x2="580" y1="100" y2="100" stroke="currentColor" opacity="0.3" />
          <polyline
            points={days.map((day, i) => `${x(i)},${y(day[metric])}`).join(' ')}
            fill="none"
            stroke="#1673c9"
            strokeWidth="2"
          />
          {days.map((day, i) => (
            <circle
              key={day.day}
              cx={x(i)}
              cy={y(day[metric])}
              r="3"
              fill={Number(day[metric]) < 0 ? '#c54538' : '#1673c9'}
            >
              <title>
                {day.day}: {formatMoney(day[metric], currency)}
              </title>
            </circle>
          ))}
          <text x="20" y="198" fill="currentColor" fontSize="12">
            {days[0]?.day}
          </text>
          <text x="580" y="198" textAnchor="end" fill="currentColor" fontSize="12">
            {days.at(-1)?.day}
          </text>
        </svg>
      )}
      <details>
        <summary>Ver importes diarios exactos · {currency}</summary>
        <div className="table-scroll">
          <table aria-label={`Importes diarios ${currency}`}>
            <thead>
              <tr>
                <th>Fecha</th>
                {Object.values(series).map((label) => (
                  <th key={label}>{label}</th>
                ))}
              </tr>
            </thead>
            <tbody>
              {days.map((day) => (
                <tr key={day.day}>
                  <td>{day.day}</td>
                  {(Object.keys(series) as (keyof typeof series)[]).map((key) => (
                    <td key={key}>{formatMoney(day[key], currency)}</td>
                  ))}
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </details>
    </article>
  )
}
