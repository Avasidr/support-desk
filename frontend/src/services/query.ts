import { QueryClient } from '@tanstack/vue-query'
import type { QueryFilters } from '@tanstack/vue-query'

export const queries = new QueryClient({
  defaultOptions: {
    queries: { retry: false, staleTime: 15000, gcTime: 60000, refetchOnWindowFocus: false, refetchOnReconnect: false },
    mutations: { retry: false },
  },
})

export function refreshInbox() {
  return queries.invalidateQueries({ queryKey: ['inbox'] }, { cancelRefetch: false })
}

let workspaceRefresh: Promise<void> = Promise.resolve()

export function resetWorkspace(filters: QueryFilters) {
  // Local writes and Reverb can signal the same change while reads are still loading.
  const reset = () => queries.resetQueries(filters)
  workspaceRefresh = workspaceRefresh.then(reset, reset)
  return workspaceRefresh
}

export function refreshWorkspace() {
  // Reset displayed snapshots before asking the API to authorize them again.
  return resetWorkspace({ queryKey: ['workspace'] })
}
