<script setup lang="ts">
import { computed } from 'vue'
import { Bar } from 'vue-chartjs'
import type { ChartData, ChartOptions, TooltipItem } from 'chart.js'
import { usePrefersReducedMotion } from '@/composables/usePrefersReducedMotion'
import { baht, compact } from '@/lib/chart'

interface Props {
  labels: string[]
  data: number[]
  /** Optional quarterly-plan series overlaid as a dashed line. */
  plan?: number[]
  title?: string
}
const props = withDefaults(defineProps<Props>(), {
  title: 'เบิกจ่ายรายเดือน',
  plan: undefined,
})


const reduced = usePrefersReducedMotion()

const chartData = computed<ChartData<'bar'>>(() => {
  const datasets: ChartData<'bar'>['datasets'] = [
    {
      label: 'เบิกจ่าย',
      data: props.data,
      backgroundColor: '#0ea5e9',
      hoverBackgroundColor: '#38bdf8',
      borderRadius: 6,
      maxBarThickness: 38,
    },
  ]
  if (props.plan && props.plan.length > 0) {
    datasets.push({
      type: 'line',
      label: 'แผนรายไตรมาส',
      data: props.plan,
      borderColor: '#14b8a6',
      backgroundColor: 'rgba(20, 184, 166, 0.12)',
      borderDash: [6, 4],
      pointBackgroundColor: '#14b8a6',
      pointRadius: 2,
      tension: 0.3,
      fill: false,
    } as unknown as ChartData<'bar'>['datasets'][number])
  }
  return { labels: props.labels, datasets }
})

const options = computed<ChartOptions<'bar'>>(() => ({
  responsive: true,
  maintainAspectRatio: false,
  animation: reduced.value ? false : undefined,
  plugins: {
    legend: {
      display: Boolean(props.plan && props.plan.length > 0),
      labels: { color: '#cbd5e1', usePointStyle: true, boxWidth: 8 },
    },
    tooltip: {
      backgroundColor: '#1e293b',
      borderColor: '#334155',
      borderWidth: 1,
      titleColor: '#f1f5f9',
      bodyColor: '#94a3b8',
      padding: 10,
      callbacks: {
        label: (ctx: TooltipItem<'bar'>) => ` ${ctx.dataset.label}: ${baht.format(Number(ctx.parsed.y))}`,
      },
    },
  },
  scales: {
    x: {
      grid: { color: '#334155' },
      border: { color: '#334155' },
      ticks: { color: '#94a3b8' },
    },
    y: {
      beginAtZero: true,
      grid: { color: '#334155' },
      border: { color: '#334155' },
      ticks: {
        color: '#94a3b8',
        callback: (value) => compact.format(Number(value)),
      },
    },
  },
}))
</script>

<template>
  <div class="h-72">
    <Bar :data="chartData" :options="options" :aria-label="title" />
  </div>
</template>
