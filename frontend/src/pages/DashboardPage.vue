<script setup lang="ts">
import { computed, ref } from 'vue'
import { Landmark, Banknote, Wallet, Percent, Inbox, Scale } from '@lucide/vue'
import Select from 'primevue/select'
import SelectButton from 'primevue/selectbutton'
import StatCard from '@/components/StatCard.vue'
import NetBudgetBreakdown from '@/components/NetBudgetBreakdown.vue'
import BudgetExpenseTypeSection from '@/components/BudgetExpenseTypeSection.vue'
import DisbursementKpiSection from '@/components/DisbursementKpiSection.vue'
import MonthlyExpenditureChart from '@/components/MonthlyExpenditureChart.vue'
import PageHeader from '@/components/PageHeader.vue'
import QueryErrorState from '@/components/QueryErrorState.vue'
import { useDashboardSummary, useMonthlyChart } from '@/queries/useDashboard'
import { useQuarterlyVsActual } from '@/queries/useBudgetDocuments'
import { useSelectedFiscalYearReady } from '@/queries/useFiscalYears'
import { useOrganizationList } from '@/queries/useOrganizations'
import { useMyPermissions } from '@/queries/usePermissions'
import { useAuthStore } from '@/stores/auth'
import { numberFormats } from '@/lib/format'
import { formatThaiDate } from '@/lib/date'

// Every series on this page reads the same selected year + org (H11).
const { selected: selectedYear, year: readyYear } = useSelectedFiscalYearReady()

const selectedOrg = ref<number | null>(null)
const summaryQuery = useDashboardSummary(readyYear, undefined, selectedOrg)
const chartQuery = useMonthlyChart(readyYear, undefined, selectedOrg)
const { data: permissions, isError: permissionsError } = useMyPermissions()
const canPickOrg = computed(
  () =>
    permissions.value?.is_super_admin === true || permissions.value?.has_all_orgs === true,
)
// The router lets only this role open the settings page.
const auth = useAuthStore()
const canConfigure = computed(() => auth.user?.role === 'admin')
const { data: organizations } = useOrganizationList(canPickOrg)
const orgOptions = computed(() => [
  { label: 'ทุกหน่วยงาน', value: null },
  ...(organizations.value ?? []).map((o) => ({ label: o.name_th, value: o.id })),
])

const canViewReports = computed(
  () =>
    permissions.value?.is_super_admin === true ||
    (permissions.value?.permissions.includes('report.view') ?? false),
)
const permissionsLoaded = computed(() => permissions.value !== undefined)
const vsQuery = useQuarterlyVsActual(readyYear, selectedOrg, canViewReports)

const pageSubtitle = computed(() =>
  summaryQuery.data.value
    ? `สรุปสถานะงบประมาณประจำปี พ.ศ. ${summaryQuery.data.value.fiscal_year}`
    : 'สรุปสถานะงบประมาณประจำปี',
)

const { baht } = numberFormats

const source = computed(() => summaryQuery.data.value?.data_source)
const asOfDate = computed(() => summaryQuery.data.value?.as_of_date ?? null)

const cards = computed(() => {
  const s = summaryQuery.data.value
  if (!s) return []
  return [
    {
      label: 'งบประมาณทั้งหมด',
      value: baht.format(s.allocated_pba ?? s.allocated),
      accent: 'sky' as const,
      hero: true,
      icon: Landmark,
      sub: s.allocated_pba === null ? undefined : 'ตาม พ.ร.บ. งบประมาณรายจ่าย',
      tooltips: false,
    },
    {
      label: 'งบสุทธิ',
      value: baht.format(s.total_budget),
      accent: 'cyan' as const,
      icon: Scale,
      netBudget: {
        allocatedPba: s.allocated_pba,
        allocatedReceived: s.allocated_received,
        actReturned: s.act_returned,
        transfer: s.transfer,
        totalBudget: s.total_budget,
        movedAllocate: s.moved_allocate,
        movedOnBehalf: s.moved_on_behalf,
      },
    },
    {
      label: 'เบิกจ่ายแล้ว',
      value: baht.format(s.total_used),
      accent: 'emerald' as const,
      icon: Banknote,
      sub: `เบิกจริง ${baht.format(s.disbursed)}`,
    },
    {
      label: 'คงเหลือ',
      value: baht.format(s.remaining),
      accent: s.remaining < 0 ? ('rose' as const) : ('amber' as const),
      icon: Wallet,
      danger: s.remaining < 0,
      sub: s.remaining < 0 ? 'คงเหลือติดลบ (เกินวงเงินที่ได้รับ)' : undefined,
    },
    { label: 'อัตราการใช้จ่าย', value: `${s.used_percent}%`, accent: 'violet' as const, icon: Percent },
  ]
})

const chartMode = ref<'monthly' | 'cumulative'>('monthly')
const chartModeOptions = [
  { label: 'รายเดือน (ส่วนต่าง)', value: 'monthly' as const },
  { label: 'สะสมตั้งแต่ต้นปี (YTD)', value: 'cumulative' as const },
]

// Split each quarter's plan across its three fiscal months (Q1 = Oct–Dec …).
const QUARTER_MONTHS: Record<number, number[]> = {
  1: [0, 1, 2],
  2: [3, 4, 5],
  3: [6, 7, 8],
  4: [9, 10, 11],
}
const planMonthly = computed(() => {
  const out = Array.from({ length: 12 }, () => 0)
  for (const quarter of vsQuery.data.value?.quarters ?? []) {
    const perMonth = quarter.plan_amount / 3
    for (const month of QUARTER_MONTHS[quarter.quarter] ?? []) {
      out[month] = perMonth
    }
  }
  return out
})
const hasPlanOverlay = computed(() => planMonthly.value.some((value) => value > 0))
const planSeries = computed<number[] | undefined>(() => {
  if (!hasPlanOverlay.value) return undefined
  if (chartMode.value === 'monthly') return planMonthly.value
  let sum = 0
  return planMonthly.value.map((value) => (sum += value))
})

const hasChartData = computed(
  () =>
    (chartQuery.data.value?.data ?? []).some((n) => n > 0) || hasPlanOverlay.value,
)
const showChartToggle = computed(() => (chartQuery.data.value?.cumulative_data ?? []).length > 0)
const chartLabels = computed(() => chartQuery.data.value?.labels ?? [])
const chartValues = computed(() => {
  const c = chartQuery.data.value
  if (!c) return []
  return chartMode.value === 'cumulative' ? c.cumulative_data : c.data
})
const chartCaption = computed(() =>
  chartMode.value === 'cumulative'
    ? 'เบิกจ่ายสะสมตั้งแต่ต้นปี (บาท)'
    : 'เบิกจ่ายรายเดือน (บาท)',
)
</script>

<template>
  <div class="space-y-6">
    <!-- The ONE page heading (name contains "Dashboard" for the e2e assertion) -->
    <PageHeader title="ภาพรวมงบประมาณ (Dashboard)" :subtitle="pageSubtitle">
      <div v-if="canPickOrg" class="flex items-center gap-2">
        <span class="text-xs text-dark-muted">หน่วยงาน</span>
        <Select
          v-model="selectedOrg"
          :options="orgOptions"
          option-label="label"
          option-value="value"
          aria-label="เลือกหน่วยงาน"
          placeholder="ทุกหน่วยงาน"
          class="w-56"
        />
      </div>
    </PageHeader>

    <!-- Data source badge (rendered only once the summary has loaded) -->
    <div v-if="source" class="flex flex-wrap items-center gap-2 text-sm">
      <span
        v-if="source === 'snapshot' && asOfDate"
        class="rounded-full border border-sky-800 bg-sky-950/50 px-3 py-1 text-xs font-medium text-sky-300"
      >
        ข้อมูลสะสม ณ วันที่ {{ formatThaiDate(asOfDate) }}
      </span>
      <span class="text-dark-muted">
        {{ source === 'snapshot' ? 'รายงานสะสม' : 'บันทึกเบิกจ่ายรายเดือน' }}
      </span>
    </div>

    <!-- Summary error -->
    <QueryErrorState v-if="summaryQuery.isError.value" :error="summaryQuery.error.value" :retry="() => summaryQuery.refetch()" />

    <!-- Stat cards -->
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-5">
      <template v-if="summaryQuery.isLoading.value">
        <div
          v-for="n in 5"
          :key="n"
          class="h-36 animate-pulse rounded-xl border border-dark-border bg-dark-card"
        />
      </template>
      <StatCard v-for="{ netBudget, ...card } in cards" v-else :key="card.label" v-bind="card">
        <template v-if="netBudget" #details><NetBudgetBreakdown v-bind="netBudget" /></template>
      </StatCard>
    </div>

    <DisbursementKpiSection
      :year="readyYear"
      :org-id="selectedOrg"
      :is-partial="selectedOrg !== null || !canPickOrg"
      :can-configure="canConfigure"
    />

    <BudgetExpenseTypeSection :year="readyYear" :org-id="selectedOrg" />

    <!-- Monthly expenditure chart -->
    <section class="rounded-xl border border-dark-border bg-dark-card p-5 shadow-sm">
      <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <h2 class="text-base font-semibold text-white">เบิกจ่ายรายเดือน</h2>
        <div class="flex flex-wrap items-center gap-3">
          <SelectButton
            v-if="showChartToggle"
            v-model="chartMode"
            :options="chartModeOptions"
            option-label="label"
            option-value="value"
            :allow-empty="false"
            aria-label="เลือกมุมมองกราฟ"
          />
          <span class="text-xs text-dark-muted">หน่วย: บาท</span>
        </div>
      </div>

      <div v-if="chartQuery.isLoading.value" class="h-72 animate-pulse rounded-lg bg-dark-bg" />
      <QueryErrorState v-else-if="chartQuery.isError.value" :error="chartQuery.error.value" :retry="() => chartQuery.refetch()" />
      <div
        v-else-if="!hasChartData"
        class="flex h-72 flex-col items-center justify-center gap-2 text-dark-muted"
      >
        <Inbox aria-hidden="true" class="h-10 w-10" />
        <p class="text-sm">ยังไม่มีข้อมูลการเบิกจ่ายที่ระบุเดือนในปีงบนี้</p>
      </div>
      <template v-else>
      <MonthlyExpenditureChart
        :labels="chartLabels"
        :data="chartValues"
        :plan="planSeries"
      />
      <table class="sr-only">
        <caption>{{ chartCaption }}</caption>
        <thead><tr><th scope="col">เดือน</th><th scope="col">{{ chartCaption }}</th></tr></thead>
        <tbody>
          <tr v-for="(m, i) in chartLabels" :key="m">
            <th scope="row">{{ m }}</th>
            <td>{{ chartValues[i] }}</td>
          </tr>
        </tbody>
      </table>
      </template>
      <p v-if="chartQuery.data.value?.has_negative_adjustment" class="mt-4 text-sm text-amber-300" role="status">
        มียอดปรับลด (ค่าติดลบ) ในบางเดือน
      </p>
      <p v-if="(chartQuery.data.value?.unclassified_count ?? 0) > 0 && (chartQuery.data.value?.unclassified_amount ?? 0) > 0" class="mt-4 text-sm text-amber-300" role="status">
        มี {{ chartQuery.data.value!.unclassified_count }} รายการที่ไม่ระบุเดือนหรือระบุเดือนไม่ถูกต้อง
        รวม {{ baht.format(chartQuery.data.value!.unclassified_amount) }} จึงไม่แสดงในกราฟ
      </p>
      <p v-if="permissionsError && !permissionsLoaded" class="mt-4 text-sm text-dark-muted" role="note">
        ไม่สามารถตรวจสอบสิทธิ์การเข้าถึงรายงานได้ จึงไม่แสดงเส้นแผนรายไตรมาส
      </p>
      <p v-else-if="permissionsLoaded && !canViewReports" class="mt-4 text-sm text-dark-muted" role="note">
        เส้นแผนรายไตรมาสไม่แสดงเพราะบัญชีนี้ไม่มีสิทธิ์ report.view
      </p>
    </section>
  </div>
</template>
