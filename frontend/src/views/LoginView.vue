<script setup lang="ts">
import { computed, ref } from 'vue'
import { Eye, EyeOff, LifeBuoy } from '@lucide/vue'
import { useRoute, useRouter } from 'vue-router'
import UiButton from '../components/UiButton.vue'
import StateNotice from '../components/StateNotice.vue'
import { useSession } from '../stores/session'
import { usePreferences } from '../stores/preferences'
import { useOperation } from '../composables/useOperation'
import { statusOf } from '../services/api'

const session = useSession()
const preferences = usePreferences()
const router = useRouter()
const route = useRoute()
const email = ref('')
const password = ref('')
const showPassword = ref(false)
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
      <div class="flex-title">
        <div class="brand"><span class="brand-mark"><LifeBuoy class="icon" aria-hidden="true" /></span> Support Desk</div>
        <label><span class="sr-only">Tema</span><select v-model="preferences.theme">
          <option value="system">Sistema</option><option value="light">Claro</option><option value="dark">Oscuro</option>
        </select></label>
      </div>
      <h1>Iniciar sesión</h1>
      <form class="stack" @submit.prevent="login">
        <label class="field"><span>Correo electrónico</span><input v-model.trim="email" type="email" required autocomplete="username"></label>
        <div class="field">
          <label for="login-password" class="text-sm font-semibold">Contraseña</label>
          <div class="login-password">
            <input id="login-password" v-model="password" :type="showPassword ? 'text' : 'password'" required autocomplete="current-password">
            <UiButton :aria-label="showPassword ? 'Ocultar contraseña' : 'Mostrar contraseña'" aria-controls="login-password" @click="showPassword = !showPassword">
              <EyeOff v-if="showPassword" class="icon" aria-hidden="true" /><Eye v-else class="icon" aria-hidden="true" />
            </UiButton>
          </div>
        </div>
        <StateNotice :error="error" :message="loginMessage" />
        <UiButton type="submit" primary :busy="busy">{{ busy ? 'Iniciando sesión…' : 'Iniciar sesión' }}</UiButton>
      </form>
    </section>
  </main>
</template>
