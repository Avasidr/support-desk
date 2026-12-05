export type Scope = 'personal' | 'department' | 'global'
export interface HistoryDay { date: string; created: number; closed: number; reopened: number }
type Distribution = { id: number; name: string; count: number }
export interface Summary {
  total: number; open: number; pending: number; closed: number; assigned: number; unassigned: number
  by_status: Record<string, number>; by_priority: Record<string, number>
  by_department: Distribution[]; by_category: Distribution[]; workload?: Distribution[]
  mean_first_response_seconds: number | null; first_response_samples: number
  mean_pending_age_seconds: number | null; oldest_pending_age_seconds: number | null; pending_age_samples: number
}
export interface History {
  created: number; closed: number; reopened: number; reopened_tickets: number
  mean_resolution_seconds: number | null; resolution_samples: number; days: HistoryDay[]
}
