<script setup lang="ts">
import { onMounted, onUnmounted, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { useQuery } from '@tanstack/vue-query'
import { Bell } from '@lucide/vue'
import { page, resource } from '../services/api'
import { markNotification } from '../services/notifications'
import { refreshInbox } from '../services/query'
import { useOperation } from '../composables/useOperation'
import type { Notice } from '../types/api'
import { date, label } from '../utils/display'
import StateNotice from './StateNotice.vue'
import UiButton from './UiButton.vue'

const props = defineProps<{ live: boolean }>()
const route = useRoute()
const trigger = ref<HTMLButtonElement>()
const panel = ref<HTMLElement>()
const open = ref(false)
const { busy, error, run } = useOperation()
const { data: count } = useQuery({
  queryKey: ['inbox', 'count'],
  queryFn: ({ signal }) => resource<{ unread_count: number }>('/api/notifications/unread-count', signal),
  refetchInterval: () => props.live ? false : 45000,
})
const recent = useQuery({
  queryKey: ['inbox', 'recent'],
  enabled: open,
  queryFn: ({ signal }) => page<Notice>('/api/notifications', signal, { per_page: 5 }),
})

function alignPanel() {
  const button = trigger.value
  const dropdown = panel.value
  if (!button || !dropdown) return
  const box = button.getBoundingClientRect()
  dropdown.style.setProperty('--popover-top', `${box.bottom + 8}px`)
  dropdown.style.setProperty('--popover-right', `${Math.max(12, document.documentElement.clientWidth - box.right)}px`)
}

function toggle(event: ToggleEvent) {
  open.value = event.newState === 'open'
  if (open.value) {
    error.value = undefined
    alignPanel()
  }
}

function close() {
  if (panel.value?.matches(':popover-open')) panel.value.hidePopover()
}

watch(() => route.fullPath, close)
onMounted(() => {
  window.addEventListener('resize', alignPanel)
  window.addEventListener('scroll', close, { passive: true })
})
onUnmounted(() => {
  window.removeEventListener('resize', alignPanel)
  window.removeEventListener('scroll', close)
})
</script>
<template>
  <button ref="trigger" class="btn" type="button" popovertarget="recent-notifications" aria-controls="recent-notifications"
    :aria-expanded="open" :aria-label="`Notificaciones, ${count?.unread_count ?? 0} pendientes`" @click="alignPanel">
    <Bell class="icon" aria-hidden="true" />
    <span v-if="count?.unread_count" class="badge" data-tone="accent" aria-hidden="true">{{ count.unread_count }}</span>
  </button>
  <section id="recent-notifications" ref="panel" class="panel inbox-popover" popover="auto"
    aria-labelledby="recent-notifications-heading" @toggle="toggle">
    <div class="panel-body stack">
      <div class="flex-title">
        <h2 id="recent-notifications-heading">Notificaciones recientes</h2>
        <RouterLink :to="{ name: 'inbox' }" @click="close">Ver bandeja completa</RouterLink>
      </div>
      <StateNotice :pending="recent.isPending.value" :error="recent.error.value || error" :empty="recent.data.value?.data.length === 0" />
      <ul v-if="recent.data.value?.data.length" class="inbox-preview">
        <li v-for="item in recent.data.value.data" :key="item.id">
          <div>
            <RouterLink :to="{ name: 'ticket', params: { id: item.ticket_public_id } }" @click="close">{{ label(item.kind) }}</RouterLink>
            <small class="block">{{ date(item.created_at) }}</small>
          </div>
          <UiButton v-if="!item.read_at" :busy="busy" @click="run(() => markNotification(item.id), refreshInbox)">Marcar como leída</UiButton>
          <small v-else>Leída</small>
        </li>
      </ul>
    </div>
  </section>
</template>
