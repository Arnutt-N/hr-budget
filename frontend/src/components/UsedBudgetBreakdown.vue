<script setup lang="ts">
import { computed } from 'vue'
import { bahtPlain, formatShare } from '@/lib/format'

const props = defineProps<{
  disbursed: number
  pending: number
  po: number
  totalUsed: number
  totalBudget: number
}>()

// Names, order and percentages follow the spending columns of the monthly report.
const lines = computed(() => [
  { label: 'เบิกจ่าย', amount: props.disbursed },
  { label: 'ขออนุมัติวงเงิน', amount: props.pending },
  { label: 'ก่อหนี้ผูกพัน (PO)', amount: props.po },
])
const shares = computed(() => [
  { label: 'ไม่รวม PO', text: formatShare(props.disbursed, props.totalBudget) },
  { label: 'รวม PO', text: formatShare(props.totalUsed, props.totalBudget) },
])
</script>

<template>
  <dl class="space-y-1.5 tabular-nums">
    <div v-for="line in lines" :key="line.label" class="flex justify-between gap-4">
      <dt class="text-slate-300">{{ line.label }}</dt>
      <dd class="text-white">{{ bahtPlain.format(line.amount) }}</dd>
    </div>
    <div class="flex justify-between gap-4 border-t border-slate-600 pt-1.5 font-semibold text-white">
      <dt>ใช้ไปแล้ว</dt>
      <dd>{{ bahtPlain.format(totalUsed) }}</dd>
    </div>
  </dl>

  <p class="mt-4 text-xs text-dark-muted">% การเบิกจ่าย เทียบกับงบสุทธิ</p>
  <dl class="mt-1.5 space-y-1.5 tabular-nums">
    <div v-for="share in shares" :key="share.label" class="flex justify-between gap-4">
      <dt class="text-slate-300">{{ share.label }}</dt>
      <dd class="text-white">{{ share.text }}</dd>
    </div>
  </dl>
</template>
