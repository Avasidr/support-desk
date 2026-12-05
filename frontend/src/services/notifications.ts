import { api } from './api'

export function markNotification(id?: string) {
  return api.patch(id ? `/api/notifications/${encodeURIComponent(id)}/read` : '/api/notifications/read-all', {})
}
