<script setup lang="ts">
import { ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { LogOut, Menu } from '@lucide/vue'
import DeskNavigation from '../components/DeskNavigation.vue'
import NotificationBell from '../components/NotificationBell.vue'
import StateNotice from '../components/StateNotice.vue'
import UiButton from '../components/UiButton.vue'
import UiDialog from '../components/UiDialog.vue'
import { useSession } from '../stores/session'
import { usePreferences } from '../stores/preferences'
import { useOperation } from '../composables/useOperation'
import { useRealtime } from '../composables/useRealtime'
import { label } from '../utils/display'

const route = useRoute()
const session = useSession()
const preferences = usePreferences()
const live = useRealtime()
const mobile = ref(false)
const { busy, error, run } = useOperation()
watch(() => route.fullPath, () => { mobile.value = false })
</script>
<template>
  <div v-if="session.user" class="shell">
    <a class="skip-link btn" href="#main-content">Saltar al contenido</a>
    <aside class="sidebar"><DeskNavigation /></aside>
    <UiDialog v-model="mobile" title="Navegación"><div class="sidebar"><DeskNavigation /></div></UiDialog>
    <div class="min-w-0">
      <header class="topbar">
        <div class="flex items-center gap-2">
          <UiButton class="mobile-menu" aria-label="Abrir navegación" @click="mobile = true"><Menu class="icon" /></UiButton>
          <div class="leading-tight">
            <strong>{{ session.user.name }}</strong>
            <small class="block">{{ session.user.department?.name ?? label(session.user.role) }}</small>
          </div>
        </div>
        <div class="toolbar items-center">
          <label><span class="sr-only">Tema</span><select v-model="preferences.theme">
            <option value="system">Sistema</option><option value="light">Claro</option><option value="dark">Oscuro</option>
          </select></label>
          <NotificationBell :live="live" />
          <UiButton aria-label="Cerrar sesión" :busy="busy" @click="run(session.signOut, () => undefined)"><LogOut class="icon" /></UiButton>
        </div>
      </header>
      <main id="main-content" class="content" tabindex="-1">
        <StateNotice :error="error" />
        <RouterView v-slot="{ Component }"><component :is="Component" :key="String(route.name) + String(route.params.id ?? '')" /></RouterView>
      </main>
    </div>
  </div>
</template>
