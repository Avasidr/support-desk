<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref, watch } from 'vue'
import { Chart, Legend, LinearScale, LineController, LineElement, PointElement, Tooltip } from 'chart.js'
import type { HistoryDay } from '../types/dashboard'
import { chartDays, dayLabel, dayNumber } from '../utils/history'

const props = defineProps<{ days: HistoryDay[]; from?: string; to?: string }>()
const points = computed(() => chartDays(props.days, props.from, props.to))
const canvas = ref<HTMLCanvasElement>()
let chart: Chart<'line'> | undefined
let theme: MutationObserver | undefined
const series = [
  { key: 'created', label: 'Altas' },
  { key: 'closed', label: 'Cierres' },
  { key: 'reopened', label: 'Reaperturas' },
] as const
Chart.register(LinearScale, LineController, LineElement, PointElement, Legend, Tooltip)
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
      datasets: series.map(item => ({
        label: item.label, borderColor: styles.getPropertyValue('--chart-' + item.key).trim(),
        data: points.value.map(day => ({ x: dayNumber(day.date), y: day[item.key] })), pointRadius: 2,
      })),
    },
    options: {
      responsive: true, maintainAspectRatio: false, animation: false, color,
      plugins: { tooltip: { callbacks: { title: items => items.length ? dayLabel(items[0]!.parsed.x!) : '' } } },
      scales: {
        x: { type: 'linear', ticks: { color, precision: 0, maxTicksLimit: 6, callback: value => dayLabel(Number(value)) }, grid: { color: border } },
        y: { beginAtZero: true, ticks: { color, precision: 0 }, grid: { color: border } },
      },
    },
  })
}
onMounted(() => {
  render()
  theme = new MutationObserver(render)
  theme.observe(document.documentElement, { attributeFilter: ['data-theme'] })
})
watch(points, render)
onUnmounted(() => { chart?.destroy(); theme?.disconnect() })
</script>
<template>
  <div class="h-64"><canvas ref="canvas" role="img" aria-label="Altas, cierres y reaperturas por día. La tabla inferior contiene los valores."></canvas></div>
</template>
