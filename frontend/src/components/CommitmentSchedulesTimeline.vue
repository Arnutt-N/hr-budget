<script setup lang="ts">
import { computed, toRef } from 'vue'
import QueryErrorState from '@/components/QueryErrorState.vue'
import { useCommitmentDetail } from '@/queries/useBudgetDocuments'
import { numberFormats } from '@/lib/format'
import type { ScheduleType } from '@/types/budget-document'

const props = defineProps<{ commitmentId: number }>()

const { data, isLoading, isError, error } = useCommitmentDetail(toRef(props, 'commitmentId'))
const { bahtPlain: num } = numberFormats

const scheduleLabel: Record<ScheduleType, string> = {
  prior_allocated: 'จัดสรรปีก่อน',
  current_fy: 'ปีงบปัจจุบัน',
  future_committed: 'ผูกพันล่วงหน้า',
}

const schedules = computed(() => data.value?.schedules ?? [])
</script>

<template>
  <div class="px-2 py-3">
    <div v-if="isLoading" class="h-16 animate-pulse rounded-lg bg-dark-bg" />
    <QueryErrorState v-else-if="isError" :error="error" />
    <p v-else-if="schedules.length === 0" class="text-sm text-dark-muted">
      ยังไม่มีงวดผูกพันรายปี
    </p>
    <ol v-else class="flex flex-wrap gap-3">
      <li
        v-for="schedule in schedules"
        :key="schedule.id"
        class="rounded-lg border border-dark-border bg-dark-bg/60 px-3 py-2 text-sm"
      >
        <div class="font-medium text-white">ปี {{ schedule.schedule_fiscal_year }}</div>
        <div class="text-xs text-dark-muted">{{ scheduleLabel[schedule.schedule_type] }}</div>
        <div class="mt-1">{{ num.format(schedule.amount) }} บาท</div>
      </li>
    </ol>
  </div>
</template>
