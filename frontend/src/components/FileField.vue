<script setup lang="ts">
import { ref, useId, watch } from 'vue'
import { extensions } from '../utils/attachments'

defineProps<{ label: string; help: string; multiple?: boolean; disabled?: boolean }>()
const files = defineModel<File[]>({ required: true })
const input = ref<HTMLInputElement>()
const id = useId()
const accept = extensions.map(extension => '.' + extension).join(',')

watch(files, selected => {
  if (!selected.length && input.value) input.value.value = ''
})

function select(event: Event) {
  files.value = Array.from((event.target as HTMLInputElement).files ?? [])
}
</script>
<template>
  <div class="field">
    <span :id="id + '-label'">{{ label }}</span>
    <label class="file-picker" :class="{ 'file-picker-disabled': disabled }">
      <input ref="input" type="file" class="sr-only" :accept="accept" :multiple="multiple" :disabled="disabled"
        :aria-labelledby="id + '-label'" :aria-describedby="id + '-help'" @change="select">
      <span class="btn" aria-hidden="true">{{ multiple ? 'Seleccionar archivos' : 'Seleccionar archivo' }}</span>
    </label>
    <small class="prose-safe" aria-live="polite">{{ files.length ? files.map(file => file.name).join(', ') : 'Ningún archivo seleccionado' }}</small>
    <small :id="id + '-help'">{{ help }}</small>
  </div>
</template>
