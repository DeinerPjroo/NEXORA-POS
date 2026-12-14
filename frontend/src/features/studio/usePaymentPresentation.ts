import { usePublishedOperationalLayout } from './usePublishedOperationalLayout'
import {
  defaultPaymentsLayout,
  parsePaymentsLayout,
  paymentPresentationStyle,
} from './payments-layout'

export function usePaymentPresentation(enabled: boolean, frozen: boolean) {
  const config = usePublishedOperationalLayout(
    'payments',
    'sales.collect',
    parsePaymentsLayout,
    defaultPaymentsLayout,
    enabled,
    frozen,
  )
  return {
    className: config ? 'studio-payment-controls' : '',
    style: config ? paymentPresentationStyle(config) : undefined,
  }
}
