<script setup lang="ts">
import { computed, onUnmounted, ref } from 'vue'
import { useQuery } from '@tanstack/vue-query'
import { useRouter } from 'vue-router'
import { api, errorText, resource, statusOf } from '../services/api'
import { refreshWorkspace } from '../services/query'
import { uploadTicketFile } from '../services/tickets'
import { extensions, validateFile } from '../utils/attachments'
import type { CreationCategory, Named, TicketDetail } from '../types/api'
import { useOperation } from '../composables/useOperation'
import { useSession } from '../stores/session'
import CategoryField from '../components/CategoryField.vue'
import StateNotice from '../components/StateNotice.vue'
import UiButton from '../components/UiButton.vue'
import TicketCreationSummary from '../components/TicketCreationSummary.vue'

const router = useRouter()
const session = useSession()
const subject = ref('')
const description = ref('')
const department = ref<number>()
const category = ref<number>()
const visibility = ref('PRIVATE')
const visibilityHelp: Record<string, string> = {
  PRIVATE: 'Lo pueden consultar tu cuenta y el personal de soporte autorizado.',
  DEPARTMENT: 'También lo pueden consultar las cuentas de tu departamento de origen.',
  ORGANIZATION: 'También lo pueden consultar las cuentas activas de la organización.',
}
const files = ref<File[]>([])
const created = ref<TicketDetail>()
const failures = ref<{ name: string; message: string }[]>([])
const uploading = ref('')
const transfer = new AbortController()
onUnmounted(() => transfer.abort())
const invalidFile = computed(() => {
  for (const file of files.value) {
    const validation = validateFile(file)
    if (validation) return file.name + ' · ' + validation
  }
  return ''
})
const { busy, error, uncertain, run } = useOperation()
const { data: departments, error: departmentsError, isPending } = useQuery({
  queryKey: ['workspace', 'create-departments'],
  staleTime: 0,
  queryFn: ({ signal }) => resource<Named[]>('/api/tickets/options/departments', signal),
})
const { data: categories, error: categoriesError, isLoading: loadingCategories } = useQuery({
  queryKey: ['workspace', 'create-categories', department],
  enabled: () => department.value !== undefined,
  staleTime: 0,
  queryFn: ({ signal }) => resource<CreationCategory[]>('/api/tickets/options/categories', signal, { destination_department_id: department.value }),
})
const selectedDepartment = computed(() => departments.value?.find(item => item.id === department.value))
const selectedCategory = computed(() => categories.value?.find(item => item.id === category.value))
function chooseFiles(event: Event) {
  files.value = Array.from((event.target as HTMLInputElement).files ?? [])
}

function submit() {
  if (created.value || !selectedDepartment.value || !selectedCategory.value || invalidFile.value) return
  void run(async () => (await api.post<{ data: TicketDetail }>('/api/tickets', {
    subject: subject.value, description: description.value, destination_department_id: department.value,
    category_id: category.value, visibility: visibility.value,
  })).data.data, async ticket => {
    if (transfer.signal.aborted) return
    created.value = ticket
    void refreshWorkspace({ queryKey: ['workspace'], predicate: ({ queryKey: [, group] }) => group === 'tickets' || group === 'dashboard' })
    for (const file of files.value) {
      if (transfer.signal.aborted) return
      uploading.value = file.name
      try {
        await uploadTicketFile(ticket.public_id, file, { signal: transfer.signal })
      } catch (failure) {
        const status = statusOf(failure)
        const message = !status || status >= 500 ? 'Comprueba si se guardó en Adjuntos antes de reenviarlo.' : errorText(failure)
        failures.value.push({ name: file.name, message })
      }
    }
    uploading.value = ''
    if (!transfer.signal.aborted && !failures.value.length) {
      await router.replace({ name: 'ticket', params: { id: ticket.public_id } })
    }
  })
}
</script>
<template>
  <section class="stack">
    <h1>Nuevo ticket</h1>
    <div v-if="created" class="panel panel-body stack">
      <p class="notice success" role="status">Ticket creado.</p>
      <p v-if="uploading" role="status">Subiendo {{ uploading }}…</p>
      <div v-if="failures.length" class="notice error" role="alert">
        <p>Revisa estos adjuntos desde el detalle del ticket.</p>
        <ul class="list-disc ps-5"><li v-for="(failure, index) in failures" :key="index">{{ failure.name }} · {{ failure.message }}</li></ul>
      </div>
      <RouterLink v-if="!uploading" class="btn primary w-fit" :to="{ name: 'ticket', params: { id: created.public_id } }">Abrir ticket creado</RouterLink>
    </div>
    <template v-else>
      <StateNotice skeleton :pending="isPending || loadingCategories" :error="departmentsError || categoriesError"
        :empty="departments?.length === 0 || categories?.length === 0"
        :empty-text="departments?.length === 0 ? 'No hay departamentos que admitan tickets.' : 'Este destino no tiene categorías disponibles.'" />
      <div class="ticket-creation">
        <form class="panel panel-body stack" @submit.prevent="submit">
          <fieldset v-if="session.user" class="ticket-requester">
            <legend>Solicitante</legend>
            <dl class="ticket-facts">
              <div><dt>Nombre</dt><dd>{{ session.user.name }}</dd></div>
              <div><dt>Departamento de origen</dt><dd>{{ session.user.department?.name }}</dd></div>
              <div><dt>Correo</dt><dd>{{ session.user.email }}</dd></div>
            </dl>
          </fieldset>
          <label class="field"><span>Asunto</span><input v-model.trim="subject" required minlength="3" maxlength="180"></label>
          <label class="field"><span>Descripción</span><textarea v-model.trim="description" required maxlength="10000"></textarea></label>
          <div class="grid gap-3 sm:grid-cols-2">
            <label class="field"><span>Departamento de destino</span><select v-model="department" required @change="category = undefined">
              <option :value="undefined" disabled>Elige un destino</option>
              <option v-for="item in departments" :key="item.id" :value="item.id">{{ item.name }}</option>
            </select></label>
            <CategoryField v-model="category" :categories="categories" :disabled="loadingCategories" describe-hierarchy />
          </div>
          <label class="field"><span>Visibilidad</span><select v-model="visibility" aria-describedby="creation-visibility">
            <option value="PRIVATE">Privado</option><option value="DEPARTMENT">Departamental</option><option value="ORGANIZATION">Organización</option>
          </select></label>
          <p id="creation-visibility" class="muted text-sm">{{ visibilityHelp[visibility] }}</p>
          <label class="field"><span>Adjuntos opcionales</span>
            <input type="file" multiple :accept="extensions.map(ext => '.' + ext).join(',')" :disabled="busy" @change="chooseFiles">
            <small>Hasta 10 MiB por archivo. Se suben individualmente después de crear el ticket.</small>
          </label>
          <p v-if="invalidFile" class="notice error" role="alert">{{ invalidFile }}</p>
          <StateNotice :error="error" :message="uncertain ? 'No se pudo confirmar el alta. Consulta Mis tickets antes de volver a enviar.' : undefined" />
          <div class="toolbar">
            <UiButton primary type="submit" :busy="busy" :disabled="!selectedCategory || !!invalidFile">Crear ticket</UiButton>
            <RouterLink class="btn" :to="{ name: 'tickets' }">Cancelar</RouterLink>
          </div>
        </form>
        <TicketCreationSummary :subject="subject" :destination="selectedDepartment" :category="selectedCategory" :visibility="visibility" />
      </div>
    </template>
  </section>
</template>
