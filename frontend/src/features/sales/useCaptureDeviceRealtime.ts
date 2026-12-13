import { useEffect, useRef, useState } from 'react'
import { captureDeviceApi } from './capture-device-api'

type Connection =
  | { enabled: false }
  | { enabled: true; key: string; host: string; port: number; scheme: string; channel: string }

// Purpose-only cookie: this connector never uses the employee session or business broadcast auth.
export function useCaptureDeviceRealtime(enabled: boolean, onRefresh: () => void) {
  const [connected, setConnected] = useState(false)
  const [foreground, setForeground] = useState(!document.hidden)
  const refresh = useRef(onRefresh)
  refresh.current = onRefresh
  useEffect(() => {
    const visible = () => setForeground(!document.hidden)
    document.addEventListener('visibilitychange', visible)
    return () => document.removeEventListener('visibilitychange', visible)
  }, [])
  useEffect(() => {
    setConnected(false)
    if (!enabled || !foreground) return
    let disposed = false
    let close: (() => void) | undefined
    const controller = new AbortController()
    void (async () => {
      const config = await captureDeviceApi<Connection>(
        'device/realtime',
        undefined,
        controller.signal,
      )
      if (!config.enabled || disposed) return
      const { default: Pusher } = await import('pusher-js')
      if (disposed) return
      const pusher = new Pusher(config.key, {
        cluster: 'local',
        wsHost: config.host,
        wsPort: config.port,
        wssPort: config.port,
        forceTLS: config.scheme === 'https',
        enabledTransports: ['ws', 'wss'],
        disableStats: true,
        channelAuthorization: {
          endpoint: '/api/v1/capture-public/device/broadcast-auth',
          transport: 'ajax',
          customHandler: (params, callback) => {
            void captureDeviceApi<{ auth: string }>(
              'device/broadcast-auth',
              { socket_id: params.socketId, channel_name: params.channelName },
              controller.signal,
            )
              .then((data) => {
                if (!disposed) callback(null, data)
              })
              .catch((error) => {
                if (!disposed) callback(error, null)
              })
          },
        },
      })
      const channel = pusher.subscribe('private-' + config.channel)
      const wake = () => {
        if (!disposed && !document.hidden) refresh.current()
      }
      channel.bind('pusher:subscription_succeeded', () => {
        if (!disposed) {
          setConnected(true)
          wake()
        }
      })
      channel.bind('pusher:subscription_error', () => {
        if (!disposed) setConnected(false)
      })
      channel.bind('capture.changed', wake)
      pusher.connection.bind('state_change', ({ current }: { current: string }) => {
        if (!disposed && current !== 'connected') setConnected(false)
      })
      const offline = () => {
        setConnected(false)
        pusher.disconnect()
      }
      const online = () => {
        if (!disposed) pusher.connect()
      }
      window.addEventListener('offline', offline)
      window.addEventListener('online', online)
      close = () => {
        window.removeEventListener('offline', offline)
        window.removeEventListener('online', online)
        pusher.unsubscribe('private-' + config.channel)
        pusher.disconnect()
      }
    })().catch(() => {
      if (!disposed) setConnected(false)
    })
    return () => {
      disposed = true
      controller.abort()
      close?.()
    }
  }, [enabled, foreground])
  return connected && enabled && foreground
}
