import { QueryCache, QueryClient } from '@tanstack/vue-query'
import type { QueryFilters } from '@tanstack/vue-query'
import { statusOf } from './api'

export const queries = new QueryClient({
  queryCache: new QueryCache({
    onError(error, query) {
      if ([401, 403, 404].includes(statusOf(error) ?? 0)) {
        query.setState({ data: undefined, dataUpdatedAt: 0 })
      }
    },
  }),
  defaultOptions: {
    queries: { retry: false, staleTime: 30000, gcTime: 300000, refetchOnWindowFocus: false, refetchOnReconnect: false },
    mutations: { retry: false },
  },
})

export function refreshInbox() {
  return queries.invalidateQueries({ queryKey: ['inbox'] }, { cancelRefetch: false })
}

export function refreshWorkspace(filters: QueryFilters = { queryKey: ['workspace'] }) {
  return queries.invalidateQueries(filters)
}

export function recheckWorkspaceAccess(filters: QueryFilters = {
  predicate: ({ queryKey: [group] }) => group === 'workspace' || group === 'inbox',
}) {
  return queries.resetQueries(filters)
}
