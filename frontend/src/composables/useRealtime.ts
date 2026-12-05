import Echo from 'laravel-echo'
import Pusher from 'pusher-js'
import { onMounted, onUnmounted, ref, watch } from 'vue'
import { useSession } from '../stores/session'
import { api, resource } from '../services/api'
import { refreshInbox, refreshWorkspace } from '../services/query'

export function useRealtime() {
  const session = useSession()
  const live = ref(false)
  const key = import.meta.env.VITE_REVERB_APP_KEY
  let echo: Echo<'reverb'> | undefined
  let timer: ReturnType<typeof setTimeout> | undefined
  let channelRequest: AbortController | undefined
  let reviewTimer: ReturnType<typeof setInterval> | undefined
  let pendingWorkspace = false
  let pendingInbox = false
  let running = false
  let lastCheck = 0

  function refresh(workspace: boolean) {
    pendingWorkspace ||= workspace
    pendingInbox = true
    if (timer || running || !session.user) return
    timer = setTimeout(async () => {
      timer = undefined
      running = true
      const generation = session.revision
      const reset = pendingWorkspace
      pendingWorkspace = false
      pendingInbox = false
      try {
        if (reset) {
          const refreshing = refreshWorkspace()
          await session.restore().catch(() => undefined)
          await refreshing
        }
        if (session.user && generation === session.revision) await refreshInbox()
      } finally {
        running = false
        if (pendingInbox) refresh(pendingWorkspace)
      }
    }, 140)
  }

  function disconnect() {
    live.value = false
    channelRequest?.abort()
    channelRequest = undefined
    echo?.disconnect()
    echo = undefined
    clearTimeout(timer)
    timer = undefined
    pendingWorkspace = false
    pendingInbox = false
  }

  async function connect() {
    if (!session.user || !key || echo || channelRequest) return
    const controller = new AbortController()
    channelRequest = controller
    try {
      const { channel } = await resource<{ channel: string }>('/api/realtime/channel', controller.signal)
      if (controller.signal.aborted || !session.user) return
      const encrypted = import.meta.env.VITE_REVERB_SCHEME === 'https'
      const port = Number(import.meta.env.VITE_REVERB_PORT || (encrypted ? 443 : 8080))
      const client = new Pusher(key, {
        cluster: 'mt1',
        wsHost: import.meta.env.VITE_REVERB_HOST || '127.0.0.1',
        wsPort: port, wssPort: port, forceTLS: encrypted, disableStats: true,
        enabledTransports: encrypted ? ['wss'] : ['ws'],
        channelAuthorization: {
          endpoint: '/api/broadcasting/auth',
          transport: 'ajax',
          customHandler: (params, callback) => {
            void api.post('/api/broadcasting/auth', {
              socket_id: params.socketId, channel_name: params.channelName,
            }, { signal: controller.signal }).then(
              response => callback(null, response.data),
              error => callback(error, null),
            )
          },
        },
      })
      echo = new Echo({ broadcaster: 'reverb', key, client, withoutInterceptors: true })
      client.connection.bind('state_change', ({ current }: { current: string }) => {
        if (controller.signal.aborted) return
        live.value = false
        if (current === 'unavailable' || current === 'disconnected') refresh(true)
      })
      echo.private(channel)
        .subscribed(() => { live.value = true; refresh(true) })
        .error(() => { live.value = false; refresh(true) })
        .listen('.desk.refresh', (event: { scope: string }) => refresh(event.scope === 'workspace'))
    } catch {
      if (!controller.signal.aborted) refresh(true)
    } finally {
      if (channelRequest === controller && (controller.signal.aborted || !echo)) channelRequest = undefined
    }
  }

  function synchronize() {
    if (!session.user || document.visibilityState === 'hidden' || Date.now() - lastCheck < 1500) return
    lastCheck = Date.now()
    void connect()
    refresh(true)
  }

  watch(() => session.revision, disconnect, { flush: 'sync' })
  watch(() => session.user?.id, () => { void connect() })
  onMounted(() => {
    void connect()
    reviewTimer = setInterval(() => {
      if (!session.user || document.visibilityState === 'hidden') return
      if (!live.value) synchronize()
      else void session.restore().catch(() => undefined)
    }, 45000)
    window.addEventListener('focus', synchronize)
    window.addEventListener('online', synchronize)
    document.addEventListener('visibilitychange', synchronize)
  })
  onUnmounted(() => {
    disconnect()
    clearInterval(reviewTimer)
    window.removeEventListener('focus', synchronize)
    window.removeEventListener('online', synchronize)
    document.removeEventListener('visibilitychange', synchronize)
  })
  return live
}
