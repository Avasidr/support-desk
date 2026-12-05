<script setup lang="ts">
import type { Ticket } from '../types/api'
import { date } from '../utils/display'
import TableRegion from './TableRegion.vue'
import ValueBadge from './ValueBadge.vue'

defineProps<{ tickets: Ticket[]; compact: boolean }>()
const ticketRoute = (ticket: Ticket) => ({ name: 'ticket', params: { id: ticket.public_id } })
</script>
<template>
  <TableRegion v-if="compact && tickets.length" title="Listado de tickets" class="panel" table-class="compact-table">
    <thead>
      <tr><th scope="col">Asunto</th><th scope="col">Estado</th><th scope="col">Prioridad</th><th scope="col">Destino</th><th scope="col">Responsable</th><th scope="col">Actividad</th></tr>
    </thead>
    <tbody>
      <tr v-for="ticket in tickets" :key="ticket.public_id">
        <td><RouterLink class="font-semibold" :to="ticketRoute(ticket)">{{ ticket.subject }}</RouterLink><small class="block">{{ ticket.category.name }}</small></td>
        <td><ValueBadge :value="ticket.status" /></td>
        <td><ValueBadge :value="ticket.priority" /></td>
        <td>{{ ticket.destination_department.name }}</td>
        <td>
          {{ ticket.assignee?.name ?? 'Sin asignar' }}
          <span v-if="ticket.assignee_ineligible" class="badge" data-tone="danger">No elegible</span>
        </td>
        <td class="whitespace-nowrap">{{ date(ticket.last_activity_at) }}</td>
      </tr>
    </tbody>
  </TableRegion>
  <ul v-else-if="tickets.length" class="ticket-cards" aria-label="Incidencias">
    <li v-for="ticket in tickets" :key="ticket.public_id" class="panel panel-body ticket-card">
      <div class="toolbar" aria-label="Estado y prioridad">
        <ValueBadge :value="ticket.status" />
        <ValueBadge :value="ticket.priority" />
        <span v-if="ticket.assignee_ineligible" class="badge" data-tone="danger">Responsable no elegible</span>
      </div>
      <h2><RouterLink :to="ticketRoute(ticket)">{{ ticket.subject }}</RouterLink></h2>
      <p class="muted text-sm">{{ ticket.destination_department.name }} · {{ ticket.category.name }}</p>
      <div class="flex-title text-sm">
        <span>{{ ticket.requester.name }}</span>
        <small>Actividad {{ date(ticket.last_activity_at) }}</small>
      </div>
    </li>
  </ul>
</template>
