import { ApiError } from '../../lib/api'

export async function captureDeviceApi<T>(
  path: string,
  body?: FormData | Record<string, unknown>,
  signal?: AbortSignal,
): Promise<T> {
  try {
    const response = await fetch(`/api/v1/capture-public/${path}`, {
      method: body ? 'POST' : 'GET',
      credentials: 'include',
      signal,
      headers: {
        Accept: 'application/json',
        ...(body && !(body instanceof FormData) ? { 'Content-Type': 'application/json' } : {}),
      },
      ...(body ? { body: body instanceof FormData ? body : JSON.stringify(body) } : {}),
    })
    const result = await response.json().catch(() => ({}))
    if (!response.ok)
      throw new ApiError(
        response.status,
        result.message ?? 'No se pudo completar la captura.',
        result.errors ?? {},
      )
    return result as T
  } catch (e) {
    if (e instanceof ApiError || (e instanceof DOMException && e.name === 'AbortError')) throw e
    throw new ApiError(0, 'No hay conexion. Reintenta el mismo envio.')
  }
}
