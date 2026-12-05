<script setup lang="ts">
import { computed, defineAsyncComponent } from 'vue'
import { useQuery } from '@tanstack/vue-query'
import { resource } from '../services/api'
import type { Params } from '../services/api'
import type { History, Scope, Summary } from '../types/dashboard'
import { duration, label } from '../utils/display'
import StateNotice from './StateNotice.vue'

const HistoryChart = defineAsyncComponent(() => import('./HistoryChart.vue'))
const props = defineProps<{ scope: Scope; filters: Params; summary?: Summary }>()
const from = computed(() => typeof props.filters.from === 'string' ? props.filters.from : undefined)
const to = computed(() => typeof props.filters.to === 'string' ? props.filters.to : undefined)
const history = useQuery({
  queryKey: ['workspace', 'dashboard', () => props.scope, 'history', () => props.filters],
  queryFn: ({ signal }) => resource<History>('/api/dashboard/' + props.scope + '/history', signal, props.filters),
  staleTime: 60000,
})
const breakdowns = computed(() => {
  const values = props.summary
  if (!values) return []
  return [
    { title: 'Estados', rows: Object.entries(values.by_status).map(([name, count]) => ({ name: label(name), count })) },
    { title: 'Prioridades', rows: Object.entries(values.by_priority).map(([name, count]) => ({ name: label(name), count })) },
    { title: 'Departamentos', rows: [...values.by_department].sort((a, b) => b.count - a.count) },
    { title: 'Categorías', rows: [...values.by_category].sort((a, b) => b.count - a.count) },
    ...(values.workload ? [{ title: 'Carga de trabajo', rows: [...values.workload].sort((a, b) => b.count - a.count) }] : []),
  ].map(group => ({ ...group, highest: group.rows.reduce((max, row) => Math.max(max, row.count), 1) }))
})
</script>
<template>
  <div class="stack">
    <div v-if="summary || history.data.value" class="panel panel-body">
      <dl class="grid grid-cols-2 gap-4 lg:grid-cols-4">
        <div v-if="summary"><dt class="muted text-sm">Primera respuesta media</dt><dd class="text-lg font-semibold">{{ duration(summary.mean_first_response_seconds) }}</dd><small>{{ summary.first_response_samples }} muestras</small></div>
        <div v-if="history.data.value"><dt class="muted text-sm">Resolución media</dt><dd class="text-lg font-semibold">{{ duration(history.data.value.mean_resolution_seconds) }}</dd><small>{{ history.data.value.resolution_samples }} muestras</small></div>
        <div v-if="summary"><dt class="muted text-sm">Edad media en espera</dt><dd class="text-lg font-semibold">{{ duration(summary.mean_pending_age_seconds) }}</dd><small>{{ summary.pending_age_samples }} muestras</small></div>
        <div v-if="summary"><dt class="muted text-sm">Mayor edad en espera</dt><dd class="text-lg font-semibold">{{ duration(summary.oldest_pending_age_seconds) }}</dd></div>
      </dl>
      <p v-if="summary" class="muted mt-3 text-xs">La antigüedad de los tickets actualmente en espera se mide desde su alta.</p>
    </div>
    <section class="panel panel-body stack">
      <h2>Evolución histórica</h2>
      <StateNotice skeleton :pending="history.isPending.value" :refreshing="history.isFetching.value && !!history.data.value"
        :error="history.error.value" :empty="history.data.value?.days.length === 0" empty-text="No hay eventos en este periodo." />
      <template v-if="history.data.value?.days.length">
        <p class="muted">Altas {{ history.data.value.created }} · Cierres {{ history.data.value.closed }} · Reaperturas {{ history.data.value.reopened }} ({{ history.data.value.reopened_tickets }} tickets)</p>
        <HistoryChart :days="history.data.value.days" :from="from" :to="to" />
        <p class="muted text-xs">Los días omitidos por la API se representan con cero en la gráfica.</p>
        <details><summary class="cursor-pointer">Ver días con actividad</summary>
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
        <ul class="grid gap-3">
          <li v-for="(row, index) in group.rows" :key="index" class="distribution-row">
            <div class="flex-title"><span>{{ row.name }}</span><strong class="tabular-nums">{{ row.count }}</strong></div>
            <span class="distribution-track" aria-hidden="true"><span :style="{ width: (row.count / group.highest * 100) + '%' }"></span></span>
          </li>
        </ul>
      </section>
    </div>
  </div>
</template>
