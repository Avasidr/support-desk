const labels: Record<string, string> = {
  OPEN: 'Abierto', RECEIVED: 'Recibido', IN_PROGRESS: 'En curso', CLOSED: 'Cerrado',
  WAITING_REQUESTER: 'En espera del solicitante', WAITING_EXTERNAL: 'En espera externa',
  LOW: 'Baja', MEDIUM: 'Media', HIGH: 'Alta', URGENT: 'Urgente',
  PRIVATE: 'Privado', DEPARTMENT: 'Departamental', ORGANIZATION: 'Organización',
  PUBLIC: 'Público', SUPPORT: 'Soporte', INTERNAL: 'Interno', USER: 'Usuario', ADMIN: 'Administrador',
  AGENT: 'Agente', LEAD: 'Supervisor',
  CREATED: 'Ticket creado', ASSIGNED: 'Responsable asignado', UNASSIGNED: 'Asignación retirada',
  STATUS_CHANGED: 'Cambio de estado', PRIORITY_CHANGED: 'Cambio de prioridad', CATEGORY_CHANGED: 'Cambio de categoría',
  DEPARTMENT_CHANGED: 'Ticket transferido', REOPENED: 'Ticket reabierto', PUBLIC_REPLY: 'Respuesta pública',
  INTERNAL_NOTE: 'Nota interna', PUBLIC_ATTACHMENT: 'Adjunto público', INTERNAL_ATTACHMENT: 'Adjunto interno',
  ATTACHMENT_ADDED: 'Archivo adjuntado',
  subject: 'Asunto', created_at: 'Creación', last_activity_at: 'Última actividad', priority: 'Prioridad',
  requester_department_id: 'Departamento de origen', destination_department_id: 'Departamento de destino',
  category_id: 'Categoría', assigned_to_id: 'Responsable', requester_id: 'Solicitante',
  status: 'Estado', visibility: 'Visibilidad', description: 'Descripción', body: 'Mensaje',
  assigned: 'Asignación', reason: 'Motivo', resolution: 'Resolución', file: 'Archivo',
  message_id: 'Mensaje vinculado', name: 'Nombre', email: 'Correo', password: 'Contraseña', role: 'Rol',
  user_id: 'Usuario', department_id: 'Departamento', parent_id: 'Categoría superior', code: 'Código',
  color: 'Color', sort_order: 'Orden', default_priority: 'Prioridad predeterminada',
  accepts_tickets: 'Admite tickets', is_active: 'Estado de activación',
  from: 'Desde', to: 'Hasta', created_from: 'Creado desde', created_to: 'Creado hasta',
}

export function label(value: string) { return labels[value] ?? value.replaceAll('_', ' ') }

const tones: Record<string, string> = {
  IN_PROGRESS: 'accent', OPEN: 'accent', RECEIVED: 'accent', HIGH: 'warning', URGENT: 'danger', CLOSED: 'positive',
  WAITING_REQUESTER: 'warning', WAITING_EXTERNAL: 'warning', SUPPORT: 'warning', INTERNAL: 'warning',
}

export function valueTone(value: string) { return tones[value] ?? 'neutral' }

const dateTime = new Intl.DateTimeFormat('es-ES', { dateStyle: 'medium', timeStyle: 'short' })
export function date(value: string | null) { return value ? dateTime.format(new Date(value)) : '—' }

export function duration(seconds: number | null) {
  if (seconds === null) return 'Sin muestra'
  if (seconds < 60) return `${Math.round(seconds)} s`
  const minutes = Math.round(seconds / 60)
  const days = Math.floor(minutes / 1440)
  const hours = Math.floor(minutes / 60) % 24
  return [days && `${days} d`, hours && `${hours} h`, minutes % 60 && `${minutes % 60} min`].filter(Boolean).join(' ')
}

export function hierarchical<T extends { id: number; name: string; parent_id: number | null }>(items: T[]) {
  const children = new Map<number | null, T[]>()
  const ids = new Set(items.map(item => item.id))
  for (const item of items) {
    const parent = item.parent_id !== null && ids.has(item.parent_id) ? item.parent_id : null
    const siblings = children.get(parent) ?? []
    siblings.push(item)
    children.set(parent, siblings)
  }
  const output: (T & { depth: number })[] = []
  const seen = new Set<number>()
  function visit(item: T, depth: number) {
    if (seen.has(item.id)) return
    seen.add(item.id)
    output.push({ ...item, depth })
    for (const child of children.get(item.id) ?? []) visit(child, depth + 1)
  }
  for (const root of children.get(null) ?? []) visit(root, 0)
  for (const item of items) visit(item, 0)
  return output
}
