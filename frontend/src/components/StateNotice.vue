<script setup lang="ts">
import { errorText, fieldErrors } from '../services/api'
import { label } from '../utils/display'

defineProps<{ pending?: boolean; error?: unknown; empty?: boolean; emptyText?: string; message?: string }>()
</script>
<template>
  <div v-if="error" class="notice error" role="alert">
    {{ message || errorText(error) }}
    <div v-if="fieldErrors(error).length">{{ fieldErrors(error).map(label).join(' · ') }}</div>
  </div>
  <p v-else-if="pending" class="notice" role="status">Cargando…</p>
  <p v-else-if="empty" class="notice" role="status">{{ emptyText || 'No hay resultados.' }}</p>
</template>
