<script setup lang="ts">
import { computed } from 'vue'
import { Bar } from 'vue-chartjs'
import type { ChartData, ChartOptions, TooltipItem } from 'chart.js'
import { usePrefersReducedMotion } from '@/composables/usePrefersReducedMotion'
import { baht, compact } from '@/lib/chart'

interface Series {
  label: string
  data: number[]
  color?: string
}

interface Props {
  labels: string[]
  series: Series[]
  title?: string
}

const props = withDefaults(defineProps<Props>(), { title: 'แผนภูมิแท่งเปรียบเทียบ' })

const COLORS = ['#0ea5e9', '#10b981', '#f59e0b', '#a78bfa']

const reduced = usePrefersReducedMotion()

const hasData = computed(
  () => props.labels.length > 0 && props.series.some((s) => s.data.some((value) => value > 0)),
)

const chartData = computed<ChartData<'bar'>>(() => ({
  labels: props.labels,
  datasets: props.series.map((series, index) => {
    const color = series.color ?? COLORS[index % COLORS.length]
    return {
      label: series.label,
      data: series.data,
      backgroundColor: color,
      hoverBackgroundColor: color,
      borderRadius: 6,
      maxBarThickness: 32,
    }
  }),
}))

const options = computed<ChartOptions<'bar'>>(() => ({
  responsive: true,
  maintainAspectRatio: false,
  animation: reduced.value ? false : undefined,
  plugins: {
    legend: {
      display: true,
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
        label: (ctx: TooltipItem<'bar'>) =>
          ` ${ctx.dataset.label}: ${baht.format(Number(ctx.parsed.y))} บาท`,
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
      ticks: { color: '#94a3b8', callback: (value) => compact.format(Number(value)) },
    },
  },
}))
</script>

<template>
  <div class="h-80">
    <h2 class="sr-only">{{ title }}</h2>
    <div v-if="hasData" class="h-full">
      <Bar :data="chartData" :options="options" :aria-label="title" />
    </div>
    <p v-else class="flex h-full items-center justify-center text-sm text-dark-muted">
      ยังไม่มีข้อมูล
    </p>
  </div>
</template>
