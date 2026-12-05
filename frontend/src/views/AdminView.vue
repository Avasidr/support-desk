<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { useQuery } from '@tanstack/vue-query'
import { api, page, resource, statusOf } from '../services/api'
import { recheckWorkspaceAccess } from '../services/query'
import { useSession } from '../stores/session'
import { useOperation } from '../composables/useOperation'
import { catalogs, fields } from '../types/admin'
import type { Catalog, Entry, FieldValue } from '../types/admin'
import { label } from '../utils/display'
import ReferencePicker from '../components/ReferencePicker.vue'
import UiDialog from '../components/UiDialog.vue'
import UiButton from '../components/UiButton.vue'
import StateNotice from '../components/StateNotice.vue'
import PageControls from '../components/PageControls.vue'
import TableRegion from '../components/TableRegion.vue'

const route = useRoute()
const session = useSession()
const catalog = computed(() => (route.params.catalog || 'users') as Catalog)
const itemLabels = {
  users: { create: 'Nuevo usuario', edit: 'Editar usuario' },
  departments: { create: 'Nuevo departamento', edit: 'Editar departamento' },
  memberships: { create: 'Nueva membresía', edit: 'Editar membresía' },
  categories: { create: 'Nueva categoría', edit: 'Editar categoría' },
}
const url = computed(() => '/api/admin/' + catalog.value)
const current = ref(1)
const q = ref('')
const search = ref('')
const active = ref('')
const role = ref('')
const accepts = ref('')
const department = ref<number>()
const user = ref<number>()
const categoryTrail = ref<Entry[]>([])
const parent = computed(() => categoryTrail.value.at(-1))
const { data, isPending, error: loadError } = useQuery({
  queryKey: ['workspace', 'admin', catalog, current, q, active, role, accepts, department, user, parent],
  enabled: () => session.admin && (catalog.value !== 'categories' || !!department.value),
  queryFn: ({ signal }) => page<Entry>(url.value, signal, {
    page: current.value, q: catalog.value !== 'memberships' ? q.value || undefined : undefined,
    is_active: active.value || undefined,
    department_id: catalog.value !== 'departments' ? department.value : undefined,
    role: role.value || undefined, user_id: user.value,
    accepts_tickets: accepts.value || undefined,
    parent_id: catalog.value === 'categories' ? parent.value?.id ?? '' : undefined,
  }),
})
const open = ref(false)
const mode = ref<'create' | 'edit' | 'status' | 'password'>('create')
const dialogTitle = computed(() => ({
  ...itemLabels[catalog.value], password: 'Restablecer contraseña', status: 'Cambiar estado',
})[mode.value])
const selected = ref<Entry>()
const form = reactive<Record<string, FieldValue>>({})
const confirmPassword = ref('')
const inputError = ref('')
const roles = computed(() => catalog.value === 'memberships' ? ['AGENT', 'LEAD'] : ['USER', 'ADMIN'])
const formFields = computed(() => fields[catalog.value].filter(field => mode.value === 'create' || !field.createOnly))
const columns = computed(() => catalog.value === 'memberships' ? ['user_id', 'department_id', 'role'] : catalog.value === 'users' ? ['name', 'email', 'role'] : ['name', 'code'])
const { busy, error, success, run } = useOperation()

watch(catalog, () => {
  q.value = search.value = active.value = role.value = accepts.value = ''
  current.value = 1
  department.value = user.value = undefined
  categoryTrail.value = []
  open.value = false
})
watch(department, () => { categoryTrail.value = [] })
watch([q, active, role, accepts, department, user, parent], () => { current.value = 1 })

function start(nextMode: typeof mode.value, item?: Entry) {
  mode.value = nextMode
  selected.value = item
  for (const key of Object.keys(form)) delete form[key]
  Object.assign(form, item ?? { is_active: true, accepts_tickets: true, sort_order: 0 })
  if (!item && catalog.value === 'categories') form.parent_id = parent.value?.id ?? null
  confirmPassword.value = inputError.value = ''
  error.value = undefined
  open.value = true
}

function save() {
  inputError.value = ''
  const item = selected.value
  const base = item ? url.value + '/' + item.id : url.value
  if (mode.value === 'password' || (mode.value === 'create' && catalog.value === 'users')) {
    if (typeof form.password !== 'string' || form.password.length < 14 || new TextEncoder().encode(form.password).length > 72) {
      inputError.value = 'La contraseña debe tener al menos 14 caracteres y un máximo de 72 bytes.'
      return
    }
    if (mode.value === 'password' && confirmPassword.value !== form.password) {
      inputError.value = 'Las contraseñas no coinciden.'
      return
    }
  }
  if (formFields.value.some(field => field.required && !form[field.key] && ['create', 'edit'].includes(mode.value))) {
    inputError.value = 'Completa todos los campos obligatorios.'
    return
  }
  let operation: () => Promise<unknown>
  if (mode.value === 'status') operation = () => api.patch(base, { is_active: !item?.is_active })
  else if (mode.value === 'password') operation = () => api.post(base + '/password', { password: form.password })
  else {
    const values: Record<string, FieldValue> = {}
    for (const { key } of formFields.value) {
      if (form[key] === undefined || (item && item[key] === form[key])) continue
      values[key] = form[key] === '' ? null : form[key]
    }
    if (!item && catalog.value === 'categories') values.department_id = department.value ?? null
    if (item && !Object.keys(values).length) { open.value = false; return }
    operation = () => item ? api.patch(base, values) : api.post(base, values)
  }
  void run(operation, async () => {
    open.value = false
    delete form.password
    confirmPassword.value = ''
    await Promise.all([session.restore(), recheckWorkspaceAccess()])
  }, 'Cambios guardados.')
}

const editDetail = useQuery({
  queryKey: ['workspace', 'admin-entry', catalog, () => selected.value?.id],
  enabled: () => open.value && mode.value === 'edit' && !!selected.value,
  staleTime: 0,
  queryFn: ({ signal }) => resource<Entry>(url.value + '/' + selected.value?.id, signal),
})
watch(editDetail.data, entry => {
  if (entry && open.value && entry.id === selected.value?.id && mode.value === 'edit') {
    selected.value = entry
    Object.assign(form, entry)
  }
})
function reference(key: string) { return typeof form[key] === 'number' ? Number(form[key]) : undefined }
</script>
<template>
  <section class="stack">
    <div class="flex-title"><h1>Administración</h1><UiButton primary :disabled="catalog === 'categories' && !department" @click="start('create')">{{ itemLabels[catalog].create }}</UiButton></div>
    <nav class="toolbar" aria-label="Catálogos administrativos">
      <RouterLink v-for="(title, key) in catalogs" :key="key" class="btn" :class="{ primary: catalog === key }" :to="{ name: 'admin', params: { catalog: key } }">{{ title }}</RouterLink>
    </nav>
    <form class="panel panel-body toolbar" @submit.prevent="q = search.trim()">
      <label v-if="catalog !== 'memberships'" class="field grow"><span>Buscar por nombre, código o correo</span><input v-model="search" type="search" maxlength="120"></label>
      <label class="field"><span>Actividad</span><select v-model="active"><option value="">Todas</option><option value="1">Activas</option><option value="0">Inactivas</option></select></label>
      <label v-if="catalog === 'users' || catalog === 'memberships'" class="field"><span>Rol</span><select v-model="role"><option value="">Cualquiera</option><option v-for="r in roles" :key="r" :value="r">{{ label(r) }}</option></select></label>
      <label v-if="catalog === 'departments'" class="field"><span>Admite tickets</span><select v-model="accepts"><option value="">Cualquiera</option><option value="1">Sí</option><option value="0">No</option></select></label>
      <ReferencePicker v-if="catalog !== 'departments'" :key="catalog" v-model="department" title="Departamento" url="/api/admin/departments" search />
      <ReferencePicker v-if="catalog === 'memberships'" v-model="user" title="Usuario" url="/api/admin/users" search />
      <UiButton v-if="catalog !== 'memberships'" type="submit">Buscar</UiButton>
    </form>
    <nav v-if="catalog === 'categories' && department" class="toolbar" aria-label="Jerarquía de categorías">
      <UiButton @click="categoryTrail = []">Categorías raíz</UiButton>
      <UiButton v-for="(item, index) in categoryTrail" :key="item.id" @click="categoryTrail = categoryTrail.slice(0, index + 1)">{{ item.name }}</UiButton>
    </nav>
    <p v-if="success" class="notice success" role="status">{{ success }}</p>
    <p v-if="catalog === 'categories' && !department" class="notice">Selecciona un departamento para consultar sus categorías.</p>
    <template v-else>
      <StateNotice :pending="isPending" :error="loadError" :empty="data?.data.length === 0" />
      <div v-if="data" class="panel">
        <TableRegion v-if="data.data.length" :title="catalogs[catalog]">
          <thead><tr><th v-for="key in columns" :key="key" scope="col">{{ label(key) }}</th><th scope="col">Actividad</th><th scope="col">Acciones</th></tr></thead>
            <tbody><tr v-for="item in data.data" :key="item.id">
              <td v-for="key in columns" :key="key">{{ key === 'role' ? label(String(item[key])) : item[key] }}</td>
              <td><span class="badge" :data-tone="item.is_active ? 'positive' : undefined">{{ item.is_active ? 'Activo' : 'Inactivo' }}</span></td>
              <td><div class="toolbar">
                <UiButton @click="start('edit', item)">Editar</UiButton>
                <UiButton @click="start('status', item)">{{ item.is_active ? 'Desactivar' : 'Activar' }}</UiButton>
                <UiButton v-if="catalog === 'users'" @click="start('password', item)">Restablecer contraseña</UiButton>
                <UiButton v-if="catalog === 'categories'" @click="categoryTrail = [...categoryTrail, item]">Ver subcategorías</UiButton>
              </div></td>
            </tr></tbody>
        </TableRegion>
        <PageControls v-model="current" :meta="data.meta" />
      </div>
    </template>
    <UiDialog v-model="open" :busy="busy" :title="dialogTitle">
      <form class="stack" @submit.prevent="save">
        <StateNotice :pending="mode === 'edit' && editDetail.isFetching.value" :error="error || (mode === 'edit' && editDetail.error.value)" :message="statusOf(error) === 409 ? 'Debe quedar al menos un administrador activo.' : undefined" />
        <p v-if="inputError" class="notice error" role="alert">{{ inputError }}</p>
        <template v-if="mode === 'status'"><p>{{ selected?.is_active ? 'Desactivar' : 'Activar' }} {{ selected?.name ?? ('el registro #' + selected?.id) }}.</p></template>
        <template v-else-if="mode === 'password'">
          <p>Se cerrarán todas las sesiones de {{ selected?.name }}.</p>
          <label class="field"><span>Nueva contraseña</span><input v-model="form.password" type="password" autocomplete="new-password" minlength="14" required></label>
          <label class="field"><span>Repetir contraseña</span><input v-model="confirmPassword" type="password" autocomplete="new-password" required></label>
        </template>
        <template v-else>
          <div v-for="field in formFields" :key="field.key">
            <ReferencePicker v-if="field.kind === 'reference' || field.kind === 'parent'" :model-value="reference(field.key)"
              :title="field.key" search :url="field.kind === 'parent' ? '/api/admin/categories?department_id=' + department : '/api/admin/' + field.target"
              @update:model-value="form[field.key] = $event ?? null" />
            <label v-else class="field"><span>{{ label(field.key) }}</span>
              <select v-if="field.kind === 'role'" v-model="form[field.key]" required><option v-for="r in roles" :key="r" :value="r">{{ label(r) }}</option></select>
              <select v-else-if="field.kind === 'priority'" v-model="form[field.key]"><option :value="null">Sin preferencia</option><option v-for="p in ['LOW', 'MEDIUM', 'HIGH', 'URGENT']" :key="p" :value="p">{{ label(p) }}</option></select>
              <input v-else-if="field.kind === 'boolean'" v-model="form[field.key]" type="checkbox">
              <input v-else-if="field.kind === 'number'" v-model.number="form[field.key]" type="number" min="0" max="32767">
              <input v-else v-model="form[field.key]" :type="field.kind" :required="field.required" :maxlength="field.max" :autocomplete="field.kind === 'password' ? 'new-password' : undefined">
            </label>
          </div>
        </template>
        <UiButton type="submit" primary :busy="busy" :disabled="mode === 'edit' && (editDetail.isFetching.value || !!editDetail.error.value)">Confirmar</UiButton>
      </form>
    </UiDialog>
  </section>
</template>
