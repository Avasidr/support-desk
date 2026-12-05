<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue'
import { useQuery } from '@tanstack/vue-query'
import { useRoute } from 'vue-router'
import { Plus, Search } from '@lucide/vue'
import { page, resource } from '../services/api'
import type { Params } from '../services/api'
import type { Ticket } from '../types/api'
import { label } from '../utils/display'
import { useSession } from '../stores/session'
import ReferencePicker from '../components/ReferencePicker.vue'
import PageControls from '../components/PageControls.vue'
import StateNotice from '../components/StateNotice.vue'
import TicketResults from '../components/TicketResults.vue'
import UiButton from '../components/UiButton.vue'

interface Filters {
  statuses: string[]
  priorities: string[]
  visibilities: string[]
  sort_fields: string[]
  reference_filters: string[]
}

const session = useSession()
const route = useRoute()
const view = computed(() => {
  const requested = route.query.view
  if (requested === 'mine' || requested === 'shared' || (requested === 'queue' && session.support)) return requested
  return 'all'
})
const title = computed(() => ({ mine: 'Mis tickets', shared: 'Tickets compartidos', queue: 'Cola de soporte', all: 'Todos los tickets visibles' })[view.value])
const compact = computed(() => view.value === 'queue' || (session.support && view.value === 'all'))
const currentPage = ref(1)
const showFilters = ref(false)
const search = ref('')
const filter = reactive<Params>({})
const references = reactive<Record<string, number | undefined>>({})
const ineligible = ref(false)
const { data: options, error: optionsError } = useQuery({
  queryKey: ['workspace', 'filter-options'],
  queryFn: ({ signal }) => resource<Filters>('/api/tickets/options/filters', signal),
})
const selectable = computed(() => [
  ['priority', options.value?.priorities],
  ['visibility', options.value?.visibilities],
  ['sort', options.value?.sort_fields],
] as const)
const params = computed<Params>(() => ({
  ...filter, ...references, page: currentPage.value,
  mine: view.value === 'mine' ? 1 : undefined,
  shared: view.value === 'shared' ? 1 : undefined,
  manageable: view.value === 'queue' ? 1 : undefined,
  assignee_ineligible: session.supervisor && ineligible.value ? 1 : undefined,
}))
const { data, isPending, error, refetch } = useQuery({
  queryKey: ['workspace', 'tickets', params],
  queryFn: ({ signal }) => page<Ticket>('/api/tickets', signal, params.value),
})
watch([view, ineligible, () => ({ ...filter, ...references })], () => { currentPage.value = 1 })
function clearFilters() {
  search.value = ''
  for (const key of Object.keys(filter)) delete filter[key]
  for (const key of Object.keys(references)) delete references[key]
  ineligible.value = false
}
</script>
<template>
  <section class="stack">
    <div class="flex-title">
      <h1>{{ title }}</h1>
      <RouterLink v-if="session.user?.department" class="btn primary" :to="{ name: 'new-ticket' }"><Plus class="icon" /> Nuevo ticket</RouterLink>
    </div>
    <nav class="section-nav" aria-label="Vistas de tickets">
      <RouterLink class="btn" :class="{ primary: view === 'mine' }" :aria-current-value="view === 'mine' ? 'page' : 'false'"
        :to="{ name: 'tickets', query: { view: 'mine' } }">Propios</RouterLink>
      <RouterLink class="btn" :class="{ primary: view === 'shared' }" :aria-current-value="view === 'shared' ? 'page' : 'false'"
        :to="{ name: 'tickets', query: { view: 'shared' } }">Compartidos</RouterLink>
      <RouterLink class="btn" :class="{ primary: view === 'all' }" :aria-current-value="view === 'all' ? 'page' : 'false'"
        :to="{ name: 'tickets' }">Todos los visibles</RouterLink>
      <RouterLink v-if="session.support" class="btn" :class="{ primary: view === 'queue' }" :aria-current-value="view === 'queue' ? 'page' : 'false'"
        :to="{ name: 'tickets', query: { view: 'queue' } }">Cola</RouterLink>
    </nav>
    <div class="panel panel-body stack">
      <form class="toolbar" @submit.prevent="filter.q = search.trim() || undefined">
        <label class="field grow"><span>Buscar por asunto o identificador</span><input v-model="search" type="search" maxlength="180"></label>
        <UiButton type="submit"><Search class="icon" /> Buscar</UiButton>
        <label class="field"><span>Estado</span><select v-model="filter.status">
          <option :value="undefined">Cualquiera</option>
          <option v-for="value in options?.statuses" :key="value" :value="value">{{ label(value) }}</option>
        </select></label>
        <UiButton :aria-expanded="showFilters" @click="showFilters = !showFilters">Filtros</UiButton>
      </form>
      <div v-if="showFilters" class="stack">
        <StateNotice :error="optionsError" />
        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
          <label v-for="[key, values] in selectable" :key="key" class="field">
            <span>{{ key === 'sort' ? 'Ordenar por' : label(key) }}</span>
            <select v-model="filter[key]">
              <option :value="undefined">{{ key === 'sort' ? 'Última actividad' : 'Cualquiera' }}</option>
              <option v-for="value in values" :key="value" :value="value">{{ label(value) }}</option>
            </select>
          </label>
          <label class="field"><span>Dirección</span><select v-model="filter.direction"><option :value="undefined">Descendente</option><option value="asc">Ascendente</option></select></label>
          <label class="field"><span>Asignación</span><select v-model="filter.assigned"><option :value="undefined">Cualquiera</option><option value="1">Con responsable</option><option value="0">Sin responsable</option></select></label>
          <label v-for="field in ['created_from', 'created_to']" :key="field" class="field">
            <span>{{ label(field) }}</span><input type="date" :value="filter[field]" @change="filter[field] = ($event.target as HTMLInputElement).value || undefined">
          </label>
          <ReferencePicker v-for="field in options?.reference_filters" :key="field" v-model="references[field]" :title="field" :url="`/api/tickets/options/filters/${field}`" />
        </div>
        <div class="toolbar">
          <label v-if="session.supervisor"><input v-model="ineligible" type="checkbox"> Solo responsables no elegibles</label>
          <UiButton @click="clearFilters">Limpiar filtros</UiButton>
        </div>
      </div>
    </div>
    <StateNotice :error="error" :pending="isPending" :empty="data?.data.length === 0" />
    <UiButton v-if="error" class="w-fit" @click="refetch()">Volver a consultar</UiButton>
    <div v-if="data" class="stack">
      <TicketResults :tickets="data.data" :compact="compact" />
      <PageControls v-model="currentPage" :meta="data.meta" />
    </div>
  </section>
</template>
