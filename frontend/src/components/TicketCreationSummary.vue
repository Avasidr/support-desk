<script setup lang="ts">
import type { Named } from '../types/api'
import ValueBadge from './ValueBadge.vue'

defineProps<{ subject: string; destination?: Named; category?: Named; visibility: string }>()
</script>
<template>
  <aside class="panel panel-body stack ticket-rail" aria-label="Resumen del nuevo ticket">
    <h2>Resumen de selecciones</h2>
    <dl class="ticket-facts">
      <div><dt>Asunto</dt><dd>{{ subject || 'Sin indicar' }}</dd></div>
      <div><dt>Destino</dt><dd>{{ destination?.name ?? 'Sin seleccionar' }}</dd></div>
      <div><dt>Categoría</dt><dd>{{ category?.name ?? 'Sin seleccionar' }}</dd></div>
      <div><dt>Visibilidad</dt><dd><ValueBadge :value="visibility" /></dd></div>
    </dl>
  </aside>
</template>
