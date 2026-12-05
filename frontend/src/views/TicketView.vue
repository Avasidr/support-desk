<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { useQuery } from '@tanstack/vue-query'
import { api, page, statusOf } from '../services/api'
import { detailKey, readTicket, refreshTicket, ticketContentKey, ticketUrl } from '../services/tickets'
import { queries } from '../services/query'
import type { Activity, TicketMessage } from '../types/api'
import { useOperation } from '../composables/useOperation'
import { date, label } from '../utils/display'
import StateNotice from '../components/StateNotice.vue'
import ValueBadge from '../components/ValueBadge.vue'
import UiButton from '../components/UiButton.vue'
import PageControls from '../components/PageControls.vue'
import TicketWorkflow from '../components/TicketWorkflow.vue'
import TicketAttachments from '../components/TicketAttachments.vue'

const route = useRoute()
const id = String(route.params.id)
const url = ticketUrl(id)
const detail = useQuery({
  queryKey: detailKey(id),
  staleTime: 0,
  queryFn: ({ signal }) => readTicket(id, signal),
})
const mountedDataTime = detail.dataUpdatedAt.value
const ticket = computed(() => detail.isError.value || detail.dataUpdatedAt.value === mountedDataTime ? undefined : detail.data.value)
const tab = ref<'messages' | 'activities' | 'attachments'>('messages')
const messagePage = ref(1)
const activityPage = ref(1)
const messages = useQuery({
  queryKey: [...ticketContentKey(id), 'messages', messagePage],
  enabled: () => !!ticket.value && tab.value === 'messages',
  queryFn: ({ signal }) => page<TicketMessage>(url + '/messages', signal, { page: messagePage.value }),
})
const activities = useQuery({
  queryKey: [...ticketContentKey(id), 'activities', activityPage],
  enabled: () => !!ticket.value && tab.value === 'activities',
  queryFn: ({ signal }) => page<Activity>(url + '/activities', signal, { page: activityPage.value }),
})
const message = ref<TicketMessage>()
const body = ref('')
const type = ref('PUBLIC')
const { busy, error, success, run } = useOperation()
const tabs = { messages: 'Conversación', activities: 'Historial', attachments: 'Adjuntos' } as const
const activityFields = ['status', 'priority', 'from', 'to', 'resolution', 'reason']
watch(detail.error, failure => {
  if ([403, 404].includes(statusOf(failure) ?? 0)) {
    void queries.resetQueries({ queryKey: ticketContentKey(id) })
  }
}, { flush: 'post' })
function metadataValue(value: unknown) {
  if (typeof value !== 'string' && typeof value !== 'number') return ''
  return typeof value === 'number' ? '#' + value : label(value)
}
function send() {
  if (!body.value) return
  void run(async () => {
    try { return await api.post(url + '/messages', { body: body.value, type: type.value }) }
    catch (failure) {
      if ([403, 404].includes(statusOf(failure) ?? 0)) await refreshTicket(id)
      throw failure
    }
  }, async () => {
    body.value = ''
    await refreshTicket(id)
    await messages.refetch()
    if (messages.data.value) messagePage.value = messages.data.value.meta.last_page
  }, 'Mensaje guardado.')
}
function attach(item: TicketMessage) {
  message.value = item
  tab.value = 'attachments'
}
</script>
<template>
  <section class="stack">
    <RouterLink class="w-fit" :to="{ name: 'tickets' }">← Volver a tickets</RouterLink>
    <StateNotice :error="detail.error.value" :pending="!ticket && detail.isFetching.value" />
    <UiButton v-if="detail.isError.value" class="w-fit" @click="detail.refetch()">Volver a consultar</UiButton>
    <template v-if="ticket">
      <div class="flex-title"><h1 class="break-words">{{ ticket.subject }}</h1><div class="toolbar"><ValueBadge :value="ticket.status" /><ValueBadge :value="ticket.priority" /><ValueBadge :value="ticket.visibility" /></div></div>
      <div class="grid gap-4 lg:grid-cols-[minmax(0,2fr)_minmax(15rem,1fr)]">
        <div class="panel panel-body stack">
          <h2>Descripción</h2><p class="prose-safe">{{ ticket.description }}</p>
          <template v-if="ticket.resolution"><h2>Resolución</h2><p class="prose-safe">{{ ticket.resolution }}</p></template>
        </div>
        <dl class="panel panel-body grid content-start gap-2">
          <div><dt class="muted text-sm">Solicitante</dt><dd>{{ ticket.requester.name }}</dd></div>
          <div><dt class="muted text-sm">Destino y categoría</dt><dd>{{ ticket.destination_department.name }} · {{ ticket.category.name }}</dd></div>
          <div><dt class="muted text-sm">Responsable</dt><dd>{{ ticket.assignee?.name ?? 'Sin asignar' }} <span v-if="ticket.assignee_ineligible" class="badge" data-tone="danger">No elegible</span></dd></div>
          <div><dt class="muted text-sm">Creado</dt><dd>{{ date(ticket.created_at) }}</dd></div>
          <div><dt class="muted text-sm">Primera respuesta</dt><dd>{{ date(ticket.first_response_at) }}</dd></div>
        </dl>
      </div>
    </template>
    <TicketWorkflow :ticket="ticket" :id="id" :access-lost="detail.isError.value" />
    <template v-if="ticket">
      <div class="toolbar" aria-label="Secciones del ticket">
        <UiButton v-for="(title, key) in tabs" :key="key" :primary="tab === key" :aria-pressed="tab === key" @click="tab = key">{{ title }}</UiButton>
      </div>
      <section v-if="tab === 'messages'" class="panel panel-body stack">
        <h2>Conversación</h2>
        <StateNotice :error="messages.error.value" :pending="messages.isPending.value" :empty="messages.data.value?.data.length === 0" empty-text="Aún no hay mensajes visibles." />
        <ul class="grid gap-3">
          <li v-for="item in messages.data.value?.data" :key="item.id" class="panel panel-body stack">
            <div class="flex-title"><strong>{{ item.author?.name ?? 'Cuenta no disponible' }}</strong><small>{{ date(item.created_at) }}</small><ValueBadge :value="item.type" /></div>
            <p class="prose-safe">{{ item.body }}</p>
            <div class="toolbar">
              <small v-if="item.visible_attachments_count">{{ item.visible_attachments_count }} adjuntos</small>
              <UiButton v-if="ticket.actions.attach && (item.type === 'PUBLIC' || ticket.actions.attach_internal)" @click="attach(item)">Adjuntar al mensaje #{{ item.id }}</UiButton>
            </div>
          </li>
        </ul>
        <PageControls v-model="messagePage" :meta="messages.data.value?.meta" />
        <form v-if="ticket.actions.comment || ticket.actions.add_internal_note" class="stack" @submit.prevent="send">
          <label class="field w-fit"><span>Tipo de mensaje</span><select v-model="type">
            <option v-if="ticket.actions.comment" value="PUBLIC">Respuesta pública</option>
            <option v-if="ticket.actions.add_internal_note" value="INTERNAL">Nota interna</option>
          </select></label>
          <label class="field"><span>Mensaje</span><textarea v-model.trim="body" maxlength="10000" required></textarea></label>
          <StateNotice :error="error" />
          <p v-if="success" class="notice success" role="status">{{ success }}</p>
          <UiButton class="w-fit" primary type="submit" :busy="busy">Enviar mensaje</UiButton>
        </form>
      </section>
      <section v-else-if="tab === 'activities'" class="panel panel-body stack">
        <h2>Historial de actividades</h2>
        <StateNotice :error="activities.error.value" :pending="activities.isPending.value" :empty="activities.data.value?.data.length === 0" />
        <ol class="grid gap-3">
          <li v-for="item in activities.data.value?.data" :key="item.id" class="notice">
            <div class="flex-title"><strong>{{ label(item.type) }}</strong><small>{{ item.actor?.name }} · {{ date(item.created_at) }}</small><ValueBadge :value="item.visibility" /></div>
            <div v-for="field in activityFields" :key="field">
              <p v-if="item.metadata?.[field] != null" class="prose-safe">{{ label(field) }} · {{ field === 'resolution' || field === 'reason' ? item.metadata[field] : metadataValue(item.metadata[field]) }}</p>
            </div>
          </li>
        </ol>
        <PageControls v-model="activityPage" :meta="activities.data.value?.meta" />
      </section>
    </template>
    <TicketAttachments v-if="tab === 'attachments'" :id="id" :ticket="ticket" :access-lost="detail.isError.value"
      :message="message" @close-message="message = undefined" />
  </section>
</template>
