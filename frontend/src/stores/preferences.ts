import { defineStore } from 'pinia'
import { ref, watch } from 'vue'

type Theme = 'light' | 'dark' | 'system'

export const usePreferences = defineStore('preferences', () => {
  const storageKey = 'support-desk-theme'
  const saved = localStorage.getItem(storageKey)
  const theme = ref<Theme>(saved === 'dark' || saved === 'light' ? saved : 'system')
  const system = window.matchMedia('(prefers-color-scheme: dark)')

  function applyTheme() {
    document.documentElement.dataset.theme = theme.value === 'system'
      ? (system.matches ? 'dark' : 'light')
      : theme.value
  }

  system.addEventListener('change', applyTheme)
  watch(theme, value => {
    localStorage.setItem(storageKey, value)
    applyTheme()
  }, { immediate: true })
  return { theme }
})
