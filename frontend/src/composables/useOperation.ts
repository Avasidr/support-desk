import { ref, shallowRef } from 'vue'
import { refreshCsrf, statusOf } from '../services/api'

export function useOperation() {
  const busy = ref(false)
  const error = shallowRef<unknown>()
  const success = ref('')
  const uncertain = ref(false)
  async function run<T>(operation: () => Promise<T>, completed: (value: T) => void | Promise<void>, message = '') {
    if (busy.value) return
    busy.value = true
    success.value = ''
    uncertain.value = false
    error.value = undefined
    try {
      const result = await operation()
      success.value = message
      await completed(result)
    } catch (failure) {
      error.value = failure
      const status = statusOf(failure)
      uncertain.value = !status || status >= 500
      if (status === 419) await refreshCsrf().catch(() => undefined)
    } finally {
      busy.value = false
    }
  }
  return { busy, error, success, uncertain, run }
}
