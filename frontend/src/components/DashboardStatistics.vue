<script setup lang="ts">
import { computed, defineAsyncComponent } from 'vue'
import { useQuery } from '@tanstack/vue-query'
import { resource } from '../services/api'
import type { Params } from '../services/api'
import type { History, Scope, Summary } from '../types/dashboard'
import { duration, label, valueTone } from '../utils/display'
import { historySeries } from '../utils/history'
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
function statusOrPriorityRows(counts: Record<string, number>) {
  return Object.entries(counts).map(([name, count]) => ({ name: label(name), count, tone: valueTone(name) }))
}

const breakdowns = computed(() => {
  const values = props.summary
  if (!values) return []
  const groups: { title: string; rows: { name: string; count: number; tone?: string }[] }[] = [
    { title: 'Distribución por estado', rows: statusOrPriorityRows(values.by_status) },
    { title: 'Distribución por prioridad', rows: statusOrPriorityRows(values.by_priority) },
    { title: 'Incidencias por departamento', rows: [...values.by_department].sort((a, b) => b.count - a.count) },
    { title: 'Incidencias por categoría', rows: [...values.by_category].sort((a, b) => b.count - a.count) },
    ...(values.workload ? [{ title: 'Carga de trabajo por técnico', rows: [...values.workload].sort((a, b) => b.count - a.count) }] : []),
  ]
  return groups.map(group => ({ ...group, highest: group.rows.reduce((max, row) => Math.max(max, row.count), 1) }))
})
</script>
<template>
  <div class="stack">
    <div v-if="summary || history.data.value" class="panel panel-body">
      <dl class="grid grid-cols-2 gap-4 lg:grid-cols-4">
        <div v-if="summary"><dt class="muted text-sm">Tiempo medio de primera respuesta</dt><dd class="text-lg font-semibold">{{ duration(summary.mean_first_response_seconds) }}</dd><dd><small>Tickets analizados · {{ summary.first_response_samples }}</small></dd></div>
        <div v-if="history.data.value"><dt class="muted text-sm">Tiempo medio de resolución</dt><dd class="text-lg font-semibold">{{ duration(history.data.value.mean_resolution_seconds) }}</dd><dd><small>Ciclos de resolución analizados · {{ history.data.value.resolution_samples }}</small></dd></div>
        <div v-if="summary"><dt class="muted text-sm">Antigüedad media de incidencias en espera</dt><dd class="text-lg font-semibold">{{ duration(summary.mean_pending_age_seconds) }}</dd><dd><small>Tickets analizados · {{ summary.pending_age_samples }}</small></dd></div>
        <div v-if="summary"><dt class="muted text-sm">Antigüedad máxima de incidencias en espera</dt><dd class="text-lg font-semibold">{{ duration(summary.oldest_pending_age_seconds) }}</dd><dd><small>Tickets analizados · {{ summary.pending_age_samples }}</small></dd></div>
      </dl>
      <p v-if="summary" class="muted mt-3 text-xs">La antigüedad de las incidencias actualmente en espera se mide desde su creación.</p>
    </div>
    <section class="panel panel-body stack">
      <h2>Evolución de incidencias</h2>
      <StateNotice skeleton :pending="history.isPending.value" :refreshing="history.isFetching.value && !!history.data.value"
        :error="history.error.value" :empty="history.data.value?.days.length === 0" empty-text="No hay eventos en este periodo." />
      <template v-if="history.data.value?.days.length">
        <ul class="toolbar muted">
          <li v-for="series in historySeries" :key="series.key">
            {{ series.label }} · {{ history.data.value[series.key] }}<template v-if="series.key === 'reopened'"> ({{ history.data.value.reopened_tickets }} tickets distintos)</template>
          </li>
        </ul>
        <HistoryChart :days="history.data.value.days" :from="from" :to="to" />
        <p class="muted text-xs">Los días omitidos por la API se representan con cero en la gráfica.</p>
        <details><summary class="cursor-pointer">Ver días con actividad</summary>
          <div class="table-wrap">
            <table><thead><tr><th scope="col">Día UTC</th><th v-for="series in historySeries" :key="series.key" scope="col">{{ series.label }}</th></tr></thead>
              <tbody><tr v-for="day in history.data.value.days" :key="day.date"><th scope="row">{{ day.date }}</th><td v-for="series in historySeries" :key="series.key">{{ day[series.key] }}</td></tr></tbody>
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
            <span class="distribution-track" aria-hidden="true">
              <span class="distribution-fill" :data-tone="row.tone" :style="{ width: (row.count / group.highest * 100) + '%' }"></span>
            </span>
          </li>
        </ul>
      </section>
    </div>
  </div>
</template>
