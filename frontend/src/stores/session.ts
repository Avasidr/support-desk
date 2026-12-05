import { defineStore } from 'pinia'
import { computed, ref, shallowRef } from 'vue'
import { api, refreshCsrf, resource, statusOf } from '../services/api'
import { queries } from '../services/query'
import type { Session } from '../types/api'

function accessSignature(session: Session) {
  const memberships = session.support_memberships.map(item => `${item.department_id}/${item.role}`).sort()
  return JSON.stringify([session.id, session.role, session.department?.id, memberships])
}

export const useSession = defineStore('session', () => {
  const user = shallowRef<Session | null>(null)
  const checked = ref(false)
  const revision = ref(0)
  const admin = computed(() => user.value?.role === 'ADMIN')
  const support = computed(() => admin.value || !!user.value?.support_memberships.length)
  const supervisor = computed(() => admin.value || user.value?.support_memberships.some(m => m.role === 'LEAD') === true)
  const tabs = typeof BroadcastChannel !== 'undefined' ? new BroadcastChannel('support-desk-session') : null
  let check: { generation: number; result: Promise<void> } | undefined

  function clear(broadcast = false) {
    revision.value++
    checked.value = true
    user.value = null
    void queries.cancelQueries()
    queries.clear()
    if (broadcast) tabs?.postMessage('changed')
  }

  tabs?.addEventListener('message', () => clear())

  async function restore() {
    const generation = revision.value
    if (check?.generation === generation) return check.result
    const result = (async () => {
      try {
        const current = await resource<Session>('/api/auth/me')
        if (generation !== revision.value) return
        if (user.value && accessSignature(user.value) !== accessSignature(current)) clear()
        user.value = current
        checked.value = true
      } catch (error) {
        if (generation !== revision.value) return
        if ([401, 403, 419].includes(statusOf(error) ?? 0)) clear()
        else throw error
      }
    })().finally(() => { if (check?.generation === generation) check = undefined })
    check = { generation, result }
    return result
  }

  async function signIn(email: string, password: string) {
    clear(true)
    await refreshCsrf()
    await api.post('/api/auth/login', { email, password })
    await restore()
  }

  async function signOut() {
    try {
      await api.post('/api/auth/logout')
    } catch (error) {
      if (statusOf(error) !== 401) throw error
    }
    clear(true)
  }

  return { user, admin, support, supervisor, checked, revision, restore, clear, signIn, signOut }
})
