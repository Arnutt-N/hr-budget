<script setup lang="ts">
import { computed } from 'vue'
import { bahtPlain } from '@/lib/format'

interface Props {
  /** งบตาม พ.ร.บ. — null when the year has no monthly report. */
  allocatedPba: number | null
  allocatedReceived: number
  actReturned: number
  transfer: number
  totalBudget: number
  movedAllocate?: number
  movedOnBehalf?: number
}

const props = withDefaults(defineProps<Props>(), { movedAllocate: 0, movedOnBehalf: 0 })

const signed = new Intl.NumberFormat('th-TH', {
  minimumFractionDigits: 2,
  maximumFractionDigits: 2,
  signDisplay: 'exceptZero',
})

const adjustments = computed(() => {
  const received = props.allocatedPba === null ? 0 : props.allocatedReceived - props.allocatedPba
  return [
    ...(Math.abs(received) >= 0.01
      ? [{ label: received < 0 ? 'ยังไม่ได้รับจัดสรร' : 'ได้รับจัดสรรเกินงบตาม พ.ร.บ.', amount: received }]
      : []),
    { label: 'พ.ร.บ. โอนกลับงบประมาณ', amount: props.actReturned },
    { label: 'โอนเปลี่ยนแปลง (สุทธิ)', amount: props.transfer },
  ]
})

const moved = computed(() => props.movedAllocate + props.movedOnBehalf)
</script>

<template>
  <dl class="space-y-1.5 tabular-nums">
    <div class="flex justify-between gap-4">
      <dt class="text-slate-300">{{ allocatedPba === null ? 'งบจัดสรร' : 'งบตาม พ.ร.บ.' }}</dt>
      <dd class="text-white">{{ bahtPlain.format(allocatedPba ?? allocatedReceived) }}</dd>
    </div>
    <div v-for="line in adjustments" :key="line.label" class="flex justify-between gap-4">
      <dt class="text-slate-300">{{ line.label }}</dt>
      <dd class="text-white">{{ signed.format(line.amount) }}</dd>
    </div>
    <div class="flex justify-between gap-4 border-t border-slate-600 pt-1.5 font-semibold text-white">
      <dt>งบสุทธิ</dt>
      <dd>{{ bahtPlain.format(totalBudget) }}</dd>
    </div>
  </dl>

  <template v-if="moved > 0">
    <p class="mt-4 text-xs text-dark-muted">ในงบสุทธินี้ มีส่วนที่โอนให้หน่วยงานอื่นใช้</p>
    <dl class="mt-1.5 space-y-1.5 tabular-nums">
      <div class="flex justify-between gap-4">
        <dt class="text-slate-300">โอนจัดสรร</dt>
        <dd class="text-white">{{ bahtPlain.format(movedAllocate) }}</dd>
      </div>
      <div class="flex justify-between gap-4">
        <dt class="text-slate-300">โอนเบิกแทน</dt>
        <dd class="text-white">{{ bahtPlain.format(movedOnBehalf) }}</dd>
      </div>
      <div class="flex justify-between gap-4 border-t border-slate-600 pt-1.5 text-white">
        <dt>หน่วยเจ้าของงบใช้เอง</dt>
        <dd>{{ bahtPlain.format(totalBudget - moved) }}</dd>
      </div>
    </dl>
  </template>
</template>
