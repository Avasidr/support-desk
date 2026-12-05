<script setup lang="ts">
import { ref, watch } from 'vue'
import { useQuery } from '@tanstack/vue-query'
import type { Named } from '../types/api'
import { page } from '../services/api'
import { label } from '../utils/display'
import PageControls from './PageControls.vue'
import StateNotice from './StateNotice.vue'
import UiDialog from './UiDialog.vue'
import UiButton from './UiButton.vue'

const props = defineProps<{ title: string; url: string; search?: boolean }>()
const model = defineModel<number | undefined>({ required: true })
const currentPage = ref(1)
const open = ref(false)
const searchText = ref('')
const q = ref('')
const selected = ref('')
const { data, isPending, isFetching, error } = useQuery({
  queryKey: ['workspace', 'reference', () => props.url, currentPage, q],
  enabled: open,
  staleTime: 0,
  queryFn: ({ signal }) => page<Named>(props.url, signal, { page: currentPage.value, q: q.value || undefined }),
})
function choose(item?: Named) {
  model.value = item?.id
  selected.value = item?.name ?? ''
  open.value = false
}
watch(() => props.url, () => { currentPage.value = 1; q.value = ''; searchText.value = '' })
watch(model, value => { if (!value) selected.value = '' })
</script>
<template>
  <div class="field">
    <span>{{ label(title) }}</span>
    <UiButton :aria-label="label(title) + ' · ' + (selected || (model ? '#' + model : 'Seleccionar'))" @click="open = true">{{ selected || (model ? '#' + model : 'Seleccionar') }}</UiButton>
    <UiDialog v-model="open" :title="label(title)">
      <form v-if="search" class="toolbar" @submit.prevent="q = searchText.trim(); currentPage = 1">
        <label class="field grow"><span>Nombre</span><input v-model="searchText" type="search" maxlength="120"></label>
        <UiButton type="submit">Buscar</UiButton>
      </form>
      <UiButton @click="choose()">Quitar selección</UiButton>
      <StateNotice :pending="isPending" :refreshing="isFetching && !!data" :error="error" :empty="data?.data.length === 0" />
      <ul v-if="!error && data?.data.length" class="grid gap-1">
        <li v-for="item in data.data" :key="item.id"><UiButton class="w-full !justify-start" @click="choose(item)">{{ item.name }}</UiButton></li>
      </ul>
      <PageControls v-model="currentPage" :meta="data?.meta" />
    </UiDialog>
  </div>
</template>
