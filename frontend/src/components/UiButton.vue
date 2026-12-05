<script setup lang="ts">
withDefaults(defineProps<{ primary?: boolean; busy?: boolean; disabled?: boolean; type?: 'button' | 'submit' }>(), { type: 'button' })
</script>
<template>
  <button class="btn" :class="{ primary }" :disabled="disabled || busy" :aria-busy="busy || undefined" :type="type">
    <slot />
  </button>
</template>
