export interface Named { id: number; name: string }
export interface Category extends Named { parent_id: number | null }
export interface CreationCategory extends Category { automatic_priority: string }
export interface Page<T> {
  data: T[]
  meta: { current_page: number; last_page: number; total: number; from: number | null; to: number | null }
}
export interface Session extends Named {
  email: string
  role: 'USER' | 'ADMIN'
  department: Named | null
  support_memberships: { department_id: number; department_name: string; role: 'AGENT' | 'LEAD' }[]
}
export interface Ticket {
  public_id: string
  subject: string
  status: string
  priority: string
  visibility: string
  requester: Named
  requester_department: Named
  destination_department: Named
  category: Named
  assignee: Named | null
  assignee_ineligible?: boolean
  created_at: string
  last_activity_at: string
}
export interface TicketDetail extends Ticket {
  description: string
  first_response_at: string | null
  resolution: string | null
  closed_at: string | null
  closed_by: Named | null
  visible_attachments_count: number
  actions: Record<string, boolean>
  available_statuses: string[]
}
export interface TicketMessage {
  id: number
  author: Named | null
  type: 'PUBLIC' | 'INTERNAL'
  body: string
  created_at: string
  visible_attachments_count: number
}
export interface Activity {
  id: number
  actor: Named | null
  type: string
  visibility: 'PUBLIC' | 'SUPPORT'
  metadata: Record<string, unknown> | null
  created_at: string
}
export interface Attachment {
  id: string
  message_id: number | null
  visibility: 'PUBLIC' | 'SUPPORT'
  original_name: string
  mime_type: string
  size_bytes: number
  created_at: string
}
export interface Notice {
  id: string
  kind: string
  ticket_public_id: string
  created_at: string
  read_at: string | null
}
