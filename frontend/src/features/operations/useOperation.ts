import { randomUuid } from '../../lib/uuid'
import { useRef, useState } from 'react'
import { useMutation } from '@tanstack/react-query'
import { api, ApiError } from '../../lib/api'

export function useOperation<T>(
  path: string,
  onSuccess: (result: T) => void | Promise<void>,
  method: 'POST' | 'PUT' | 'DELETE' = 'POST',
) {
  const [key, setKey] = useState(() => randomUuid())
  const last = useRef<Record<string, unknown> | FormData | null>(null)
  const mutation = useMutation({
    mutationFn: (body: Record<string, unknown> | FormData) =>
      api<{ data: T }>(path, { method, body }),
    onSuccess: async (result) => {
      await onSuccess(result.data)
      last.current = null
      setKey(randomUuid())
    },
  })
  const uncertain =
    mutation.error instanceof ApiError &&
    (mutation.error.status === 0 || mutation.error.status >= 500)
  function send(data: Record<string, unknown> | FormData) {
    const body =
      uncertain && last.current
        ? last.current
        : data instanceof FormData
          ? data
          : { ...data, idempotency_key: key }
    if (body instanceof FormData && !uncertain) body.set('idempotency_key', key)
    last.current = body
    mutation.mutate(body)
  }
  return { ...mutation, send, uncertain, locked: mutation.isPending || uncertain }
}
