<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { useQuery } from '@tanstack/vue-query'
import { ChevronDown } from '@lucide/vue'
import { statusOf } from '../services/api'
import { detailKey, readTicket, ticketContentKey } from '../services/tickets'
import { queries } from '../services/query'
import type { TicketMessage } from '../types/api'
import StateNotice from '../components/StateNotice.vue'
import ValueBadge from '../components/ValueBadge.vue'
import UiButton from '../components/UiButton.vue'
import TicketWorkflow from '../components/TicketWorkflow.vue'
import TicketAttachments from '../components/TicketAttachments.vue'
import TicketConversation from '../components/TicketConversation.vue'
import TicketHistory from '../components/TicketHistory.vue'
import TicketInformation from '../components/TicketInformation.vue'
import TicketTracking from '../components/TicketTracking.vue'

const id = String(useRoute().params.id)
const detail = useQuery({
  queryKey: detailKey(id),
  staleTime: 0,
  queryFn: ({ signal }) => readTicket(id, signal),
})
const mountedDataTime = detail.dataUpdatedAt.value
const ticket = computed(() => detail.isError.value || detail.dataUpdatedAt.value === mountedDataTime ? undefined : detail.data.value)
const accessLost = computed(() => [403, 404].includes(statusOf(detail.error.value) ?? 0))
const panes = { information: 'Información', conversation: 'Conversación', management: 'Gestión' } as const
const pane = ref<keyof typeof panes>('conversation')
const attachmentsOpen = ref(false)
const historyOpen = ref(false)
const message = ref<TicketMessage>()

watch(accessLost, lost => {
  if (!lost) return
  message.value = undefined
  attachmentsOpen.value = false
  historyOpen.value = false
  void queries.resetQueries({ queryKey: ticketContentKey(id) })
}, { flush: 'post' })

async function attach(item: TicketMessage) {
  pane.value = 'management'
  attachmentsOpen.value = true
  await nextTick()
  message.value = item
}
</script>
<template>
  <section class="stack">
    <RouterLink class="w-fit" :to="{ name: 'tickets' }">← Volver a tickets</RouterLink>
    <StateNotice :error="detail.error.value" :pending="!ticket && detail.isFetching.value" />
    <UiButton v-if="detail.isError.value" class="w-fit" @click="detail.refetch()">Volver a consultar</UiButton>
    <header v-if="ticket" class="flex-title ticket-heading">
      <h1 class="prose-safe">{{ ticket.subject }}</h1>
      <div class="toolbar">
        <ValueBadge :value="ticket.status" />
        <ValueBadge :value="ticket.priority" />
        <ValueBadge :value="ticket.visibility" />
      </div>
    </header>
    <nav v-if="ticket" class="section-nav ticket-mobile-nav" aria-label="Secciones del ticket">
      <UiButton v-for="(title, key) in panes" :key="key" :primary="pane === key"
        :aria-pressed="pane === key" :aria-controls="'ticket-' + key" @click="pane = key">{{ title }}</UiButton>
    </nav>
    <div class="ticket-layout" :data-active-pane="pane">
      <aside id="ticket-information" class="ticket-rail" data-pane="information" aria-label="Información del ticket">
        <TicketInformation v-if="ticket" :ticket="ticket" />
      </aside>

      <div id="ticket-conversation" data-pane="conversation">
        <TicketConversation :id="id" :ticket="ticket" :access-lost="accessLost" @attach="attach" />
      </div>

      <aside id="ticket-management" class="ticket-rail stack" data-pane="management" aria-label="Gestión del ticket">
        <TicketWorkflow :id="id" :ticket="ticket" :access-lost="accessLost" />
        <TicketTracking v-if="ticket" :ticket="ticket" />
        <section class="panel" :class="{ 'ticket-panel-hidden': !ticket }">
          <h2>
            <button type="button" class="panel-toggle" :aria-expanded="attachmentsOpen" aria-controls="ticket-files"
              @click="attachmentsOpen = !attachmentsOpen">
              Adjuntos <ChevronDown class="icon" aria-hidden="true" />
            </button>
          </h2>
          <div id="ticket-files">
            <TicketAttachments v-if="attachmentsOpen" :id="id" :ticket="ticket" :access-lost="accessLost"
              :message="message" embedded @close-message="message = undefined" />
          </div>
        </section>
        <section v-if="ticket" class="panel">
          <h2>
            <button type="button" class="panel-toggle" :aria-expanded="historyOpen" aria-controls="ticket-history"
              @click="historyOpen = !historyOpen">
              Historial <ChevronDown class="icon" aria-hidden="true" />
            </button>
          </h2>
          <div id="ticket-history">
            <TicketHistory v-if="historyOpen" :id="id" :authorized="!!ticket" />
          </div>
        </section>
      </aside>
    </div>
  </section>
</template>
