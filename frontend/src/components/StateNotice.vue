<script setup lang="ts">
import { errorText, fieldErrors } from '../services/api'
import { label } from '../utils/display'

defineProps<{ pending?: boolean; refreshing?: boolean; skeleton?: boolean; error?: unknown; empty?: boolean; emptyText?: string; message?: string }>()
</script>
<template>
  <div v-if="error" class="notice error" role="alert">
    {{ message || errorText(error) }}
    <div v-if="fieldErrors(error).length">{{ fieldErrors(error).map(label).join(' · ') }}</div>
  </div>
  <div v-else-if="pending && skeleton" class="skeleton" role="status">
    <span class="sr-only">Cargando…</span>
    <span v-for="line in 3" :key="line" aria-hidden="true"></span>
  </div>
  <p v-else-if="pending" class="notice" role="status">Cargando…</p>
  <p v-else-if="refreshing" class="muted text-xs" role="status">Actualizando…</p>
  <p v-else-if="empty" class="notice" role="status">{{ emptyText || 'No hay resultados.' }}</p>
</template>
