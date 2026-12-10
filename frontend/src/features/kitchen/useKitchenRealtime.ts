import { useOperationalRealtime } from '../operations/useOperationalRealtime'
export function useKitchenRealtime(branchId: string, preview: boolean) {
  return useOperationalRealtime(branchId, preview, 'kitchen')
}
