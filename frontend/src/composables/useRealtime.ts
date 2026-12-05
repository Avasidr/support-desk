import Echo from 'laravel-echo'
import Pusher from 'pusher-js'
import { onMounted, onUnmounted, watch } from 'vue'
import { useSession } from '../stores/session'
import { api, resource } from '../services/api'
import { recheckWorkspaceAccess, refreshInbox, refreshWorkspace } from '../services/query'

export function useRealtime() {
  const session = useSession()
  let live = false
  const key = import.meta.env.VITE_REVERB_APP_KEY
  let echo: Echo<'reverb'> | undefined
  let timer: ReturnType<typeof setTimeout> | undefined
  let channelRequest: AbortController | undefined
  let reviewTimer: ReturnType<typeof setInterval> | undefined
  const priority = { inbox: 1, tickets: 2, workspace: 3 } as const
  type Refresh = keyof typeof priority
  let pending: Refresh | undefined
  let running = false
  let lastCheck = 0

  function recheckAccess() {
    if (!session.user) return
    clearTimeout(timer)
    timer = undefined
    pending = undefined
    void Promise.all([recheckWorkspaceAccess(), session.restore().catch(() => undefined)])
  }

  function refresh(scope: Refresh) {
    if (!pending || priority[scope] > priority[pending]) pending = scope
    if (timer || running || !session.user) return
    timer = setTimeout(async () => {
      timer = undefined
      running = true
      const generation = session.revision
      const request = pending
      pending = undefined
      try {
        if (request === 'workspace') await session.restore().catch(() => undefined)
        if (!session.user || generation !== session.revision) return
        const reads = request === 'workspace' ? refreshWorkspace()
          : request === 'tickets' ? refreshWorkspace({
            queryKey: ['workspace'],
            predicate: ({ queryKey: [, group, url] }) => ['tickets', 'dashboard', 'detail', 'ticket-content'].includes(String(group))
              || (group === 'reference' && String(url).startsWith('/api/tickets/options/filters/')),
          }) : undefined
        await Promise.all([reads, refreshInbox()])
      } finally {
        running = false
        if (pending) refresh(pending)
      }
    }, 140)
  }

  function disconnect() {
    live = false
    channelRequest?.abort()
    channelRequest = undefined
    echo?.disconnect()
    echo = undefined
    clearTimeout(timer)
    timer = undefined
    pending = undefined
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
      let subscribed = false
      echo = new Echo({ broadcaster: 'reverb', key, client, withoutInterceptors: true })
      client.connection.bind('state_change', ({ current }: { current: string }) => {
        if (controller.signal.aborted) return
        live = false
        if (current === 'unavailable' || current === 'disconnected') recheckAccess()
      })
      echo.private(channel)
        .subscribed(() => {
          live = true
          if (subscribed) recheckAccess()
          else refresh('workspace')
          subscribed = true
        })
        .error(() => { live = false; recheckAccess() })
        .listen('.desk.refresh', (event: { scope: string; recheck_access?: boolean }) => {
          if (event.recheck_access) recheckAccess()
          else refresh(event.scope === 'workspace' ? 'tickets' : 'inbox')
        })
    } catch {
      if (!controller.signal.aborted) recheckAccess()
    } finally {
      if (channelRequest === controller && (controller.signal.aborted || !echo)) channelRequest = undefined
    }
  }

  function synchronize(event?: Event) {
    if (!session.user || document.visibilityState === 'hidden' || Date.now() - lastCheck < 1500) return
    lastCheck = Date.now()
    void connect()
    if (event?.type === 'online') recheckAccess()
    else refresh('workspace')
  }

  watch(() => session.revision, disconnect, { flush: 'sync' })
  watch(() => session.user?.id, () => { void connect() })
  onMounted(() => {
    void connect()
    reviewTimer = setInterval(() => {
      if (!session.user || document.visibilityState === 'hidden') return
      if (!live) synchronize()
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
}
