<script setup lang="ts">
import { computed } from 'vue'
import { RouterLink } from 'vue-router'
import { CircleCheck, CircleDot, Inbox, TriangleAlert } from '@lucide/vue'
import QueryErrorState from '@/components/QueryErrorState.vue'
import { formatThaiDate } from '@/lib/date'
import { bahtPlain } from '@/lib/format'
import { useDisbursementKpi } from '@/queries/useDisbursementKpi'
import type { DisbursementKpiScore } from '@/types/disbursement-kpi'

const props = defineProps<{
  year: number | undefined
  orgId?: number | null
  orgIds?: number[]
  exactOrgs?: boolean
  /** The figures cover only some units, while the KPI scores the whole agency. */
  isPartial?: boolean
  canConfigure?: boolean
}>()

const NAMES = { spending: 'การใช้จ่าย (เบิกจ่าย + ก่อหนี้)', disbursement: 'การเบิกจ่าย' }
const PERIODS = { 1: 'ต.ค. – มี.ค.', 2: 'เม.ย. – ก.ย.' }
const STATES = {
  below: { icon: TriangleAlert, text: 'text-rose-300', bar: 'bg-rose-500' },
  between: { icon: CircleDot, text: 'text-amber-300', bar: 'bg-amber-500' },
  top: { icon: CircleCheck, text: 'text-emerald-300', bar: 'bg-emerald-500' },
}

const yearRef = computed(() => props.year)
const orgScopeRef = computed(() =>
  props.orgIds !== undefined ? props.orgIds : props.orgId != null ? [props.orgId] : [],
)
const exactOrgsRef = computed(() => props.exactOrgs ?? false)
const query = useDisbursementKpi(yearRef, orgScopeRef, exactOrgsRef)
const data = computed(() => query.data.value)
// The round that can still change comes first.
const rounds = computed(() => [...(data.value?.rounds ?? [])].reverse())
const returned = computed(() => rounds.value[0]?.act_returned ?? 0)

const percent = (value: number) => `${value.toFixed(2)}%`
const target = (value: number) => `${Number(value.toFixed(2))}%`
const position = (value: number) => `${Math.min(100, Math.max(0, value))}%`

function describe(score: DisbursementKpiScore) {
  const state = score.level <= 0 ? 'below' : score.to_level_5 > 0 ? 'between' : 'top'
  const gaps = [
    ...(score.to_level_1 > 0 ? [`ขาด ${bahtPlain.format(score.to_level_1)} บาท จะถึงระดับ 1`] : []),
    ...(score.to_level_5 > 0 ? [`ขาด ${bahtPlain.format(score.to_level_5)} บาท จะถึงระดับ 5`] : []),
  ]
  return {
    ...score,
    ...STATES[state],
    name: NAMES[score.key],
    levelText: state === 'below' ? 'ไม่ถึงระดับ 1 (ไม่ได้คะแนน)' : `ระดับ ${score.level.toFixed(2)} จาก ${score.targets.length}`,
    gaps: gaps.length > 0 ? gaps : ['ถึงเป้าหมายสูงสุดแล้ว'],
    ticks: score.targets.map((value, index) => ({
      value,
      level: index + 1,
      isEnd: index === 0 || index === score.targets.length - 1,
    })),
  }
}
</script>

<template>
  <section class="rounded-xl border border-dark-border bg-dark-card p-5 shadow-sm" aria-labelledby="disbursement-kpi-heading">
    <div class="mb-5 flex flex-wrap items-baseline justify-between gap-3">
      <h2 id="disbursement-kpi-heading" class="text-base font-semibold text-white">ตัวชี้วัดการเบิกจ่ายงบประมาณ</h2>
      <RouterLink v-if="canConfigure" to="/disbursement-kpi" class="text-xs font-medium text-sky-300 underline-offset-4 hover:underline">
        ตั้งเป้าหมายรายปี
      </RouterLink>
    </div>

    <!-- Pending also covers the wait for the fiscal year -->
    <div v-if="query.isPending.value" class="h-36 animate-pulse rounded-lg bg-dark-bg" />
    <QueryErrorState v-else-if="query.isError.value" :error="query.error.value" :retry="() => query.refetch()" />
    <div v-else-if="rounds.length === 0" class="flex flex-col items-center justify-center gap-2 py-6 text-center text-dark-muted">
      <Inbox aria-hidden="true" class="h-8 w-8" />
      <p class="text-sm">
        {{ data?.is_configured
          ? 'ยังคิดคะแนนไม่ได้ เพราะยังไม่มีรายงานผลเบิกจ่ายที่มีงบตาม พ.ร.บ.'
          : `ยังไม่ได้ตั้งเป้าหมายการเบิกจ่ายของปี ${data?.fiscal_year ?? ''}` }}
      </p>
    </div>

    <template v-else>
      <div class="space-y-7">
        <div v-for="round in rounds" :key="round.round">
          <h3 class="text-sm font-medium text-white">
            รอบที่ {{ round.round }}
            <span class="font-normal text-dark-muted">
              ({{ PERIODS[round.round] }}) · รายงาน ณ {{ formatThaiDate(round.as_of_date) }} · คิดจากงบ {{ bahtPlain.format(round.base) }} บาท
            </span>
          </h3>
          <div class="mt-3 grid gap-x-10 gap-y-6 lg:grid-cols-2">
            <div v-for="score in round.indicators.map(describe)" :key="score.key">
              <div class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
                <span class="text-sm text-slate-300">{{ score.name }}</span>
                <span class="inline-flex items-center gap-1.5 text-sm font-medium" :class="score.text">
                  <component :is="score.icon" aria-hidden="true" class="h-4 w-4 shrink-0" />
                  {{ score.levelText }}
                </span>
              </div>
              <p class="mt-1 text-2xl font-semibold tabular-nums text-white">{{ percent(score.percent) }}</p>
              <!-- The whole budget is the axis; the ticks are levels 1 to 5 -->
              <div class="relative mt-2 h-3 rounded bg-dark-bg" aria-hidden="true">
                <div class="h-3 rounded" :class="score.bar" :style="{ width: position(score.percent) }" />
                <span
                  v-for="tick in score.ticks"
                  :key="tick.level"
                  class="absolute w-0.5 -translate-x-full"
                  :class="tick.isEnd ? '-inset-y-1 bg-slate-100' : 'inset-y-0 bg-slate-400'"
                  :style="{ left: position(tick.value) }"
                />
              </div>
              <div class="relative mt-1.5 h-8 text-xs leading-4 text-dark-muted">
                <span
                  v-for="tick in score.ticks.filter((t) => t.isEnd)"
                  :key="tick.level"
                  class="absolute -translate-x-full whitespace-nowrap text-right tabular-nums"
                  :style="{ left: position(tick.value) }"
                >ระดับ {{ tick.level }}<br />{{ target(tick.value) }}</span>
              </div>
              <p v-for="gap in score.gaps" :key="gap" class="mt-1 text-xs tabular-nums text-slate-300">{{ gap }}</p>
            </div>
          </div>
        </div>
      </div>

      <p class="mt-5 text-xs leading-relaxed text-dark-muted">
        คิดเทียบกับงบตาม พ.ร.บ.
        <template v-if="returned < 0">
          ({{ data?.deduct_act_returned ? 'หัก' : 'ไม่ได้หัก' }}เงินคืนตาม พ.ร.บ. {{ bahtPlain.format(-returned) }} บาท)
        </template>
        · ไม่นับรายการรอเบิกจ่าย
        <template v-if="isPartial"> · ยอดนี้คิดเฉพาะหน่วยงานที่แสดง แต่การประเมินคิดจากทั้งส่วนราชการ</template>
        · คะแนนนี้ประมาณจากรายงานที่นำเข้า การประเมินจริงใช้ข้อมูล New GFMIS Thai
      </p>
    </template>
  </section>
</template>
