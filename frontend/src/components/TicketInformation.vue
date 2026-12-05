<script setup lang="ts">
import type { TicketDetail } from '../types/api'
import { date } from '../utils/display'

defineProps<{ ticket: TicketDetail }>()
</script>
<template>
  <section class="panel panel-body stack">
    <h2>Información</h2>
    <dl class="ticket-facts">
      <div><dt>Solicitante</dt><dd>{{ ticket.requester.name }}</dd></div>
      <div><dt>Departamento de origen</dt><dd>{{ ticket.requester_department.name }}</dd></div>
      <div><dt>Destino</dt><dd>{{ ticket.destination_department.name }}</dd></div>
      <div><dt>Categoría</dt><dd>{{ ticket.category.name }}</dd></div>
      <div><dt>Creado</dt><dd>{{ date(ticket.created_at) }}</dd></div>
    </dl>
    <div><h3>Descripción</h3><p class="prose-safe">{{ ticket.description }}</p></div>
    <div v-if="ticket.resolution"><h3>Resolución</h3><p class="prose-safe">{{ ticket.resolution }}</p></div>
  </section>
</template>
