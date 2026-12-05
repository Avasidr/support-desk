<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useQuery } from '@tanstack/vue-query'
import { Paperclip } from '@lucide/vue'
import { api, page, statusOf } from '../services/api'
import { refreshTicket, ticketContentKey, ticketUrl } from '../services/tickets'
import type { TicketDetail, TicketMessage } from '../types/api'
import { useOperation } from '../composables/useOperation'
import { date } from '../utils/display'
import StateNotice from './StateNotice.vue'
import ValueBadge from './ValueBadge.vue'
import UiButton from './UiButton.vue'
import PageControls from './PageControls.vue'

const props = defineProps<{ id: string; ticket?: TicketDetail; accessLost: boolean }>()
const emit = defineEmits<{ attach: [message: TicketMessage] }>()
const messagePage = ref(1)
const url = ticketUrl(props.id) + '/messages'
const { data, isPending, isFetching, error: loadError } = useQuery({
  queryKey: [...ticketContentKey(props.id), 'messages', messagePage],
  enabled: () => !!props.ticket,
  queryFn: ({ signal }) => page<TicketMessage>(url, signal, { page: messagePage.value }),
})
const body = ref('')
const type = ref<TicketMessage['type']>('PUBLIC')
const canSend = computed(() => type.value === 'INTERNAL' ? props.ticket?.actions.add_internal_note : props.ticket?.actions.comment)
const { busy, error, success, run } = useOperation()

watch(() => [props.ticket, props.accessLost] as const, ([ticket, accessLost]) => {
  if (accessLost || (ticket && !canSend.value)) {
    body.value = ''
    type.value = ticket?.actions.add_internal_note && !ticket.actions.comment ? 'INTERNAL' : 'PUBLIC'
  }
})

function send() {
  if (!canSend.value || !body.value) return
  void run(async () => {
    try {
      return await api.post(url, { body: body.value, type: type.value })
    } catch (failure) {
      if ([403, 404].includes(statusOf(failure) ?? 0)) await refreshTicket(props.id, true)
      throw failure
    }
  }, async () => {
    body.value = ''
    await refreshTicket(props.id)
    if (!props.ticket) return
    if (data.value) messagePage.value = data.value.meta.last_page
  }, 'Mensaje guardado.')
}
</script>
<template>
  <section v-if="ticket" class="panel panel-body stack">
    <h2>Conversación</h2>
    <StateNotice :error="loadError" :pending="isPending" :refreshing="isFetching && !!data" :empty="data?.data.length === 0" empty-text="Aún no hay mensajes visibles." />
    <ul v-if="data?.data.length" class="grid gap-3">
      <li v-for="item in data.data" :key="item.id" class="ticket-message" :data-internal="item.type === 'INTERNAL'">
        <div class="flex-title">
          <strong>{{ item.author?.name ?? 'Cuenta no disponible' }}</strong>
          <small>{{ date(item.created_at) }}</small>
          <ValueBadge :value="item.type" />
        </div>
        <p class="prose-safe">{{ item.body }}</p>
        <div v-if="item.visible_attachments_count || (ticket.actions.attach && (item.type === 'PUBLIC' || ticket.actions.attach_internal))" class="toolbar">
          <small v-if="item.visible_attachments_count">{{ item.visible_attachments_count }} adjuntos</small>
          <UiButton v-if="ticket.actions.attach && (item.type === 'PUBLIC' || ticket.actions.attach_internal)" @click="emit('attach', item)">
            <Paperclip class="icon" aria-hidden="true" /> Adjuntar al mensaje #{{ item.id }}
          </UiButton>
        </div>
      </li>
    </ul>
    <PageControls v-model="messagePage" :meta="data?.meta" />
    <form v-if="ticket.actions.comment || ticket.actions.add_internal_note" class="stack" @submit.prevent="send">
      <label class="field w-fit"><span>Tipo de mensaje</span><select v-model="type">
        <option v-if="ticket.actions.comment" value="PUBLIC">Respuesta pública</option>
        <option v-if="ticket.actions.add_internal_note" value="INTERNAL">Nota interna</option>
      </select></label>
      <label class="field"><span>Mensaje</span><textarea v-model.trim="body" maxlength="10000" required></textarea></label>
      <StateNotice :error="error" />
      <p v-if="success" class="notice success" role="status">{{ success }}</p>
      <UiButton class="w-fit" primary type="submit" :busy="busy" :disabled="!canSend">Enviar mensaje</UiButton>
    </form>
  </section>
</template>
