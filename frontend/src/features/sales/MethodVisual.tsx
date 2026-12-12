import { Banknote, Landmark, CreditCard, WalletCards } from 'lucide-react'
import type { PaymentMethod } from './types'
export const methodColors = {
  ocean: '#1769bd',
  emerald: '#128568',
  amber: '#ac6a16',
  violet: '#7552ba',
  slate: '#53657a',
}
export function MethodVisual({ method }: { method: PaymentMethod }) {
  const icons = {
    banknote: Banknote,
    landmark: Landmark,
    'credit-card': CreditCard,
    wallet: WalletCards,
  }
  const Icon = icons[method.configuration?.icon ?? (method.kind === 'cash' ? 'banknote' : 'wallet')]
  return <Icon size={18} color={methodColors[method.configuration?.color ?? 'ocean']} />
}
