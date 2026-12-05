import type { TicketDetail } from '../types/api'
import { refreshInbox, resetWorkspace } from './query'
import { resource } from './api'

export function ticketUrl(id: string) { return '/api/tickets/' + encodeURIComponent(id) }
export const detailKey = (id: string) => ['workspace', 'detail', id]
export const ticketContentKey = (id: string) => ['workspace', 'ticket-content', id]

export function refreshTicket(id: string) {
  return Promise.all([
    resetWorkspace({
      queryKey: ['workspace'],
      predicate: ({ queryKey: [, group, resourceId] }) => {
        return group === 'tickets' || group === 'dashboard'
          || ((group === 'detail' || group === 'ticket-content') && resourceId === id)
      },
    }),
    refreshInbox(),
  ])
}

export function readTicket(id: string, signal?: AbortSignal) {
  return resource<TicketDetail>(ticketUrl(id), signal)
}
