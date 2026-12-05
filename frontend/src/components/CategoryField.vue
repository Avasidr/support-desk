<script setup lang="ts">
import { computed, useId } from 'vue'
import type { Category } from '../types/api'
import { hierarchical } from '../utils/display'

const props = defineProps<{ categories?: Category[]; disabled?: boolean; describeHierarchy?: boolean }>()
const inputId = useId()
const value = defineModel<number | undefined>({ required: true })
const options = computed(() => {
  const tree = hierarchical(props.categories ?? [])
  const paths = new Map<number, string>()
  return tree.map(item => {
    const parent = item.parent_id === null ? undefined : paths.get(item.parent_id)
    const path = parent ? parent + ' › ' + item.name : item.name
    paths.set(item.id, path)
    return { ...item, path }
  })
})
</script>
<template>
  <div class="field">
    <label :for="inputId" class="text-sm font-semibold">Categoría</label>
    <select :id="inputId" v-model="value" required :disabled="disabled || !options.length"
      :aria-describedby="describeHierarchy ? inputId + '-help' : undefined">
      <option :value="undefined" disabled>Elige una categoría</option>
      <option v-for="item in options" :key="item.id" :value="item.id">{{ item.path }}</option>
    </select>
    <small v-if="describeHierarchy" :id="inputId + '-help'">Puedes elegir una categoría principal o una subcategoría. El separador › indica su ruta.</small>
  </div>
</template>
