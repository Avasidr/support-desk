<script setup lang="ts">
import { computed, ref } from 'vue'
import { LifeBuoy } from '@lucide/vue'
import { useRoute, useRouter } from 'vue-router'
import UiButton from '../components/UiButton.vue'
import StateNotice from '../components/StateNotice.vue'
import { useSession } from '../stores/session'
import { useOperation } from '../composables/useOperation'
import { statusOf } from '../services/api'

const session = useSession()
const router = useRouter()
const route = useRoute()
const email = ref('')
const password = ref('')
const { busy, error, run } = useOperation()
const loginMessage = computed(() => [401, 422].includes(statusOf(error.value) ?? 0) ? 'Comprueba el correo y la contraseña.' : undefined)

function login() {
  void run(() => session.signIn(email.value, password.value), async () => {
    password.value = ''
    const redirect = route.query.redirect
    await router.replace(typeof redirect === 'string' && redirect.startsWith('/') && !redirect.startsWith('//') ? redirect : { name: 'dashboard' })
  })
}
</script>
<template>
  <main class="login">
    <section class="panel stack">
      <div class="brand"><span class="brand-mark"><LifeBuoy class="icon" /></span> Support Desk</div>
      <h1>Iniciar sesión</h1>
      <form class="stack" @submit.prevent="login">
        <label class="field"><span>Correo electrónico</span><input v-model.trim="email" type="email" required autocomplete="username"></label>
        <label class="field"><span>Contraseña</span><input v-model="password" type="password" required autocomplete="current-password"></label>
        <StateNotice :error="error" :message="loginMessage" />
        <UiButton type="submit" primary :busy="busy">{{ busy ? 'Iniciando sesión…' : 'Iniciar sesión' }}</UiButton>
      </form>
    </section>
  </main>
</template>
