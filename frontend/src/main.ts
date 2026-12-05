import { createApp } from 'vue'
import { createPinia } from 'pinia'
import { VueQueryPlugin } from '@tanstack/vue-query'
import App from './App.vue'
import { router } from './router'
import { queries } from './services/query'
import { api, statusOf } from './services/api'
import { useSession } from './stores/session'
import './styles.css'

const pinia = createPinia()
const app = createApp(App)
app.use(pinia)
const session = useSession(pinia)

api.interceptors.request.use(config => {
  config.headers.set('Accept', config.headers.get('Accept') ?? 'application/json')
  const generation = session.revision
  Object.assign(config, { sessionRevision: generation })
  return config
})

api.interceptors.response.use(response => {
  const config = response.config as typeof response.config & { sessionRevision?: number }
  if (config.sessionRevision !== session.revision) {
    return Promise.reject(new Error('Session changed'))
  }
  return response
}, (error: unknown) => {
  const config = (error as { config?: { url?: string; sessionRevision?: number } } | undefined)?.config
  const status = statusOf(error)
  if (config?.sessionRevision === session.revision && !config.url?.includes('/api/auth/')) {
    if (status === 401) session.clear()
    if (status === 403 || status === 419) void session.restore().catch(() => undefined)
  }
  return Promise.reject(error)
})

app.use(VueQueryPlugin, { queryClient: queries })
app.use(router)
app.mount('#app')
