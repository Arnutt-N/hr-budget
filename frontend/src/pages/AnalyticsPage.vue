<script setup lang="ts">
import { computed, ref } from 'vue'
import { Inbox, Info } from '@lucide/vue'
import Select from 'primevue/select'
import SelectButton from 'primevue/selectbutton'
import Tabs from 'primevue/tabs'
import QueryErrorState from '@/components/QueryErrorState.vue'
import TabList from 'primevue/tablist'
import Tab from 'primevue/tab'
import TabPanels from 'primevue/tabpanels'
import TabPanel from 'primevue/tabpanel'
import ComparisonChart from '@/components/ComparisonChart.vue'
import ForecastChart from '@/components/ForecastChart.vue'
import RequestApprovalChart from '@/components/RequestApprovalChart.vue'
import { useComparison, useForecast, useRequestVsApproved } from '@/queries/useAnalytics'
import { useQuarterlyVsActual } from '@/queries/useBudgetDocuments'
import { useExecutionYears } from '@/queries/useBudgetExecution'
import { useSelectedFiscalYearReady } from '@/queries/useFiscalYears'
import type { AnalyticsScope, ComparisonDimension } from '@/types/analytics'
import { formatThaiDate } from '@/lib/date'

// DB-defined current fiscal year (is_current) — not the viewer's clock.
const { current: currentFiscalYear, selected: selectedYear, year: readyYear } = useSelectedFiscalYearReady()

const dimension = ref<ComparisonDimension>('quarter')
const activeTab = ref<'comparison' | 'forecast' | 'request'>('comparison')

const yearsQuery = useExecutionYears()

// Year options: data years ∪ current year, deduped, newest first — current year
// always selectable even before any record exists (mirrors BudgetExecutionPage).
const yearOptions = computed(() => {
  const years = new Set<number>([currentFiscalYear.value])
  for (const y of yearsQuery.data.value ?? []) years.add(y.fiscal_year)
  return [...years].sort((a, b) => b - a).map((y) => ({ label: `ปีงบ ${y}`, value: y }))
})

const dimensionOptions = [
  { label: 'รายปี', value: 'year' as const },
  { label: 'รายไตรมาส', value: 'quarter' as const },
  { label: 'รายเดือน', value: 'month' as const },
]

// In year view the year selector is meaningless (comparison spans the last ≤5
// years), so grey it out with a hint.
const yearSelectorDisabled = computed(
  () => activeTab.value === 'comparison' && dimension.value === 'year',
)

// Per-tab activation gates — feed `enabled` so each query fires only when its
// tab is visible (lazy first-paint).
const comparisonActive = computed(() => activeTab.value === 'comparison')
const forecastActive = computed(() => activeTab.value === 'forecast')
const requestActive = computed(() => activeTab.value === 'request')

const comparisonQuery = useComparison(readyYear, dimension, comparisonActive)
const forecastQuery = useForecast(readyYear, forecastActive)
const requestQuery = useRequestVsApproved(readyYear, requestActive)

// Forecast baseline: equal monthly average (backend) or the quarterly plan
// split across its three fiscal months. Linear stays the default.
const baseline = ref<'linear' | 'quarterly'>('linear')
const baselineOptions = [
  { label: 'ค่าเฉลี่ยเท่ากัน 12 เดือน (Linear)', value: 'linear' as const },
  { label: 'แผนรายไตรมาส', value: 'quarterly' as const },
]
const planBaselineActive = computed(
  () => forecastActive.value && baseline.value === 'quarterly',
)
const allOrgs = ref<number | null>(null)
const planQuery = useQuarterlyVsActual(selectedYear, allOrgs, computed(() => planBaselineActive.value && readyYear.value !== undefined))

const QUARTER_MONTHS: Record<number, number[]> = {
  1: [0, 1, 2],
  2: [3, 4, 5],
  3: [6, 7, 8],
  4: [9, 10, 11],
}
const planMonthly = computed(() => {
  const out = Array.from({ length: 12 }, () => 0)
  for (const quarter of planQuery.data.value?.quarters ?? []) {
    const perMonth = quarter.plan_amount / 3
    for (const month of QUARTER_MONTHS[quarter.quarter] ?? []) {
      out[month] = perMonth
    }
  }
  return out
})
const planCumulative = computed(() => {
  let sum = 0
  return planMonthly.value.map((value) => (sum += value))
})

// Comparison chart inputs. Year rows label by BE year; quarter/month carry a
// Thai `label`. Empty state checks rows.length (NOT some(n>0)) so a
// low-disbursement year still renders — the whole point of the comparison.
const comparisonLabels = computed(() =>
  (comparisonQuery.data.value?.rows ?? []).map((r) =>
    r.fiscal_year != null ? `ปีงบ ${r.fiscal_year}` : (r.label ?? ''),
  ),
)
const comparisonBudget = computed(() =>
  (comparisonQuery.data.value?.rows ?? []).map((r) => r.budget),
)
const comparisonDisbursed = computed(() =>
  (comparisonQuery.data.value?.rows ?? []).map((r) => r.disbursed),
)
const hasComparison = computed(() => (comparisonQuery.data.value?.rows ?? []).length > 0)

const forecast = computed(() => forecastQuery.data.value)
const hasForecast = computed(() => (forecast.value?.labels ?? []).length > 0)

const forecastMonthlyFeed = computed(() =>
  baseline.value === 'quarterly'
    ? planMonthly.value
    : (forecast.value?.forecast_monthly ?? []),
)
const forecastCumulativeFeed = computed(() =>
  baseline.value === 'quarterly'
    ? planCumulative.value
    : (forecast.value?.forecast_cumulative ?? []),
)
const baselineLabel = computed(() =>
  baseline.value === 'quarterly'
    ? 'แผนรายไตรมาสจากแผนปฏิบัติการฯ'
    : 'ค่าเฉลี่ยเท่ากัน 12 เดือน (Linear)',
)

const requestReport = computed(() => requestQuery.data.value)

interface SourceInfo {
  dataSource: 'snapshot' | 'tracking' | 'mixed'
  asOfDate: string | null
}

const comparisonSource = computed<SourceInfo | null>(() => {
  const data = comparisonQuery.data.value
  if (!data) return null
  const row = data.dimension === 'year'
    ? data.rows.find((r) => r.data_source != null || r.as_of_date != null)
    : undefined
  const dataSource = data.data_source ?? row?.data_source
  if (!dataSource) return null
  // F8: in year view the badge must name a source only when a row/year
  // actually carries it; borrowing another year's row mislabels the chart.
  const asOfDate = data.as_of_date ?? (data.dimension === 'year' ? row?.as_of_date ?? null : null)
  return { dataSource, asOfDate }
})

const forecastSource = computed<SourceInfo | null>(() => {
  const data = forecastQuery.data.value
  if (!data?.data_source) return null
  return { dataSource: data.data_source, asOfDate: data.as_of_date ?? null }
})

function sourceLabel(info: SourceInfo | null): string {
  if (!info) return ''
  if (info.dataSource === 'mixed') {
    return info.asOfDate
      ? `ผสม (Snapshot + Tracking) ณ วันที่ ${formatThaiDate(info.asOfDate)}`
      : 'ผสม (Snapshot + Tracking)'
  }
  if (info.dataSource === 'snapshot') {
    return info.asOfDate
      ? `ข้อมูลสะสม ณ วันที่ ${formatThaiDate(info.asOfDate)} (รายงานสะสม)`
      : 'ข้อมูลสะสม (รายงานสะสม)'
  }
  return 'ข้อมูลจากบันทึกเบิกจ่ายรายเดือน'
}

const comparisonSourceLabel = computed(() => sourceLabel(comparisonSource.value))
const forecastSourceLabel = computed(() => sourceLabel(forecastSource.value))

// Any section reporting subtree scope → show the "your-org-only" disclaimer.
const isScoped = computed<boolean>(() => {
  const scopes: (AnalyticsScope | undefined)[] = [
    comparisonQuery.data.value?.scope,
    forecastQuery.data.value?.scope,
    requestQuery.data.value?.scope,
  ]
  return scopes.includes('subtree')
})
</script>

<template>
  <div class="space-y-6">
    <header class="flex flex-wrap items-end justify-between gap-4">
      <div>
        <h1 class="text-2xl font-bold text-white">รายงานวิเคราะห์</h1>
        <p class="mt-1 text-sm text-dark-muted">
          เปรียบเทียบงบจัดสรรกับเบิกจ่าย พยากรณ์เทียบจริง และคำขอเทียบอนุมัติ
        </p>
      </div>

      <div class="flex flex-col items-end gap-1">
        <Select
          v-model="selectedYear"
          :options="yearOptions"
          option-label="label"
          option-value="value"
          aria-label="เลือกปีงบประมาณ"
          class="w-40"
          :disabled="yearSelectorDisabled"
        />
        <p v-if="yearSelectorDisabled" class="text-xs text-dark-muted">
          ตัวเลือกปีไม่มีผลในมุมมองรายปี
        </p>
      </div>
    </header>

    <!-- Org-scope disclaimer (any section reporting subtree scope) -->
    <div
      v-if="isScoped"
      class="flex items-center gap-2 rounded-lg border border-sky-800 bg-sky-950/40 px-4 py-2.5 text-sm text-sky-300"
    >
      <Info aria-hidden="true" class="h-4 w-4 shrink-0" />
      <span>แสดงเฉพาะข้อมูลตามสิทธิ์หน่วยงานของคุณ</span>
    </div>

    <Tabs v-model:value="activeTab">
      <TabList>
        <Tab value="comparison">เปรียบเทียบ</Tab>
        <Tab value="forecast">Forecast vs จริง</Tab>
        <Tab value="request">คำขอ vs อนุมัติ</Tab>
      </TabList>

      <TabPanels>
        <!-- ===== เปรียบเทียบ ===== -->
        <TabPanel value="comparison">
          <div class="space-y-4">
            <SelectButton
              v-model="dimension"
              :options="dimensionOptions"
              option-label="label"
              option-value="value"
              :allow-empty="false"
              aria-label="เลือกมุมมองการเปรียบเทียบ"
            />

            <p v-if="comparisonSourceLabel" class="text-xs" role="status">
              <span
                :class="comparisonSource?.dataSource === 'snapshot'
                  ? 'rounded-full border border-sky-800 bg-sky-950/50 px-3 py-1 text-sky-300'
                  : 'text-dark-muted'"
              >
                {{ comparisonSourceLabel }}
              </span>
            </p>

            <QueryErrorState v-if="comparisonQuery.isError.value" :error="comparisonQuery.error.value" :retry="() => comparisonQuery.refetch()" />

            <div
              v-else-if="comparisonQuery.isLoading.value"
              class="h-72 animate-pulse rounded-xl border border-dark-border bg-dark-card"
            />

            <div
              v-else-if="!hasComparison"
              class="flex flex-col items-center justify-center gap-2 rounded-xl border border-dark-border bg-dark-card py-16 text-dark-muted"
            >
              <Inbox aria-hidden="true" class="h-10 w-10" />
              <p class="text-sm">ยังไม่มีข้อมูลสำหรับการเปรียบเทียบ</p>
            </div>

            <section
              v-else
              class="rounded-xl border border-dark-border bg-dark-card p-5 shadow-sm"
            >
              <ComparisonChart
                :labels="comparisonLabels"
                :budget="comparisonBudget"
                :disbursed="comparisonDisbursed"
              />
              <table class="sr-only">
                <caption>เปรียบเทียบงบจัดสรรกับเบิกจ่าย (บาท)</caption>
                <thead><tr><th scope="col">รายการ</th><th scope="col">จัดสรร (บาท)</th><th scope="col">เบิกจ่าย (บาท)</th></tr></thead>
                <tbody>
                  <tr v-for="(l, i) in comparisonLabels" :key="l">
                    <th scope="row">{{ l }}</th>
                    <td>{{ comparisonBudget[i] }}</td>
                    <td>{{ comparisonDisbursed[i] }}</td>
                  </tr>
                </tbody>
              </table>
            </section>
          </div>
        </TabPanel>

        <!-- ===== Forecast vs จริง ===== -->
        <TabPanel value="forecast">
          <div class="mb-4 flex flex-wrap items-center gap-3">
            <SelectButton
              v-model="baseline"
              :options="baselineOptions"
              option-label="label"
              option-value="value"
              :allow-empty="false"
              aria-label="เลือกเกณฑ์เปรียบเทียบ"
            />
            <span class="text-xs text-dark-muted">
              เกณฑ์เปรียบเทียบ: {{ baselineLabel }}
            </span>
          </div>

          <QueryErrorState v-if="forecastQuery.isError.value" :error="forecastQuery.error.value" :retry="() => forecastQuery.refetch()" />

          <div
            v-else-if="forecastQuery.isLoading.value || (baseline === 'quarterly' && planQuery.isLoading.value)"
            class="h-72 animate-pulse rounded-xl border border-dark-border bg-dark-card"
          />

          <QueryErrorState
            v-else-if="baseline === 'quarterly' && planQuery.isError.value"
            :error="planQuery.error.value"
            :retry="() => planQuery.refetch()"
          />

          <div
            v-else-if="!hasForecast"
            class="flex flex-col items-center justify-center gap-2 rounded-xl border border-dark-border bg-dark-card py-16 text-dark-muted"
          >
            <Inbox aria-hidden="true" class="h-10 w-10" />
            <p class="text-sm">ยังไม่มีข้อมูลพยากรณ์ในปีงบนี้</p>
          </div>

          <section
            v-else-if="forecast"
            class="rounded-xl border border-dark-border bg-dark-card p-5 shadow-sm"
          >
            <p v-if="forecastSourceLabel" class="mb-4 text-xs" role="status">
              <span
                :class="forecastSource?.dataSource === 'snapshot'
                  ? 'rounded-full border border-sky-800 bg-sky-950/50 px-3 py-1 text-sky-300'
                  : 'text-dark-muted'"
              >
                {{ forecastSourceLabel }}
              </span>
            </p>
            <ForecastChart
              :labels="forecast.labels"
              :forecast-monthly="forecastMonthlyFeed"
              :actual-monthly="forecast.actual_monthly"
              :forecast-cumulative="forecastCumulativeFeed"
              :actual-cumulative="forecast.actual_cumulative"
            />
              <table class="sr-only">
                <caption>พยากรณ์เทียบเบิกจ่ายจริง (บาท)</caption>
                <thead><tr><th scope="col">เดือน</th><th scope="col">จริงรายเดือน (บาท)</th><th scope="col">พยากรณ์รายเดือน (บาท)</th><th scope="col">จริงสะสม (บาท)</th><th scope="col">พยากรณ์สะสม (บาท)</th></tr></thead>
                <tbody>
                  <tr v-for="(l, i) in forecast.labels" :key="l">
                    <th scope="row">{{ l }}</th>
                    <td>{{ forecast.actual_monthly[i] }}</td>
                    <td>{{ forecastMonthlyFeed[i] }}</td>
                    <td>{{ forecast.actual_cumulative[i] }}</td>
                    <td>{{ forecastCumulativeFeed[i] }}</td>
                  </tr>
                </tbody>
              </table>
          </section>
        </TabPanel>

        <!-- ===== คำขอ vs อนุมัติ ===== -->
        <TabPanel value="request">
          <QueryErrorState v-if="requestQuery.isError.value" :error="requestQuery.error.value" :retry="() => requestQuery.refetch()" />

          <div
            v-else-if="requestQuery.isLoading.value"
            class="h-72 animate-pulse rounded-xl border border-dark-border bg-dark-card"
          />

          <RequestApprovalChart v-else-if="requestReport" :report="requestReport" />
        </TabPanel>
      </TabPanels>
    </Tabs>
  </div>
</template>
