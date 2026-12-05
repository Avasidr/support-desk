<script setup lang="ts">
import { computed, reactive, ref } from 'vue'
import { useQuery } from '@tanstack/vue-query'
import { resource } from '../services/api'
import { useSession } from '../stores/session'
import ReferencePicker from '../components/ReferencePicker.vue'
import StateNotice from '../components/StateNotice.vue'
import type { Scope, Summary } from '../types/dashboard'
import DashboardStatistics from '../components/DashboardStatistics.vue'
import UiButton from '../components/UiButton.vue'

const expanded = ref(false)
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
const metrics = computed(() => {
  const values = summary.data.value
  return values ? [
    ['Tickets', values.total], ['Abiertos', values.open], ['En espera', values.pending], ['Cerrados', values.closed],
    ['Asignados', values.assigned], ['Sin asignar', values.unassigned],
  ] : []
})
</script>
<template>
  <section class="stack">
    <div class="flex-title">
      <h1>Panel de soporte</h1>
      <UiButton :aria-expanded="expanded" aria-controls="dashboard-statistics" @click="expanded = !expanded">
        {{ expanded ? 'Ocultar estadísticas' : 'Mostrar estadísticas' }}
      </UiButton>
    </div>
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
    <div id="dashboard-statistics" :hidden="!expanded">
      <DashboardStatistics v-if="expanded" :scope="scope" :filters="params" :summary="summary.data.value" />
    </div>
  </section>
</template>
