<script setup lang="ts">
import type { Page } from '../types/api'
import UiButton from './UiButton.vue'

defineProps<{ meta?: Page<unknown>['meta'] }>()
const page = defineModel<number>({ required: true })
</script>
<template>
  <div v-if="meta" class="toolbar justify-between px-3 py-2" aria-label="Paginación">
    <small v-if="meta.total">{{ meta.from ?? 0 }}–{{ meta.to ?? 0 }} de {{ meta.total }}</small>
    <div v-if="meta.last_page > 1 || page > 1" class="toolbar">
      <UiButton :disabled="page <= 1" @click="page--">Anterior</UiButton>
      <span>Página {{ page }} de {{ meta.last_page }}</span>
      <UiButton :disabled="page >= meta.last_page" @click="page++">Siguiente</UiButton>
    </div>
  </div>
</template>
