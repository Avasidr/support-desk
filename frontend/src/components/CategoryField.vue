<script setup lang="ts">
import { computed } from 'vue'
import type { Category } from '../types/api'
import { hierarchical } from '../utils/display'

const props = defineProps<{ categories?: Category[]; disabled?: boolean }>()
const value = defineModel<number | undefined>({ required: true })
const options = computed(() => hierarchical(props.categories ?? []))
</script>
<template>
  <label class="field"><span>Categoría</span>
    <select v-model="value" required :disabled="disabled || !options.length">
      <option :value="undefined" disabled>Elige una categoría</option>
      <option v-for="item in options" :key="item.id" :value="item.id">{{ '\u00a0'.repeat(item.depth * 3) }}{{ item.name }}</option>
    </select>
  </label>
</template>
