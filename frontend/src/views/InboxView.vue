<script setup lang="ts">
import { ref } from 'vue'
import { useQuery } from '@tanstack/vue-query'
import { api, page } from '../services/api'
import { refreshInbox } from '../services/query'
import { useOperation } from '../composables/useOperation'
import { date, label } from '../utils/display'
import type { Notice } from '../types/api'
import UiButton from '../components/UiButton.vue'
import UiDialog from '../components/UiDialog.vue'
import StateNotice from '../components/StateNotice.vue'
import PageControls from '../components/PageControls.vue'
import TableRegion from '../components/TableRegion.vue'

const currentPage = ref(1)
const status = ref('')
const confirm = ref(false)
const { busy, error, success, run } = useOperation()
const { data, isPending, error: loadError } = useQuery({
  queryKey: ['inbox', 'list', status, currentPage],
  queryFn: ({ signal }) => page<Notice>('/api/notifications', signal, { page: currentPage.value, status: status.value || undefined }),
})

function mark(id?: string) {
  void run(() => api.patch(id ? `/api/notifications/${id}/read` : '/api/notifications/read-all', {}),
    async () => { confirm.value = false; currentPage.value = 1; await refreshInbox() },
    id ? 'Notificación marcada como leída.' : 'Notificaciones marcadas como leídas.')
}
</script>
<template>
  <section class="stack">
    <div class="flex-title"><h1>Notificaciones</h1><UiButton @click="confirm = true">Marcar todas como leídas</UiButton></div>
    <label class="field w-fit"><span>Estado de lectura</span>
      <select v-model="status" @change="currentPage = 1"><option value="">Todas</option><option value="unread">Pendientes</option><option value="read">Leídas</option></select>
    </label>
    <p v-if="success" class="notice success" role="status">{{ success }}</p>
    <StateNotice :pending="isPending" :error="loadError || (!confirm && error)" :empty="data?.data.length === 0" empty-text="No hay notificaciones en esta vista." />
    <div v-if="data?.data.length" class="panel">
      <TableRegion title="Bandeja de notificaciones">
          <thead><tr><th scope="col">Evento</th><th scope="col">Fecha</th><th scope="col">Lectura</th></tr></thead>
          <tbody><tr v-for="item in data.data" :key="item.id">
            <td><RouterLink :to="{ name: 'ticket', params: { id: item.ticket_public_id } }">{{ label(item.kind) }}</RouterLink></td>
            <td>{{ date(item.created_at) }}</td>
            <td><UiButton v-if="!item.read_at" :busy="busy" @click="mark(item.id)">Marcar como leída</UiButton><small v-else>Leída</small></td>
          </tr></tbody>
      </TableRegion>
      <PageControls v-model="currentPage" :meta="data.meta" />
    </div>
    <UiDialog v-model="confirm" title="Marcar todas como leídas" :busy="busy">
      <p>Se marcarán como leídas las notificaciones pendientes de tu bandeja.</p>
      <StateNotice :error="error" />
      <UiButton primary :busy="busy" @click="mark()">Confirmar</UiButton>
    </UiDialog>
  </section>
</template>
