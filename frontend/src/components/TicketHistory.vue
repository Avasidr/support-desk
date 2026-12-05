<script setup lang="ts">
import { ref } from 'vue'
import { useQuery } from '@tanstack/vue-query'
import { page } from '../services/api'
import { ticketContentKey, ticketUrl } from '../services/tickets'
import type { Activity } from '../types/api'
import { date, label } from '../utils/display'
import StateNotice from './StateNotice.vue'
import ValueBadge from './ValueBadge.vue'
import PageControls from './PageControls.vue'

const props = defineProps<{ id: string; authorized: boolean }>()
const currentPage = ref(1)
const { data, isPending, error } = useQuery({
  queryKey: [...ticketContentKey(props.id), 'activities', currentPage],
  enabled: () => props.authorized,
  queryFn: ({ signal }) => page<Activity>(ticketUrl(props.id) + '/activities', signal, { page: currentPage.value }),
})
const fields = ['status', 'priority', 'from', 'to', 'resolution', 'reason']

function displayValue(field: string, value: unknown) {
  if (typeof value === 'number') return '#' + value
  if (typeof value !== 'string') return ''
  return field === 'resolution' || field === 'reason' ? value : label(value)
}
</script>
<template>
  <section v-if="authorized" class="panel-body stack">
    <h2>Historial de actividades</h2>
    <StateNotice :error="error" :pending="isPending" :empty="data?.data.length === 0" />
    <ol v-if="data?.data.length" class="grid gap-3">
      <li v-for="item in data.data" :key="item.id" class="notice">
        <div class="flex-title"><strong>{{ label(item.type) }}</strong><ValueBadge :value="item.visibility" /></div>
        <small>{{ item.actor?.name }} · {{ date(item.created_at) }}</small>
        <template v-for="field in fields" :key="field">
          <p v-if="item.metadata?.[field] != null" class="prose-safe">{{ label(field) }} · {{ displayValue(field, item.metadata[field]) }}</p>
        </template>
      </li>
    </ol>
    <PageControls v-model="currentPage" :meta="data?.meta" />
  </section>
</template>
