<script setup lang="ts">
import { label, valueTone } from '../utils/display'
defineProps<{ value: string }>()
</script>
<template><span class="badge" :data-tone="valueTone(value)">{{ label(value) }}</span></template>
