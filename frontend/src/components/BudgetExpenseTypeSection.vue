<script setup lang="ts">
import { computed } from 'vue'
import { Inbox } from '@lucide/vue'
import QueryErrorState from '@/components/QueryErrorState.vue'
import { useExpenseTypes } from '@/queries/useDashboard'
import { bahtPlain } from '@/lib/format'
import type { ExpenseTypeMoney } from '@/types/dashboard'

const props = defineProps<{
  year: number | undefined
  orgId?: number | null
  orgIds?: number[]
  exactOrgs?: boolean
}>()

// Checked as pairs on the card colour (#1e293b) for colour-blind separation and contrast.
const NATURE_COLORS = { recurring: '#8b5cf6', capital: '#e76624', unspecified: '#64748b' }
const NET_COLOR = '#0ea5e9'
const USED_COLOR = '#10b981'
/** A narrower part of the stacked bar has no room for its own percentage. */
const MIN_LABEL_SHARE = 8

const NATURE_LABELS = { recurring: 'รายจ่ายประจำ', capital: 'รายจ่ายลงทุน', unspecified: 'ไม่ระบุประเภท' }
const MEASURES = [
  { key: 'allocated_pba', label: 'งบตาม พ.ร.บ.' },
  { key: 'total_budget', label: 'งบสุทธิ' },
  { key: 'total_used', label: 'ใช้ไป' },
] as const

const yearRef = computed(() => props.year)
const orgScopeRef = computed(() =>
  props.orgIds !== undefined ? props.orgIds : props.orgId != null ? [props.orgId] : [],
)
const exactOrgsRef = computed(() => props.exactOrgs ?? false)
const query = useExpenseTypes(yearRef, orgScopeRef, exactOrgsRef)
const data = computed(() => query.data.value)
const types = computed(() => data.value?.types ?? [])
const unspecified = computed(() => data.value?.unspecified ?? null)
const integrated = computed(() => data.value?.integrated ?? null)
const capitalItems = computed(() => data.value?.capital_items ?? { is_configured: false, missing: 0 })

function sum(rows: ExpenseTypeMoney[]): ExpenseTypeMoney {
  const add = (key: keyof ExpenseTypeMoney) => rows.reduce((total, row) => total + row[key], 0)
  const [net, used] = [add('total_budget'), add('total_used')]
  return {
    allocated_pba: add('allocated_pba'),
    total_budget: net,
    total_used: used,
    remaining: add('remaining'),
    used_percent: net > 0 ? Math.round((used / net) * 1000) / 10 : 0,
  }
}

const natures = computed(() => ({
  recurring: sum(types.value.filter((type) => type.nature === 'recurring')),
  capital: sum(types.value.filter((type) => type.nature === 'capital')),
  unspecified: unspecified.value ?? sum([]),
}))
const total = computed(() => sum(Object.values(natures.value)))

const stacks = computed(() =>
  MEASURES.map(({ key, label }) => {
    const parts = (['recurring', 'capital', 'unspecified'] as const)
      .map((nature) => ({ nature, amount: natures.value[nature][key] }))
      .filter((part) => part.amount > 0)
    const whole = parts.reduce((acc, part) => acc + part.amount, 0)
    return {
      label,
      parts: parts.map((part) => ({ ...part, share: Math.round((part.amount / whole) * 1000) / 10 })),
    }
  }),
)

const rows = computed(() => {
  const typeRows = types.value.map((type) => ({
    ...type,
    name: type.is_by_item ? `${type.name} (ส่วนที่เป็นรายจ่ายลงทุน)` : type.name,
    isSum: false,
  }))
  const capitalRows = typeRows.filter((row) => row.nature === 'capital')
  return [
    ...typeRows.filter((row) => row.nature === 'recurring'),
    { ...natures.value.recurring, name: 'รวมรายจ่ายประจำ', nature: 'recurring' as const, isSum: true },
    ...capitalRows,
    ...(capitalRows.length > 1
      ? [{ ...natures.value.capital, name: 'รวมรายจ่ายลงทุน', nature: 'capital' as const, isSum: true }]
      : []),
    ...(unspecified.value
      ? [{ ...unspecified.value, name: NATURE_LABELS.unspecified, nature: 'unspecified' as const, isSum: false }]
      : []),
  ]
})

const scale = computed(() =>
  Math.max(1, ...rows.value.filter((row) => !row.isSum).flatMap((row) => MEASURES.map(({ key }) => row[key]))),
)
const percent = (value: number) => `${value.toFixed(1)}%`
const moneyCells = (row: ExpenseTypeMoney) => [
  ...MEASURES.map(({ key }) => ({ key, text: bahtPlain.format(row[key]), isOver: false })),
  { key: 'remaining', text: bahtPlain.format(row.remaining), isOver: row.remaining < 0 },
  { key: 'used_percent', text: percent(row.used_percent), isOver: row.used_percent > 100 },
]
const width = (amount: number) => `${(Math.max(0, amount) / scale.value) * 100}%`
</script>

<template>
  <section class="rounded-xl border border-dark-border bg-dark-card p-5 shadow-sm" aria-labelledby="expense-type-heading">
    <div class="mb-5 flex flex-wrap items-baseline justify-between gap-3">
      <h2 id="expense-type-heading" class="text-base font-semibold text-white">
        รายจ่ายประจำ vs รายจ่ายลงทุน แยกตามประเภทงบ
      </h2>
      <span class="text-xs text-dark-muted">หน่วย: บาท · ใช้ไป = เบิกจ่ายจริง + PO</span>
    </div>

    <div v-if="query.isLoading.value" class="h-72 animate-pulse rounded-lg bg-dark-bg" />
    <QueryErrorState v-else-if="query.isError.value" :error="query.error.value" :retry="() => query.refetch()" />
    <div
      v-else-if="types.length === 0"
      class="flex h-40 flex-col items-center justify-center gap-2 text-center text-dark-muted"
    >
      <Inbox aria-hidden="true" class="h-10 w-10" />
      <p class="text-sm">ผลเบิกจ่ายที่นำเข้าของปีงบนี้ยังไม่มีข้อมูลแยกประเภทงบ</p>
    </div>

    <template v-else>
      <!-- Share of the whole: one 100% bar per measure, so the shares line up -->
      <ul class="space-y-4">
        <li v-for="stack in stacks" :key="stack.label" class="sm:grid sm:grid-cols-[7rem_1fr] sm:gap-x-4">
          <span class="text-sm font-medium text-white sm:pt-1">{{ stack.label }}</span>
          <div>
            <div class="mt-1 flex h-7 gap-0.5 sm:mt-0" aria-hidden="true">
              <div
                v-for="part in stack.parts"
                :key="part.nature"
                class="flex min-w-0 items-center rounded text-sm font-semibold text-slate-950"
                :class="{ 'px-2': part.share >= MIN_LABEL_SHARE }"
                :style="{ flex: `${part.share} 0 0%`, backgroundColor: NATURE_COLORS[part.nature] }"
              >
                <template v-if="part.share >= MIN_LABEL_SHARE">{{ percent(part.share) }}</template>
              </div>
            </div>
            <p class="mt-1.5 flex flex-wrap gap-x-5 gap-y-1 text-xs text-slate-300">
              <span v-for="part in stack.parts" :key="part.nature" class="inline-flex items-center gap-1.5 tabular-nums">
                <span class="h-2.5 w-2.5 rounded-sm" aria-hidden="true" :style="{ backgroundColor: NATURE_COLORS[part.nature] }" />
                {{ NATURE_LABELS[part.nature] }} {{ bahtPlain.format(part.amount) }} ({{ percent(part.share) }})
              </span>
            </p>
          </div>
        </li>
      </ul>

      <!-- Every type on one scale, with its figures beside the bars -->
      <div class="mt-7 flex flex-wrap items-center gap-x-5 gap-y-1 text-xs text-slate-300" aria-hidden="true">
        <span class="inline-flex items-center gap-1.5">
          <span class="h-2.5 w-4 rounded-sm" :style="{ backgroundColor: NET_COLOR }" />งบสุทธิ
        </span>
        <span class="inline-flex items-center gap-1.5">
          <span class="h-2.5 w-4 rounded-sm" :style="{ backgroundColor: USED_COLOR }" />ใช้ไป
        </span>
        <span class="inline-flex items-center gap-1.5">
          <span class="h-3.5 w-0.5 bg-slate-200" />งบตาม พ.ร.บ.
        </span>
      </div>
      <div class="table-scroll mt-2" role="region" aria-label="เปรียบเทียบงบแต่ละประเภท" tabindex="0">
        <table class="w-full min-w-[58rem] text-sm tabular-nums">
          <thead class="text-xs text-dark-muted">
            <tr class="border-b border-dark-border">
              <th scope="col" class="w-44 py-2 text-left font-medium">ประเภทงบ</th>
              <td class="py-2" />
              <th v-for="measure in MEASURES" :key="measure.key" scope="col" class="w-32 py-2 pl-3 text-right font-medium">
                {{ measure.label }}
              </th>
              <th scope="col" class="w-32 py-2 pl-3 text-right font-medium">คงเหลือ</th>
              <th scope="col" class="w-20 py-2 pl-3 text-right font-medium">% ใช้ไป</th>
            </tr>
          </thead>
          <tbody>
            <tr
              v-for="row in rows"
              :key="row.name"
              class="border-b border-dark-border/60"
              :class="row.isSum ? 'bg-dark-bg/40 font-semibold text-white' : 'text-slate-200 hover:bg-dark-bg/40'"
            >
              <th scope="row" class="py-2 pl-2 text-left" :class="row.isSum ? 'font-semibold' : 'font-medium text-white'">
                <span class="flex items-center gap-2">
                  <span class="h-2.5 w-2.5 shrink-0 rounded-sm" aria-hidden="true" :style="{ backgroundColor: NATURE_COLORS[row.nature] }" />
                  {{ row.name }}
                </span>
              </th>
              <td class="py-2 pl-3">
                <div v-if="!row.isSum" class="relative h-8 border-l border-slate-500" aria-hidden="true">
                  <div class="absolute left-0 top-[3px] h-3 rounded-r" :style="{ width: width(row.total_budget), backgroundColor: NET_COLOR }" />
                  <div class="absolute bottom-[3px] left-0 h-3 rounded-r" :style="{ width: width(row.total_used), backgroundColor: USED_COLOR }" />
                  <div v-if="row.allocated_pba > 0" class="absolute inset-y-0 w-0.5 -translate-x-full bg-slate-200" :style="{ left: width(row.allocated_pba) }" />
                </div>
              </td>
              <td
                v-for="cell in moneyCells(row)"
                :key="cell.key"
                class="py-2 pl-3 text-right last:pr-2"
                :class="{ 'text-red-400': cell.isOver }"
              >{{ cell.text }}</td>
            </tr>
          </tbody>
          <tfoot>
            <tr class="font-semibold text-white">
              <th scope="row" class="py-3 pl-2 text-left font-semibold">รวมทั้งหมด</th>
              <td />
              <td
                v-for="cell in moneyCells(total)"
                :key="cell.key"
                class="py-3 pl-3 text-right last:pr-2"
                :class="{ 'text-red-400': cell.isOver }"
              >{{ cell.text }}</td>
            </tr>
            <template v-if="integrated">
              <tr
                v-for="(row, index) in [{ ...integrated, name: 'ในจำนวนนี้เป็นงบบูรณาการ' }, ...integrated.plans]"
                :key="row.name"
                class="text-slate-300"
                :class="index === 0 ? 'border-t border-dark-border' : 'text-xs text-dark-muted'"
              >
                <th scope="row" colspan="2" class="py-1.5 text-left font-medium" :class="index === 0 ? 'pl-2 text-white' : 'pl-6'">{{ row.name }}</th>
                <td
                  v-for="cell in moneyCells(row)"
                  :key="cell.key"
                  class="py-1.5 pl-3 text-right last:pr-2"
                  :class="{ 'text-red-400': cell.isOver }"
                >{{ cell.text }}</td>
              </tr>
            </template>
          </tfoot>
        </table>
      </div>

      <p v-if="capitalItems.missing > 0" class="mt-3 text-xs text-amber-300" role="status">
        มี {{ capitalItems.missing }} รายการที่ตั้งเป็นรายจ่ายลงทุน แต่ไม่พบชื่อในรายงานล่าสุด ยอดนั้นจึงยังนับเป็นรายจ่ายประจำ
      </p>

      <p class="mt-3 text-xs leading-relaxed text-dark-muted">
        <template v-if="capitalItems.is_configured">
          รายจ่ายลงทุน คืองบลงทุนรวมกับรายการในงบอื่นที่ผู้ดูแลระบบตั้งไว้ตามเล่มแผนของปี {{ data?.fiscal_year }}
        </template>
        <template v-else>
          ปีนี้ยังไม่ได้ตั้งค่ารายการรายจ่ายลงทุน จึงนับเฉพาะงบลงทุน ยอดอาจต่างจากเล่มแผนของปี
        </template>
        <template v-if="integrated"> · งบบูรณาการเป็นส่วนหนึ่งของงบแต่ละประเภทข้างต้น ไม่ได้บวกเพิ่ม</template>
        <template v-if="unspecified"> · ไม่ระบุประเภท คือรายการที่เอกสารผลเบิกจ่ายไม่ได้บอกว่าอยู่ในงบใด</template>
      </p>
    </template>
  </section>
</template>
