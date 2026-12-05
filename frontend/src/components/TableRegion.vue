<script setup lang="ts">
defineProps<{ title: string; tableClass?: string }>()
</script>
<template>
  <div class="table-wrap" tabindex="0" role="region" :aria-label="title">
    <table :class="tableClass"><slot /></table>
  </div>
</template>
