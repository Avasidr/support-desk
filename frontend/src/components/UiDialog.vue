<script setup lang="ts">
import { nextTick, ref, watch } from 'vue'
import { X } from '@lucide/vue'
import UiButton from './UiButton.vue'

defineProps<{ title: string; busy?: boolean }>()
const open = defineModel<boolean>({ required: true })
const dialog = ref<HTMLDialogElement>()
watch(open, async value => {
  await nextTick()
  if (value && !dialog.value?.open) dialog.value?.showModal()
  if (!value && dialog.value?.open) dialog.value.close()
}, { immediate: true })
</script>
<template>
  <dialog ref="dialog" :aria-label="title" @cancel.prevent="!busy && (open = false)">
    <div class="panel-body stack">
      <div class="flex-title">
        <h2>{{ title }}</h2>
        <UiButton aria-label="Cerrar" :disabled="busy" @click="open = false"><X class="icon" /></UiButton>
      </div>
      <slot />
    </div>
  </dialog>
</template>
