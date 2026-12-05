import type { TicketDetail } from '../types/api'
import { refreshInbox, refreshWorkspace, recheckWorkspaceAccess } from './query'
import { api, page, resource } from './api'
import type { Params } from './api'
import type { Ticket } from '../types/api'

export function ticketUrl(id: string) { return '/api/tickets/' + encodeURIComponent(id) }
export const detailKey = (id: string) => ['workspace', 'detail', id]
export const ticketContentKey = (id: string) => ['workspace', 'ticket-content', id]

export function ticketPage(params: Params) {
  return {
    queryKey: ['workspace', 'tickets', params],
    queryFn: ({ signal }: { signal: AbortSignal }) => page<Ticket>('/api/tickets', signal, params),
  }
}

export function refreshTicket(id: string, accessMayHaveChanged = false) {
  const refresh = accessMayHaveChanged ? recheckWorkspaceAccess : refreshWorkspace
  return Promise.all([
    refresh({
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

export function uploadTicketFile(id: string, file: File, options: {
  signal: AbortSignal
  progress?: (percent?: number) => void
  messageId?: number
  visibility?: string
}) {
  const data = new FormData()
  data.append('file', file)
  data.append('visibility', options.visibility ?? 'PUBLIC')
  if (options.messageId !== undefined) data.append('message_id', String(options.messageId))
  return api.post(ticketUrl(id) + '/attachments', data, {
    signal: options.signal,
    onUploadProgress: event => options.progress?.(event.total ? Math.round(event.loaded * 100 / event.total) : undefined),
  })
}
