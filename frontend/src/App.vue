<script setup lang="ts">
import { watch } from 'vue'
import { useRouter } from 'vue-router'
import { useSession } from './stores/session'
import { usePreferences } from './stores/preferences'

usePreferences()
const session = useSession()
const router = useRouter()
watch(() => session.user, user => {
  const route = router.currentRoute.value
  if (!user && route.name && route.name !== 'login') {
    void router.replace({ name: 'login', query: { redirect: route.fullPath } })
  } else if (user && !session.admin && route.name === 'admin') {
    void router.replace({ name: 'dashboard' })
  } else if (user && !user.department && route.name === 'new-ticket') {
    void router.replace({ name: 'tickets' })
  }
})
</script>
<template>
  <RouterView v-slot="{ Component, route }">
    <component :is="Component" :key="route.name === 'login' ? 'login' : session.revision" />
  </RouterView>
</template>
