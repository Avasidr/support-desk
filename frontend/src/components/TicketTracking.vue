<script setup lang="ts">
import type { TicketDetail } from '../types/api'
import { date } from '../utils/display'

defineProps<{ ticket: TicketDetail }>()
</script>
<template>
  <section class="panel panel-body stack">
    <h2>Seguimiento</h2>
    <dl class="ticket-facts">
      <div><dt>Responsable</dt><dd>{{ ticket.assignee?.name ?? 'Sin asignar' }}
        <span v-if="ticket.assignee_ineligible" class="badge" data-tone="danger">No elegible</span>
      </dd></div>
      <div><dt>Última actividad</dt><dd>{{ date(ticket.last_activity_at) }}</dd></div>
      <div><dt>Primera respuesta</dt><dd>{{ date(ticket.first_response_at) }}</dd></div>
      <div v-if="ticket.closed_at"><dt>Cierre</dt><dd>{{ date(ticket.closed_at) }}</dd></div>
    </dl>
  </section>
</template>
