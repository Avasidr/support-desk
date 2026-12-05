<script setup lang="ts">
import { computed, onUnmounted, ref, watch } from 'vue'
import { useQuery } from '@tanstack/vue-query'
import { Download, Paperclip } from '@lucide/vue'
import type { Attachment, TicketDetail, TicketMessage } from '../types/api'
import { api, page, statusOf } from '../services/api'
import { queries } from '../services/query'
import { detailKey, refreshTicket, ticketContentKey, ticketUrl, uploadTicketFile } from '../services/tickets'
import { useOperation } from '../composables/useOperation'
import { extensions, sizeLabel, validateFile } from '../utils/attachments'
import { date } from '../utils/display'
import UiButton from './UiButton.vue'
import UiDialog from './UiDialog.vue'
import StateNotice from './StateNotice.vue'
import ValueBadge from './ValueBadge.vue'
import PageControls from './PageControls.vue'

const props = defineProps<{ id: string; ticket?: TicketDetail; accessLost: boolean; message?: TicketMessage; embedded?: boolean }>()
const emit = defineEmits<{ closeMessage: [] }>()
const currentPage = ref(1)
const open = ref(false)
const file = ref<File>()
const input = ref<HTMLInputElement>()
const progress = ref<number>()
const validation = ref('')
const uncertain = ref(false)
const checked = ref(false)
const retryConfirmed = ref(false)
const visibility = ref('PUBLIC')
const { busy, error, success, run } = useOperation()
const transfer = new AbortController()
const key = ticketContentKey(props.id)
const url = ticketUrl(props.id) + '/attachments'
const listing = useQuery({
  queryKey: [...key, 'attachments', currentPage],
  enabled: () => !!props.ticket,
  queryFn: ({ signal }) => page<Attachment>(url, signal, { page: currentPage.value }),
})
const internalMessage = computed(() => props.message?.type === 'INTERNAL')
watch(() => props.message, message => {
  if (!message) return
  visibility.value = message.type === 'INTERNAL' ? 'SUPPORT' : 'PUBLIC'
  open.value = true
}, { immediate: true })
watch(open, value => { if (!value) emit('closeMessage') })
watch(() => [props.ticket, props.accessLost] as const, ([ticket, accessLost]) => {
  if (accessLost || (ticket && (!ticket.actions.attach || (internalMessage.value && !ticket.actions.attach_internal)))) {
    open.value = false
    file.value = undefined
    if (input.value) input.value.value = ''
  }
})
onUnmounted(() => transfer.abort())

function selectFile(event: Event) {
  file.value = (event.target as HTMLInputElement).files?.[0]
  validation.value = file.value ? validateFile(file.value) : ''
  uncertain.value = false
  checked.value = false
  retryConfirmed.value = false
  error.value = undefined
  success.value = ''
}

async function checkList() {
  const result = await listing.refetch()
  if (result.isSuccess) {
    currentPage.value = result.data.meta.last_page
    checked.value = (await listing.refetch()).isSuccess
  }
}

function upload() {
  if (!props.ticket?.actions.attach || (internalMessage.value && !props.ticket.actions.attach_internal)
    || !file.value || validation.value || (uncertain.value && !retryConfirmed.value)) return
  const selectedFile = file.value
  progress.value = 0
  void run(async () => {
    try {
      return await uploadTicketFile(props.id, selectedFile, {
        signal: transfer.signal,
        messageId: props.message?.id,
        visibility: visibility.value,
        progress: value => { progress.value = value },
      })
    } catch (failure) {
      const status = statusOf(failure)
      if (status === 403 || status === 404) await refreshTicket(props.id, true)
      uncertain.value = !status || status >= 500
      checked.value = false
      retryConfirmed.value = false
      if (uncertain.value) await checkList()
      throw failure
    } finally { progress.value = undefined }
  }, async () => {
    file.value = undefined
    if (input.value) input.value.value = ''
    uncertain.value = false
    open.value = false
    await Promise.all([
      queries.invalidateQueries({ queryKey: key }),
      queries.invalidateQueries({ queryKey: detailKey(props.id) }),
    ])
  }, 'Archivo guardado.')
}

function download(attachment: Attachment) {
  void run(async () => {
    const response = await api.get<Blob>(url + '/' + encodeURIComponent(attachment.id) + '/download', {
      responseType: 'blob', signal: transfer.signal, headers: { Accept: 'application/octet-stream, application/json' },
    })
    if (transfer.signal.aborted) return
    const downloadUrl = URL.createObjectURL(response.data)
    const link = document.createElement('a')
    link.href = downloadUrl
    link.download = attachment.original_name
    link.click()
    window.setTimeout(() => URL.revokeObjectURL(downloadUrl), 1000)
  }, () => undefined)
}
</script>
<template>
  <section v-if="ticket" class="panel-body stack" :class="{ panel: !embedded }" aria-label="Archivos adjuntos">
    <div class="flex-title">
      <small v-if="embedded">{{ ticket.visible_attachments_count }} archivos</small>
      <h2 v-else>Adjuntos <small>({{ ticket.visible_attachments_count }})</small></h2>
      <UiButton v-if="ticket.actions.attach" @click="open = true; visibility = 'PUBLIC'; error = undefined"><Paperclip class="icon" /> Adjuntar archivo</UiButton>
    </div>
    <p v-if="success" class="notice success" role="status">{{ success }}</p>
    <StateNotice :error="listing.error.value || (!open && error)" :pending="listing.isPending.value"
      :refreshing="listing.isFetching.value && !!listing.data.value" :empty="listing.data.value?.data.length === 0" empty-text="No hay adjuntos visibles." />
    <ul class="grid gap-3">
      <li v-for="item in listing.data.value?.data" :key="item.id" class="flex-title">
        <div class="min-w-0 break-words"><UiButton :aria-label="'Descargar ' + item.original_name" :busy="busy" @click="download(item)"><Download class="icon" /> {{ item.original_name }}</UiButton>
          <small class="block">{{ sizeLabel(item.size_bytes) }} · {{ date(item.created_at) }} · {{ item.message_id ? 'Mensaje #' + item.message_id : 'Ticket' }}</small></div>
        <ValueBadge :value="item.visibility" />
      </li>
    </ul>
    <PageControls v-model="currentPage" :meta="listing.data.value?.meta" />
  </section>
  <UiDialog v-model="open" :title="message ? 'Adjuntar al mensaje #' + message.id : 'Adjuntar al ticket'" :busy="busy">
      <StateNotice v-if="!ticket" pending />
      <form v-show="ticket?.actions.attach" class="stack" @submit.prevent="upload">
        <label class="field"><span>Archivo (máximo 10 MiB)</span><input ref="input" type="file" :accept="extensions.map(ext => '.' + ext).join(',')" :disabled="busy" @change="selectFile"></label>
        <label v-if="ticket?.actions.attach_internal" class="field"><span>Visibilidad</span>
          <select v-model="visibility" :disabled="internalMessage || busy"><option value="PUBLIC">Público</option><option value="SUPPORT">Solo soporte</option></select>
        </label>
        <p v-if="validation" role="alert" class="notice error">{{ validation }}</p>
        <StateNotice :error="error" />
        <div v-if="uncertain" class="notice stack">
          <p>La subida puede haberse guardado. Revisa los archivos recientes antes de repetirla.</p>
          <UiButton :busy="busy" @click="checkList">Actualizar adjuntos</UiButton>
          <ul v-if="checked && listing.data.value?.data.length" aria-label="Últimos adjuntos visibles">
            <li v-for="item in listing.data.value.data" :key="item.id">{{ item.original_name }} · {{ date(item.created_at) }}</li>
          </ul>
          <label v-if="checked"><input v-model="retryConfirmed" type="checkbox"> He comprobado que el archivo no aparece</label>
        </div>
        <progress v-if="busy" :value="progress" max="100" aria-label="Progreso de envío"></progress>
        <UiButton primary type="submit" :busy="busy" :disabled="!file || !!validation || (uncertain && !retryConfirmed)">Subir archivo</UiButton>
      </form>
  </UiDialog>
</template>
