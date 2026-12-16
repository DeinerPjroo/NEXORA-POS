import { ApiError } from '../../lib/api'
export async function cloudApi<T>(
  path: string,
  options: { method?: string; body?: unknown; signal?: AbortSignal } = {},
): Promise<T> {
  const method = options.method ?? 'GET'
  const multipart = options.body instanceof FormData
  if (method !== 'GET') {
    const csrf = await fetch('/api/v1/cloud/csrf', {
      credentials: 'include',
      headers: { Accept: 'application/json' },
      signal: options.signal,
    })
    if (!csrf.ok) throw new ApiError(csrf.status, 'No se pudo preparar la sesion de plataforma.')
  }
  const token = document.cookie
    .split('; ')
    .find((c) => c.startsWith('NEXORA-CLOUD-XSRF='))
    ?.slice('NEXORA-CLOUD-XSRF='.length)
  const response = await fetch(`/api/v1/cloud/${path}`, {
    method,
    credentials: 'include',
    signal: options.signal,
    headers: {
      Accept: 'application/json',
      ...(method !== 'GET'
        ? {
            ...(!multipart ? { 'Content-Type': 'application/json' } : {}),
            'X-XSRF-TOKEN': decodeURIComponent(token ?? ''),
          }
        : {}),
    },
    ...(options.body !== undefined
      ? { body: multipart ? (options.body as FormData) : JSON.stringify(options.body) }
      : {}),
  })
  if (response.status === 204) return undefined as T
  const data = await response.json().catch(() => ({}))
  if (!response.ok) {
    if (response.status === 401) window.dispatchEvent(new Event('nexora:cloud-unauthorized'))
    throw new ApiError(
      response.status,
      data.message ?? 'No se pudo completar la operacion de plataforma.',
      data.errors ?? {},
    )
  }
  return data as T
}
