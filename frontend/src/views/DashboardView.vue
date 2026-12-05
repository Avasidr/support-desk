<script setup lang="ts">
import { computed, reactive, ref } from 'vue'
import { useQuery } from '@tanstack/vue-query'
import { AlertCircle, ArrowRight, CheckCircle2, Clock3, Inbox, Layers3, Plus, UserRound } from '@lucide/vue'
import { resource } from '../services/api'
import { ticketPage } from '../services/tickets'
import { useSession } from '../stores/session'
import ReferencePicker from '../components/ReferencePicker.vue'
import StateNotice from '../components/StateNotice.vue'
import type { Scope, Summary } from '../types/dashboard'
import DashboardStatistics from '../components/DashboardStatistics.vue'
import UiButton from '../components/UiButton.vue'
import TicketResults from '../components/TicketResults.vue'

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
    { title: 'Total de tickets', value: values.total, icon: Layers3, tone: 'neutral' },
    { title: 'En gestión', value: values.open, icon: Inbox, tone: 'accent', detail: 'Abiertos, recibidos y en curso' },
    { title: 'En espera', value: values.pending, icon: Clock3, tone: 'warning' },
    { title: 'Cerrados', value: values.closed, icon: CheckCircle2, tone: 'positive' },
    { title: 'Sin asignar', value: values.unassigned, icon: UserRound, tone: 'neutral', detail: values.assigned + ' con responsable' },
    { title: 'Urgentes', value: values.by_priority.URGENT ?? 0, icon: AlertCircle, tone: 'danger' },
  ] : []
})
const personal = computed(() => scope.value === 'personal' || !session.support)
const queue = ref<'pending' | 'assigned' | 'unassigned'>('pending')
const queueTabs = { pending: 'Sin cerrar', assigned: 'Asignados a mí', unassigned: 'Sin asignar' } as const
const recent = useQuery(() => ticketPage(personal.value ? { mine: 1, per_page: 6 } : {
  manageable: 1, exclude_closed: 1, per_page: 6,
  assigned_to_id: queue.value === 'assigned' ? session.user?.id : undefined,
  assigned: queue.value === 'unassigned' ? 0 : undefined,
}))
</script>
<template>
  <section class="stack">
    <header class="flex-title">
      <div>
        <h1>Panel de soporte</h1>
        <p class="muted">{{ session.support ? 'Consulta el estado del servicio y retoma el trabajo de la cola.' : 'Consulta tus solicitudes y sigue su estado.' }}</p>
      </div>
      <RouterLink v-if="session.user?.department" class="btn primary" :to="{ name: 'new-ticket' }"><Plus class="icon" aria-hidden="true" /> Nuevo ticket</RouterLink>
    </header>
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
    <StateNotice skeleton :pending="summary.isPending.value" :refreshing="summary.isFetching.value && !!summary.data.value"
      :error="summary.error.value" :empty="summary.data.value?.total === 0" empty-text="No hay tickets en este alcance y periodo." />
    <dl v-if="metrics.length" class="dashboard-metrics">
      <div v-for="metric in metrics" :key="metric.title" class="panel metric-card">
        <span class="badge metric-icon" :data-tone="metric.tone"><component :is="metric.icon" class="icon" aria-hidden="true" /></span>
        <dt>{{ metric.title }}</dt><dd class="metric-value">{{ metric.value }}</dd>
        <dd v-if="metric.detail" class="muted text-xs">{{ metric.detail }}</dd>
      </div>
    </dl>
    <section class="stack" aria-labelledby="dashboard-work">
      <div class="flex-title">
        <h2 id="dashboard-work">{{ personal ? 'Mis solicitudes recientes' : 'Cola de trabajo' }}</h2>
        <RouterLink class="btn" :to="{ name: 'tickets', query: personal ? { view: 'mine' } : { view: 'queue', queue } }">
          {{ personal ? 'Ver mis tickets' : 'Abrir cola de soporte' }} <ArrowRight class="icon" aria-hidden="true" />
        </RouterLink>
      </div>
      <div v-if="!personal" class="section-nav" role="group" aria-label="Vistas de la cola">
        <UiButton v-for="(title, key) in queueTabs" :key="key" :primary="queue === key" :aria-pressed="queue === key" @click="queue = key">{{ title }}</UiButton>
      </div>
      <StateNotice skeleton :pending="recent.isPending.value" :refreshing="recent.isFetching.value && !!recent.data.value"
        :error="recent.error.value" :empty="recent.data.value?.data.length === 0"
        :empty-text="personal ? 'Aún no tienes solicitudes.' : 'No hay tickets sin cerrar en esta vista de la cola.'" />
      <TicketResults v-if="recent.data.value" :tickets="recent.data.value.data" :compact="!personal" />
    </section>
    <UiButton class="w-fit" :aria-expanded="expanded" aria-controls="dashboard-statistics" @click="expanded = !expanded">
      {{ expanded ? 'Ocultar estadísticas' : 'Mostrar estadísticas' }}
    </UiButton>
    <div id="dashboard-statistics" :hidden="!expanded">
      <DashboardStatistics v-if="expanded" :scope="scope" :filters="params" :summary="summary.data.value" />
    </div>
  </section>
</template>
