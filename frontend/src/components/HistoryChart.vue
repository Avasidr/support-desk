<script setup lang="ts">
import { onMounted, onUnmounted, ref, watch } from 'vue'
import { CategoryScale, Chart, Legend, LinearScale, LineController, LineElement, PointElement, Tooltip } from 'chart.js'

export interface HistoryDay { date: string; created: number; closed: number; reopened: number }
const props = defineProps<{ days: HistoryDay[] }>()
const canvas = ref<HTMLCanvasElement>()
let chart: Chart<'line'> | undefined
let theme: MutationObserver | undefined
const series = [
  { key: 'created', label: 'Altas' },
  { key: 'closed', label: 'Cierres' },
  { key: 'reopened', label: 'Reaperturas' },
] as const
Chart.register(CategoryScale, LinearScale, LineController, LineElement, PointElement, Legend, Tooltip)
function render() {
  chart?.destroy()
  if (!canvas.value) return
  const root = document.documentElement
  const styles = getComputedStyle(root)
  const color = styles.getPropertyValue('--text').trim()
  const border = styles.getPropertyValue('--border').trim()
  chart = new Chart(canvas.value, {
    type: 'line',
    data: {
      labels: props.days.map(day => day.date),
      datasets: series.map(item => ({
        label: item.label, borderColor: styles.getPropertyValue('--chart-' + item.key).trim(),
        data: props.days.map(day => day[item.key]), pointRadius: 2,
      })),
    },
    options: {
      responsive: true, maintainAspectRatio: false, animation: false, color,
      scales: { x: { ticks: { color, maxTicksLimit: 10 }, grid: { color: border } }, y: { beginAtZero: true, ticks: { color, precision: 0 }, grid: { color: border } } },
    },
  })
}
onMounted(() => {
  render()
  theme = new MutationObserver(render)
  theme.observe(document.documentElement, { attributeFilter: ['data-theme'] })
})
watch(() => props.days, render)
onUnmounted(() => { chart?.destroy(); theme?.disconnect() })
</script>
<template>
  <div class="h-64"><canvas ref="canvas" role="img" aria-label="Altas, cierres y reaperturas por día. La tabla inferior contiene los valores."></canvas></div>
</template>
