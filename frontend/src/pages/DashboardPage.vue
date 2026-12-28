<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { Inbox } from '@lucide/vue'
import SelectButton from 'primevue/selectbutton'
import BudgetExpenseTypeSection from '@/components/BudgetExpenseTypeSection.vue'
import BudgetStatCards from '@/components/BudgetStatCards.vue'
import DisbursementKpiSection from '@/components/DisbursementKpiSection.vue'
import MonthlyExpenditureChart from '@/components/MonthlyExpenditureChart.vue'
import OrgHierarchyFilter from '@/components/OrgHierarchyFilter.vue'
import PageHeader from '@/components/PageHeader.vue'
import QueryErrorState from '@/components/QueryErrorState.vue'
import { useDashboardSummary, useMonthlyChart } from '@/queries/useDashboard'
import { useQuarterlyVsActual } from '@/queries/useBudgetDocuments'
import { useSelectedFiscalYearReady } from '@/queries/useFiscalYears'
import { useOrganizationList } from '@/queries/useOrganizations'
import { useMyPermissions } from '@/queries/usePermissions'
import { useAuthStore } from '@/stores/auth'
import {
  buildHierarchyModel,
  emptyOrgFilterSelection,
  parseOrgFilterQuery,
  resolveEffectiveOrgIds,
  serializeOrgFilterQuery,
  type OrgFilterSelection,
} from '@/lib/orgHierarchyFilter'
import { numberFormats } from '@/lib/format'
import { formatThaiDate } from '@/lib/date'

// Every series on this page reads the same selected year + org scope (H11).
const route = useRoute()
const router = useRouter()
const { year: readyYear } = useSelectedFiscalYearReady()

const { data: permissions, isError: permissionsError } = useMyPermissions()
const canPickOrg = computed(
  () =>
    permissions.value?.is_super_admin === true || permissions.value?.has_all_orgs === true,
)
// OrganizationController::list scopes non-admins to their accessible orgs.
const canLoadOrgs = computed(() => permissions.value !== undefined)
// The router lets only this role open the settings page.
const auth = useAuthStore()
const canConfigure = computed(() => auth.user?.role === 'admin')
const { data: organizations, isLoading: orgsLoading } = useOrganizationList(canLoadOrgs)

const filterSelection = ref<OrgFilterSelection>(emptyOrgFilterSelection())
const hydratedFromUrl = ref(false)

const allowedOrgIds = computed<readonly number[] | null>(() => {
  if (!permissions.value) return null
  if (permissions.value.is_super_admin || permissions.value.has_all_orgs) return null
  return permissions.value.organization_ids
})

watch(
  [organizations, permissions],
  ([orgRows, perm]) => {
    if (hydratedFromUrl.value || !perm || !orgRows || orgRows.length === 0) return
    const model = buildHierarchyModel(orgRows, allowedOrgIds.value)
    filterSelection.value = parseOrgFilterQuery(route.query, model)
    hydratedFromUrl.value = true
  },
  { immediate: true },
)

function updateFilterSelection(next: OrgFilterSelection): void {
  filterSelection.value = next
  const serialized = serializeOrgFilterQuery(next)
  const nextQuery: Record<string, string | string[]> = {}
  for (const [key, value] of Object.entries(route.query)) {
    if (key === 'ministry' || key === 'dept' || key === 'orgs') continue
    if (typeof value === 'string') nextQuery[key] = value
    else if (Array.isArray(value)) {
      nextQuery[key] = value.filter((item): item is string => typeof item === 'string')
    }
  }
  Object.assign(nextQuery, serialized)
  void router.replace({ query: nextQuery })
}

const effectiveOrgIds = computed(() => resolveEffectiveOrgIds(filterSelection.value))
const isExactOrgSelection = computed(() => filterSelection.value.divisionIds.length > 0)
const summaryQuery = useDashboardSummary(readyYear, undefined, effectiveOrgIds, isExactOrgSelection)
const chartQuery = useMonthlyChart(readyYear, undefined, effectiveOrgIds, isExactOrgSelection)

const canViewReports = computed(
  () =>
    permissions.value?.is_super_admin === true ||
    (permissions.value?.permissions.includes('report.view') ?? false),
)
const permissionsLoaded = computed(() => permissions.value !== undefined)
const vsQuery = useQuarterlyVsActual(readyYear, effectiveOrgIds, canViewReports, isExactOrgSelection)

const pageSubtitle = computed(() =>
  summaryQuery.data.value
    ? `สรุปสถานะงบประมาณประจำปี พ.ศ. ${summaryQuery.data.value.fiscal_year}`
    : 'สรุปสถานะงบประมาณประจำปี',
)

const { baht } = numberFormats

const source = computed(() => summaryQuery.data.value?.data_source)
const asOfDate = computed(() => summaryQuery.data.value?.as_of_date ?? null)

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
    <PageHeader title="ภาพรวมงบประมาณ (Dashboard)" :subtitle="pageSubtitle" />

    <OrgHierarchyFilter
      v-if="permissionsLoaded && ((organizations?.length ?? 0) > 0 || orgsLoading)"
      :organizations="organizations ?? []"
      :permissions="permissions"
      :model-value="filterSelection"
      :loading="orgsLoading"
      @update:model-value="updateFilterSelection"
    />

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
    <BudgetStatCards :money="summaryQuery.data.value" :loading="summaryQuery.isLoading.value" />

    <DisbursementKpiSection
      :year="readyYear"
      :org-ids="effectiveOrgIds"
      :exact-orgs="isExactOrgSelection"
      :is-partial="effectiveOrgIds.length > 0 || !canPickOrg"
      :can-configure="canConfigure"
    />

    <BudgetExpenseTypeSection
      :year="readyYear"
      :org-ids="effectiveOrgIds"
      :exact-orgs="isExactOrgSelection"
    />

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
