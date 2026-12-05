export type Catalog = 'users' | 'departments' | 'memberships' | 'categories'

export const catalogs: Record<Catalog, string> = {
  users: 'Usuarios', departments: 'Departamentos', memberships: 'Membresías', categories: 'Categorías',
}

export type FieldValue = string | number | boolean | null
export type Entry = { id: number; is_active: boolean } & Record<string, FieldValue>
type FieldKind = 'text' | 'email' | 'password' | 'number' | 'boolean' | 'role' | 'priority' | 'reference' | 'parent'
interface Field {
  key: string
  kind: FieldKind
  required?: boolean
  max?: number
  target?: 'users' | 'departments'
  createOnly?: boolean
}

export const fields: Record<Catalog, Field[]> = {
  users: [
    { key: 'name', kind: 'text', required: true, max: 120 },
    { key: 'email', kind: 'email', required: true, max: 255 },
    { key: 'department_id', kind: 'reference', target: 'departments' },
    { key: 'role', kind: 'role', required: true },
    { key: 'password', kind: 'password', required: true, createOnly: true },
  ],
  departments: [
    { key: 'code', kind: 'text', required: true, max: 50 },
    { key: 'name', kind: 'text', required: true, max: 120 },
    { key: 'color', kind: 'text', max: 7 },
    { key: 'sort_order', kind: 'number' },
    { key: 'accepts_tickets', kind: 'boolean' },
  ],
  memberships: [
    { key: 'user_id', kind: 'reference', target: 'users', required: true, createOnly: true },
    { key: 'department_id', kind: 'reference', target: 'departments', required: true, createOnly: true },
    { key: 'role', kind: 'role', required: true },
  ],
  categories: [
    { key: 'code', kind: 'text', required: true, max: 60 },
    { key: 'name', kind: 'text', required: true, max: 120 },
    { key: 'parent_id', kind: 'parent' },
    { key: 'default_priority', kind: 'priority' },
    { key: 'sort_order', kind: 'number' },
  ],
}
