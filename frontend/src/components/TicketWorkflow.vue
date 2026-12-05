<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useQuery } from '@tanstack/vue-query'
import type { Category, Named, TicketDetail } from '../types/api'
import { api, resource, statusOf } from '../services/api'
import { refreshTicket, ticketContentKey, ticketUrl } from '../services/tickets'
import { useOperation } from '../composables/useOperation'
import { label } from '../utils/display'
import CategoryField from './CategoryField.vue'
import StateNotice from './StateNotice.vue'
import UiButton from './UiButton.vue'
import UiDialog from './UiDialog.vue'

const props = defineProps<{ ticket?: TicketDetail; id: string; accessLost: boolean }>()
const operations = {
  claim: { title: 'Reclamar ticket', method: 'post', path: 'claim' },
  assign: { title: 'Asignar responsable', method: 'patch', path: 'assignment' },
  unassign: { title: 'Retirar asignación', method: 'delete', path: 'assignment' },
  change_status: { title: 'Cambiar estado', method: 'patch', path: 'status' },
  change_priority: { title: 'Cambiar prioridad', method: 'patch', path: 'priority' },
  change_category: { title: 'Cambiar categoría', method: 'patch', path: 'category' },
  transfer: { title: 'Transferir ticket', method: 'post', path: 'transfer' },
  close: { title: 'Cerrar ticket', method: 'post', path: 'close' },
  reopen: { title: 'Reabrir ticket', method: 'post', path: 'reopen' },
} as const
type Action = keyof typeof operations
const entries = computed(() => (Object.keys(operations) as Action[]).filter(key => props.ticket?.actions[key]))
const selected = ref<Action>('claim')
const open = ref(false)
const person = ref<number>()
const department = ref<number>()
const category = ref<number>()
const value = ref('')
const body = ref('')
const { busy, error, run } = useOperation()
const allowed = computed(() => !!props.ticket?.actions[selected.value])
const url = computed(() => ticketUrl(props.id))
watch(() => [props.ticket, props.accessLost] as const, ([ticket, accessLost]) => {
  if (accessLost || (ticket && !allowed.value)) open.value = false
})
const path = computed(() => ({
  assign: 'assignees', change_category: 'categories', transfer: 'transfer-departments',
})[selected.value as 'assign' | 'change_category' | 'transfer'])
const options = useQuery({
  queryKey: [...ticketContentKey(props.id), 'workflow-options', path],
  staleTime: 0,
  enabled: () => open.value && allowed.value && !!path.value,
  queryFn: ({ signal }) => resource<Category[]>(url.value + '/options/' + path.value, signal),
})
const transferCategories = useQuery({
  queryKey: [...ticketContentKey(props.id), 'transfer-categories', department],
  staleTime: 0,
  enabled: () => open.value && allowed.value && selected.value === 'transfer' && !!department.value,
  queryFn: ({ signal }) => resource<Category[]>(url.value + '/options/transfer-categories', signal, { destination_department_id: department.value }),
})
const priorities = useQuery({
  queryKey: ['workspace', 'filter-options'],
  enabled: () => open.value && allowed.value && selected.value === 'change_priority',
  queryFn: ({ signal }) => resource<{ priorities: string[] }>('/api/tickets/options/filters', signal),
})
const catalog = computed<Named[]>(() => options.data.value ?? [])
function choose(action: Action) {
  selected.value = action
  error.value = undefined
  person.value = department.value = category.value = undefined
  value.value = body.value = ''
  open.value = true
}
function submit() {
  if (!allowed.value) return
  const action = selected.value
  const operation = operations[action]
  const payloads: Partial<Record<Action, Record<string, unknown>>> = {
    assign: { assigned_to_id: person.value },
    change_status: { status: value.value, body: body.value || undefined },
    change_priority: { priority: value.value },
    change_category: { category_id: category.value },
    transfer: { destination_department_id: department.value, category_id: category.value },
    close: { resolution: body.value },
    reopen: { reason: body.value },
  }
  void run(async () => {
    const id = props.id
    try {
      await api.request({ method: operation.method, url: url.value + '/' + operation.path, data: payloads[action] })
    } catch (failure) {
      if ([403, 404].includes(statusOf(failure) ?? 0)) await refreshTicket(id, true)
      throw failure
    }
    return id
  }, async id => {
    open.value = false
    await refreshTicket(id, ['unassign', 'transfer', 'assign'].includes(action))
  })
}
</script>
<template>
  <section v-if="entries.length" class="panel panel-body stack">
    <h2>Acciones del ticket</h2>
    <div class="toolbar"><UiButton v-for="action in entries" :key="action" @click="choose(action)">{{ operations[action].title }}</UiButton></div>
  </section>
  <UiDialog v-model="open" :title="operations[selected].title" :busy="busy">
      <StateNotice v-if="!allowed" pending />
      <form v-else class="stack" @submit.prevent="submit">
        <StateNotice :error="error || options.error.value || transferCategories.error.value || priorities.error.value" :pending="options.isFetching.value || transferCategories.isFetching.value" />
        <label v-if="selected === 'assign'" class="field"><span>Responsable</span><select v-model="person" required>
          <option :value="undefined" disabled>Elige una persona</option><option v-for="item in catalog" :key="item.id" :value="item.id">{{ item.name }}</option>
        </select></label>
        <label v-if="selected === 'transfer'" class="field"><span>Nuevo destino</span><select v-model="department" required @change="category = undefined">
          <option :value="undefined" disabled>Elige un departamento</option><option v-for="item in catalog" :key="item.id" :value="item.id">{{ item.name }}</option>
        </select></label>
        <CategoryField v-if="selected === 'transfer' || selected === 'change_category'" v-model="category" :categories="selected === 'transfer' ? transferCategories.data.value : options.data.value" />
        <label v-if="selected === 'change_status' || selected === 'change_priority'" class="field">
          <span>{{ selected === 'change_status' ? 'Estado' : 'Prioridad' }}</span>
          <select v-model="value" required><option value="" disabled>Elige una opción</option>
            <option v-for="item in (selected === 'change_status' ? ticket?.available_statuses : priorities.data.value?.priorities)" :key="item" :value="item">{{ label(item) }}</option></select>
        </label>
        <label v-if="['close', 'reopen', 'change_status'].includes(selected)" class="field">
          <span>{{ selected === 'close' ? 'Resolución' : selected === 'reopen' ? 'Motivo' : 'Mensaje público' }}</span>
          <textarea v-model.trim="body" maxlength="10000" :required="selected !== 'change_status' || value === 'WAITING_REQUESTER'"></textarea>
        </label>
        <p v-if="selected === 'transfer'">La transferencia retira el responsable actual y puede cambiar tu acceso al ticket.</p>
        <p v-if="selected === 'unassign'">El ticket quedará sin responsable.</p>
        <p v-if="selected === 'claim'">El ticket quedará asignado a tu cuenta si sigue disponible.</p>
        <UiButton primary type="submit" :busy="busy" :disabled="(['change_category', 'transfer'].includes(selected) && !category) || options.isFetching.value || transferCategories.isFetching.value">Confirmar</UiButton>
      </form>
  </UiDialog>
</template>
