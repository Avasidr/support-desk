<script setup lang="ts">
import { Gauge, Inbox, Layers3, LifeBuoy, Settings2, Ticket, Bell } from '@lucide/vue'
import { useRoute } from 'vue-router'
import { useSession } from '../stores/session'

const session = useSession()
const route = useRoute()
</script>
<template>
  <div class="brand mb-7"><span class="brand-mark"><LifeBuoy class="icon" /></span> Support Desk</div>
  <nav class="grid gap-1" aria-label="Navegación principal">
    <RouterLink :to="{ name: 'dashboard' }"><Gauge class="icon" /> Panel</RouterLink>
    <p class="muted mt-4 px-2 text-xs font-semibold">TICKETS</p>
    <RouterLink :to="{ name: 'tickets', query: { view: 'mine' } }" :aria-current="route.name === 'tickets' && route.query.view === 'mine' ? 'page' : undefined"><Ticket class="icon" /> Mis tickets</RouterLink>
    <RouterLink v-if="session.support" :to="{ name: 'tickets', query: { view: 'queue' } }" :aria-current="route.name === 'tickets' && route.query.view === 'queue' ? 'page' : undefined"><Inbox class="icon" /> Cola de soporte</RouterLink>
    <RouterLink :to="{ name: 'tickets' }" :aria-current="route.name === 'tickets' && !route.query.view ? 'page' : undefined"><Layers3 class="icon" /> Todos los visibles</RouterLink>
    <p class="muted mt-4 px-2 text-xs font-semibold">ESPACIO DE TRABAJO</p>
    <RouterLink :to="{ name: 'inbox' }"><Bell class="icon" /> Notificaciones</RouterLink>
    <RouterLink v-if="session.admin" :to="{ name: 'admin' }"><Settings2 class="icon" /> Administración</RouterLink>
  </nav>
</template>
