<script setup lang="ts">
import { label } from '../utils/display'
defineProps<{ value: string }>()
const tones: Record<string, string> = {
  IN_PROGRESS: 'accent', OPEN: 'accent', RECEIVED: 'accent', HIGH: 'warning', URGENT: 'danger', CLOSED: 'positive',
  WAITING_REQUESTER: 'warning', WAITING_EXTERNAL: 'warning', SUPPORT: 'warning', INTERNAL: 'warning',
}
</script>
<template><span class="badge" :data-tone="tones[value]">{{ label(value) }}</span></template>
