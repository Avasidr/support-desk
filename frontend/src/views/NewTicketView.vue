<script setup lang="ts">
import { ref } from 'vue'
import { useQuery } from '@tanstack/vue-query'
import { useRouter } from 'vue-router'
import { api, resource } from '../services/api'
import { refreshWorkspace } from '../services/query'
import type { Category, Named, TicketDetail } from '../types/api'
import { useOperation } from '../composables/useOperation'
import CategoryField from '../components/CategoryField.vue'
import StateNotice from '../components/StateNotice.vue'
import UiButton from '../components/UiButton.vue'

const router = useRouter()
const subject = ref('')
const description = ref('')
const department = ref<number>()
const category = ref<number>()
const visibility = ref('PRIVATE')
const { busy, error, uncertain, run } = useOperation()
const { data: departments, error: departmentsError, isPending } = useQuery({
  queryKey: ['workspace', 'create-departments'],
  staleTime: 0,
  queryFn: ({ signal }) => resource<Named[]>('/api/tickets/options/departments', signal),
})
const { data: categories, error: categoriesError, isFetching: fetchingCategories } = useQuery({
  queryKey: ['workspace', 'create-categories', department],
  enabled: () => department.value !== undefined,
  staleTime: 0,
  queryFn: ({ signal }) => resource<Category[]>('/api/tickets/options/categories', signal, { destination_department_id: department.value }),
})
function submit() {
  void run(async () => (await api.post<{ data: TicketDetail }>('/api/tickets', {
    subject: subject.value, description: description.value, destination_department_id: department.value,
    category_id: category.value, visibility: visibility.value,
  })).data.data, async ticket => {
    await router.replace({ name: 'ticket', params: { id: ticket.public_id } })
    void refreshWorkspace()
  })
}
</script>
<template>
  <section class="stack">
    <h1>Nuevo ticket</h1>
    <StateNotice :pending="isPending || fetchingCategories" :error="departmentsError || categoriesError" :empty="departments?.length === 0" empty-text="No hay departamentos que admitan tickets." />
    <form class="panel panel-body stack max-w-3xl" @submit.prevent="submit">
      <label class="field"><span>Asunto</span><input v-model.trim="subject" required minlength="3" maxlength="180"></label>
      <label class="field"><span>Descripción</span><textarea v-model.trim="description" required maxlength="10000"></textarea></label>
      <div class="grid gap-3 sm:grid-cols-2">
        <label class="field"><span>Departamento de destino</span><select v-model="department" required @change="category = undefined">
          <option :value="undefined" disabled>Elige un destino</option>
          <option v-for="item in departments" :key="item.id" :value="item.id">{{ item.name }}</option>
        </select></label>
        <CategoryField v-model="category" :categories="categories" :disabled="fetchingCategories" />
      </div>
      <label class="field"><span>Visibilidad</span><select v-model="visibility">
        <option value="PRIVATE">Privado</option><option value="DEPARTMENT">Departamental</option><option value="ORGANIZATION">Organización</option>
      </select></label>
      <StateNotice :error="error" :message="uncertain ? 'No se pudo confirmar el alta. Consulta Mis tickets antes de volver a enviar.' : undefined" />
      <div class="toolbar"><UiButton primary type="submit" :busy="busy" :disabled="!category || fetchingCategories">Crear ticket</UiButton><RouterLink class="btn" :to="{ name: 'tickets' }">Cancelar</RouterLink></div>
    </form>
  </section>
</template>
