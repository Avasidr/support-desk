<script setup lang="ts">
import { computed, defineAsyncComponent, reactive, ref } from 'vue'
import { useQuery } from '@tanstack/vue-query'
import { resource } from '../services/api'
import { useSession } from '../stores/session'
import { duration, label } from '../utils/display'
import ReferencePicker from '../components/ReferencePicker.vue'
import StateNotice from '../components/StateNotice.vue'
import type { HistoryDay } from '../components/HistoryChart.vue'

const HistoryChart = defineAsyncComponent(() => import('../components/HistoryChart.vue'))
type Scope = 'personal' | 'department' | 'global'
type Distribution = { id: number; name: string; count: number }
interface Summary {
  total: number; open: number; pending: number; closed: number; assigned: number; unassigned: number
  by_status: Record<string, number>; by_priority: Record<string, number>
  by_department: Distribution[]; by_category: Distribution[]; workload?: Distribution[]
  mean_first_response_seconds: number | null; first_response_samples: number
  mean_pending_age_seconds: number | null; oldest_pending_age_seconds: number | null; pending_age_samples: number
}
interface History {
  created: number; closed: number; reopened: number; reopened_tickets: number
  mean_resolution_seconds: number | null; resolution_samples: number; days: HistoryDay[]
}
const session = useSession()
const selectedScope = ref<Scope>(session.admin ? 'global' : session.support ? 'department' : 'personal')
const scope = computed<Scope>(() => selectedScope.value === 'global' && !session.admin || selectedScope.value === 'department' && !session.user?.support_memberships.length ? 'personal' : selectedScope.value)
const period = reactive({ from: '', to: '' })
const department = ref<number>()
const params = computed(() => ({ from: period.from || undefined, to: period.to || undefined, department_id: department.value }))
const summary = useQuery({
  queryKey: ['workspace', 'dashboard', scope, 'summary', params],
  queryFn: ({ signal }) => resource<Summary>('/api/dashboard/' + scope.value + '/summary', signal, params.value),
})
const history = useQuery({
  queryKey: ['workspace', 'dashboard', scope, 'history', params],
  queryFn: ({ signal }) => resource<History>('/api/dashboard/' + scope.value + '/history', signal, params.value),
})
const metrics = computed(() => {
  const values = summary.data.value
  return values ? [
    ['Tickets', values.total], ['Abiertos', values.open], ['En espera', values.pending], ['Cerrados', values.closed],
    ['Asignados', values.assigned], ['Sin asignar', values.unassigned],
  ] : []
})
const breakdowns = computed(() => {
  const values = summary.data.value
  if (!values) return []
  return [
    { title: 'Estados', rows: Object.entries(values.by_status).map(([name, count]) => ({ name: label(name), count })) },
    { title: 'Prioridades', rows: Object.entries(values.by_priority).map(([name, count]) => ({ name: label(name), count })) },
    { title: 'Departamentos', rows: values.by_department },
    { title: 'Categorías', rows: values.by_category },
    ...(values.workload ? [{ title: 'Carga de trabajo', rows: values.workload }] : []),
  ]
})
</script>
<template>
  <section class="stack">
    <h1>Panel de soporte</h1>
    <div class="panel panel-body toolbar">
      <label class="field"><span>Alcance</span><select v-model="selectedScope" @change="department = undefined">
        <option value="personal">Personal</option><option v-if="session.user?.support_memberships.length" value="department">Departamental</option><option v-if="session.admin" value="global">Global</option>
      </select></label>
      <label v-if="scope === 'department'" class="field"><span>Departamento</span><select v-model="department">
        <option :value="undefined">Todos mis destinos</option>
        <option v-for="item in session.user?.support_memberships" :key="item.department_id" :value="item.department_id">{{ item.department_name }}</option>
      </select></label>
      <ReferencePicker v-else v-model="department" title="Departamento de destino"
        :url="scope === 'global' ? '/api/admin/departments' : '/api/tickets/options/filters/destination_department_id'" :search="scope === 'global'" />
      <label class="field"><span>Desde (UTC)</span><input v-model="period.from" type="date" :max="period.to || undefined"></label>
      <label class="field"><span>Hasta (UTC)</span><input v-model="period.to" type="date" :min="period.from || undefined"></label>
    </div>
    <StateNotice :pending="summary.isPending.value" :error="summary.error.value" :empty="summary.data.value?.total === 0" empty-text="No hay tickets en este alcance y periodo." />
    <div v-if="metrics.length" class="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-6">
      <div v-for="[title, value] in metrics" :key="title" class="panel panel-body"><small>{{ title }}</small><p class="text-2xl font-semibold tabular-nums">{{ value }}</p></div>
    </div>
    <div v-if="summary.data.value || history.data.value" class="panel panel-body">
      <dl class="grid grid-cols-2 gap-4 lg:grid-cols-4">
        <div v-if="summary.data.value"><dt class="muted text-sm">Primera respuesta media</dt><dd class="text-lg font-semibold">{{ duration(summary.data.value.mean_first_response_seconds) }}</dd><small>{{ summary.data.value.first_response_samples }} muestras</small></div>
        <div v-if="history.data.value"><dt class="muted text-sm">Resolución media</dt><dd class="text-lg font-semibold">{{ duration(history.data.value.mean_resolution_seconds) }}</dd><small>{{ history.data.value.resolution_samples }} muestras</small></div>
        <div v-if="summary.data.value"><dt class="muted text-sm">Edad media en espera</dt><dd class="text-lg font-semibold">{{ duration(summary.data.value.mean_pending_age_seconds) }}</dd><small>{{ summary.data.value.pending_age_samples }} muestras</small></div>
        <div v-if="summary.data.value"><dt class="muted text-sm">Mayor edad en espera</dt><dd class="text-lg font-semibold">{{ duration(summary.data.value.oldest_pending_age_seconds) }}</dd></div>
      </dl>
    </div>
    <section class="panel panel-body stack">
      <h2>Evolución histórica</h2>
      <StateNotice :pending="history.isPending.value" :error="history.error.value" :empty="history.data.value?.days.length === 0" empty-text="No hay eventos en este periodo." />
      <template v-if="history.data.value?.days.length">
        <p class="muted">Altas {{ history.data.value.created }} · Cierres {{ history.data.value.closed }} · Reaperturas {{ history.data.value.reopened }} ({{ history.data.value.reopened_tickets }} tickets)</p>
        <HistoryChart :days="history.data.value.days" />
        <details><summary class="cursor-pointer">Ver datos diarios</summary>
          <div class="table-wrap">
            <table><thead><tr><th scope="col">Día UTC</th><th scope="col">Altas</th><th scope="col">Cierres</th><th scope="col">Reaperturas</th></tr></thead>
              <tbody><tr v-for="day in history.data.value.days" :key="day.date"><td>{{ day.date }}</td><td>{{ day.created }}</td><td>{{ day.closed }}</td><td>{{ day.reopened }}</td></tr></tbody>
            </table>
          </div>
        </details>
      </template>
    </section>
    <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
      <section v-for="group in breakdowns" :key="group.title" class="panel panel-body stack">
        <h2>{{ group.title }}</h2>
        <StateNotice :empty="group.rows.length === 0" />
        <ul class="grid gap-2"><li v-for="(row, index) in group.rows" :key="index" class="flex-title"><span>{{ row.name }}</span><strong class="tabular-nums">{{ row.count }}</strong></li></ul>
      </section>
    </div>
  </section>
</template>
