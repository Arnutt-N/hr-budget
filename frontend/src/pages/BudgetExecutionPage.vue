<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { Inbox, Download, Upload } from '@lucide/vue'
import Button from 'primevue/button'
import QueryErrorState from '@/components/QueryErrorState.vue'
import Select from 'primevue/select'
import SelectButton from 'primevue/selectbutton'
import DataTable from 'primevue/datatable'
import Column from 'primevue/column'
import BudgetStatCards from '@/components/BudgetStatCards.vue'
import HorizontalBarChart from '@/components/HorizontalBarChart.vue'
import BudgetSnapshotImportDialog from '@/components/BudgetSnapshotImportDialog.vue'
import OrgHierarchyFilter from '@/components/OrgHierarchyFilter.vue'
import { useExecutionReport, useExecutionYears, useUpdateDefaultBudgetView } from '@/queries/useBudgetExecution'
import { useSnapshotDates } from '@/queries/useBudgetSnapshots'
import { useMyPermissions } from '@/queries/usePermissions'
import { executionExportUrl } from '@/api/budgetExecution'
import { useOrganizationList } from '@/queries/useOrganizations'
import { useSelectedFiscalYearReady } from '@/queries/useFiscalYears'
import {
  buildHierarchyModel,
  emptyOrgFilterSelection,
  parseOrgFilterQuery,
  resolveEffectiveOrgIds,
  serializeOrgFilterQuery,
  type OrgFilterSelection,
} from '@/lib/orgHierarchyFilter'
import type { BudgetView, ExecutionProject } from '@/types/budget-execution'
import { numberFormats } from '@/lib/format'
import { queryClient } from '@/lib/queryClient'
import { formatThaiDate } from '@/lib/date'
import { useNotify } from '@/composables/useNotify'

const route = useRoute()
const router = useRouter()
const { current: currentFiscalYear, selected: selectedYear, year: readyYear } = useSelectedFiscalYearReady()
const selectedAsOfDate = ref<string | null>(null)
// The view this browser picked last; null = the default view the server applies.
const VIEW_STORAGE_KEY = 'budget-execution-view'
const storedView = localStorage.getItem(VIEW_STORAGE_KEY)
const selectedView = ref<BudgetView | null>(
  storedView === 'owner' || storedView === 'spender' ? storedView : null,
)
function pickView(next: BudgetView): void {
  selectedView.value = next
  localStorage.setItem(VIEW_STORAGE_KEY, next)
}
const importDialogVisible = ref(false)

const yearsQuery = useExecutionYears()
const snapshotDatesQuery = useSnapshotDates(readyYear)
const permissionsQuery = useMyPermissions()
const permissionsLoaded = computed(() => permissionsQuery.data.value !== undefined)
const orgQuery = useOrganizationList(permissionsLoaded)

const filterSelection = ref<OrgFilterSelection>(emptyOrgFilterSelection())
const hydratedFromUrl = ref(false)
const allowedOrgIds = computed<readonly number[] | null>(() => {
  const perm = permissionsQuery.data.value
  if (!perm) return null
  if (perm.is_super_admin || perm.has_all_orgs) return null
  return perm.organization_ids
})

watch(
  [() => orgQuery.data.value, () => permissionsQuery.data.value],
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
const reportQuery = useExecutionReport(
  readyYear,
  effectiveOrgIds,
  selectedAsOfDate,
  undefined,
  selectedView,
  isExactOrgSelection,
)

// Year options: data years ∪ current year, deduped, newest first — so the
// current year is always selectable even before any disbursement is recorded.
const yearOptions = computed(() => {
  const years = new Set<number>([currentFiscalYear.value])
  for (const y of yearsQuery.data.value ?? []) years.add(y.fiscal_year)
  return [...years].sort((a, b) => b - a).map((y) => ({ label: `ปีงบ ${y}`, value: y }))
})

// null = the latest close-of-period date (server default).
const asOfOptions = computed(() => [
  { label: 'ล่าสุด', value: null },
  ...(snapshotDatesQuery.data.value ?? []).map((date) => ({ label: formatThaiDate(date), value: date })),
])
const asOfDisabled = computed(
  () => snapshotDatesQuery.isLoading.value || (snapshotDatesQuery.data.value ?? []).length === 0,
)

const { bahtPlain: num } = numberFormats

const stats = computed(() => reportQuery.data.value?.stats)
const projects = computed<ExecutionProject[]>(() => reportQuery.data.value?.projects ?? [])
const hasData = computed(() => projects.value.length > 0)

function formatPercent(value: number, status?: string): string {
  if (status === 'unavailable') return 'คำนวณไม่ได้'
  if (status === 'below_threshold') return '< 0.01%'
  return `${value}%`
}

function usedPercentClass(value: number): string {
  if (value > 100) return 'bg-red-500/15 text-red-400'
  if (value >= 90) return 'bg-emerald-500/15 text-emerald-400'
  if (value >= 50) return 'bg-amber-500/15 text-amber-400'
  return 'bg-slate-500/15 text-slate-300'
}

// Rows typed in by month have no figure under the act.
const money = computed(
  () => stats.value && { ...stats.value, allocated_pba: isSnapshot.value ? stats.value.allocated_pba : null },
)

const categoryChart = computed(() => reportQuery.data.value?.category_chart ?? { labels: [], values: [] })
const orgChart = computed(() => reportQuery.data.value?.org_chart ?? { labels: [], values: [] })

const exportUrl = computed(() =>
  executionExportUrl(
    selectedYear.value,
    effectiveOrgIds.value,
    selectedAsOfDate.value,
    undefined,
    selectedView.value,
    isExactOrgSelection.value,
  ),
)

const source = computed(() => reportQuery.data.value?.data_source)
const asOfDate = computed(() => reportQuery.data.value?.as_of_date ?? null)
const isSnapshot = computed(() => source.value === 'snapshot')

const VIEW_OPTIONS: { label: string; value: BudgetView }[] = [
  { label: 'ตามเจ้าของงบ', value: 'owner' },
  { label: 'ตามผู้ใช้เงิน', value: 'spender' },
]
const VIEW_TEXT: Record<BudgetView, { note: string; orgChart: string; categoryChart: string; amount: string }> = {
  owner: {
    note: 'เงินที่โอนให้หน่วยงานอื่นใช้ นับรวมกับหน่วยเจ้าของงบ',
    orgChart: 'งบจัดสรรตามหน่วยงาน',
    categoryChart: 'งบจัดสรรตามโครงการ (สูงสุด 5)',
    amount: 'งบจัดสรร (บาท)',
  },
  spender: {
    note: 'เงินที่โอนให้หน่วยงานอื่นใช้ แสดงที่หน่วยงานผู้ใช้เงิน',
    orgChart: 'งบสุทธิตามหน่วยงาน',
    categoryChart: 'งบสุทธิตามโครงการ (สูงสุด 5)',
    amount: 'งบสุทธิ (บาท)',
  },
}
// The choice stays in place while the next report loads, so it keeps keyboard focus.
const canSwitchView = ref(false)
watch(
  () => reportQuery.data.value,
  (report) => {
    if (report) canSwitchView.value = report.can_switch_view ?? false
  },
  { immediate: true },
)
const view = computed<BudgetView>(() => reportQuery.data.value?.view ?? selectedView.value ?? 'owner')
const viewText = computed(() => VIEW_TEXT[view.value])
const defaultViewMutation = useUpdateDefaultBudgetView()
const notify = useNotify()
const canSetDefaultView = computed(
  () => can('masterdata.manage') && reportQuery.data.value?.default_view != null,
)
const isDefaultView = computed(() => reportQuery.data.value?.default_view === view.value)
function saveDefaultView(): void {
  const label = VIEW_OPTIONS.find((option) => option.value === view.value)?.label
  defaultViewMutation.mutate(view.value, {
    onSuccess: () => notify.success(`ตั้ง "${label}" เป็นค่าเริ่มต้นของทุกคนแล้ว`),
  })
}

// งบตาม พ.ร.บ. exists only on the snapshot path; tracking rows keep '-'.
function formatPba(value: number | null): string {
  return isSnapshot.value && value != null ? num.format(value) : '-'
}

function can(permission: string): boolean {
  const mine = permissionsQuery.data.value
  return !!mine && (mine.is_super_admin || mine.permissions.includes(permission))
}
const canImport = computed(() => can('disbursement.record'))

function onImported(): void {
  for (const queryKey of [
    ['budget-execution'],
    ['budget-snapshots'],
    ['dashboard'],
    ['analytics'],
    ['plan-vs-actual'],
    ['budget-documents'],
    ['capital-items'],
    ['disbursement-kpi'],
  ]) {
    void queryClient.invalidateQueries({ queryKey })
  }
  reportQuery.refetch()
  snapshotDatesQuery.refetch()
}

// Row expansion state — expand a project to reveal its activity rows.
const expandedRows = ref<Record<number, boolean>>({})
// Collapse expansions whenever the underlying report changes.
watch([selectedYear, effectiveOrgIds, selectedAsOfDate, selectedView], () => {
  expandedRows.value = {}
})
// The close-of-period list belongs to one fiscal year; reset with the year.
watch(selectedYear, () => {
  selectedAsOfDate.value = null
})
</script>

<template>
  <div class="space-y-6">
    <header class="flex flex-wrap items-end justify-between gap-4">
      <div>
        <h1 class="text-2xl font-bold text-white">ผลการเบิกจ่ายงบประมาณ</h1>
        <p class="mt-1 text-sm text-dark-muted">
          สรุปการจัดสรรและเบิกจ่ายตามผลผลิต/โครงการ ประจำปีงบ พ.ศ. {{ selectedYear }}
        </p>
      </div>

      <div class="flex flex-wrap items-center gap-3">
        <Select
          v-model="selectedYear"
          :options="yearOptions"
          option-label="label"
          option-value="value"
          aria-label="เลือกปีงบประมาณ"
          class="w-40"
        />
        <Select
          v-model="selectedAsOfDate"
          :options="asOfOptions"
          option-label="label"
          option-value="value"
          aria-label="เลือกวันที่ปิดงวด"
          placeholder="ล่าสุด"
          class="w-44"
          :disabled="asOfDisabled"
          :loading="snapshotDatesQuery.isLoading.value"
        />
        <Button
          v-if="canImport"
          label="นำเข้าผลเบิกจ่ายสะสม"
          severity="secondary"
          @click="importDialogVisible = true"
        >
          <template #icon><Upload aria-hidden="true" class="h-4 w-4" /></template>
        </Button>
        <Button
          as="a"
          :href="hasData ? exportUrl : undefined"
          label="ส่งออก Excel"
          severity="success"
          :disabled="!hasData"
          :class="{ 'pointer-events-none': !hasData }"
          :aria-disabled="!hasData ? 'true' : undefined"
          :title="!hasData ? 'ยังไม่มีข้อมูลให้ส่งออก' : undefined"
        >
          <template #icon><Download aria-hidden="true" class="h-4 w-4" /></template>
        </Button>
      </div>
    </header>

    <OrgHierarchyFilter
      v-if="permissionsLoaded && ((orgQuery.data.value?.length ?? 0) > 0 || orgQuery.isLoading.value)"
      :organizations="orgQuery.data.value ?? []"
      :permissions="permissionsQuery.data.value"
      :model-value="filterSelection"
      :loading="orgQuery.isLoading.value"
      @update:model-value="updateFilterSelection"
    />

    <!-- Data source badge (rendered only once the report has loaded) -->
    <div v-if="source" class="flex flex-wrap items-center gap-2 text-sm">
      <span
        v-if="isSnapshot && asOfDate"
        class="rounded-full border border-sky-800 bg-sky-950/50 px-3 py-1 text-xs font-medium text-sky-300"
      >
        ข้อมูลสะสม ณ วันที่ {{ formatThaiDate(asOfDate) }}
      </span>
      <span class="text-dark-muted">
        {{ isSnapshot ? 'รายงานสะสม' : 'บันทึกเบิกจ่ายรายเดือน' }}
      </span>
      <span v-if="reportQuery.data.value?.organization_label" class="text-dark-muted">
        {{ reportQuery.data.value.organization_label }} · ปีงบ พ.ศ. {{ selectedYear }}
      </span>
      <span
        v-if="stats?.remaining_negative"
        class="rounded-full border border-red-800 bg-red-950/40 px-3 py-1 text-xs font-medium text-red-300"
      >
        คงเหลือติดลบ — เกินวงเงินที่ได้รับ
      </span>
    </div>

    <!-- Where money moved between units is shown -->
    <div v-if="canSwitchView" class="flex flex-wrap items-center gap-3 text-sm">
      <SelectButton
        :model-value="view"
        :options="VIEW_OPTIONS"
        option-label="label"
        option-value="value"
        :allow-empty="false"
        aria-label="เลือกมุมมองรายงาน"
        @update:model-value="pickView"
      />
      <span class="text-dark-muted">{{ viewText.note }}</span>
      <Button
        v-if="canSetDefaultView && !isDefaultView"
        label="ตั้งเป็นค่าเริ่มต้นของทุกคน"
        severity="secondary"
        outlined
        size="small"
        :loading="defaultViewMutation.isPending.value"
        @click="saveDefaultView"
      />
      <span v-else-if="canSetDefaultView" class="rounded-full border border-dark-border px-3 py-1 text-xs text-slate-300">
        ค่าเริ่มต้นของทุกคน
      </span>
      <span v-if="defaultViewMutation.isError.value" role="alert" class="text-red-300">
        {{ defaultViewMutation.error.value?.message }}
      </span>
    </div>

    <QueryErrorState v-if="reportQuery.isError.value" :error="reportQuery.error.value" :retry="() => reportQuery.refetch()" />

    <!-- KPI cards -->
    <BudgetStatCards :money="money" :loading="reportQuery.isLoading.value" />

    <!-- Empty state -->
    <div
      v-if="!reportQuery.isLoading.value && !hasData"
      class="flex flex-col items-center justify-center gap-2 rounded-xl border border-dark-border bg-dark-card py-16 text-dark-muted"
    >
      <Inbox aria-hidden="true" class="h-10 w-10" />
      <p v-if="canSwitchView && view === 'owner'" class="text-sm">
        หน่วยงานนี้ไม่ได้เป็นเจ้าของงบ เลือก "ตามผู้ใช้เงิน" เพื่อดูเงินที่ได้รับโอนมา
      </p>
      <p v-else class="text-sm">ยังไม่มีข้อมูลการเบิกจ่ายในปีงบนี้</p>
    </div>

    <template v-else-if="hasData">
      <!-- Charts -->
      <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
        <section class="rounded-xl border border-dark-border bg-dark-card p-5 shadow-sm">
          <h2 class="mb-4 text-base font-semibold text-white">{{ viewText.categoryChart }}</h2>
          <HorizontalBarChart :title="viewText.categoryChart" :labels="categoryChart.labels" :values="categoryChart.values" />
          <table class="sr-only">
            <caption>{{ viewText.categoryChart }} (บาท)</caption>
            <thead><tr><th scope="col">โครงการ</th><th scope="col">{{ viewText.amount }}</th></tr></thead>
            <tbody>
              <tr v-for="(label, i) in categoryChart.labels" :key="label">
                <th scope="row">{{ label }}</th>
                <td>{{ categoryChart.values[i] }}</td>
              </tr>
            </tbody>
          </table>
        </section>
        <section class="rounded-xl border border-dark-border bg-dark-card p-5 shadow-sm">
          <h2 class="mb-4 text-base font-semibold text-white">{{ viewText.orgChart }}</h2>
          <HorizontalBarChart
            :title="viewText.orgChart"
            :labels="orgChart.labels"
            :values="orgChart.values"
            color="#8b5cf6"
            hover-color="#a78bfa"
          />
          <table class="sr-only">
            <caption>{{ viewText.orgChart }} (บาท)</caption>
            <thead><tr><th scope="col">หน่วยงาน</th><th scope="col">{{ viewText.amount }}</th></tr></thead>
            <tbody>
              <tr v-for="(label, i) in orgChart.labels" :key="label">
                <th scope="row">{{ label }}</th>
                <td>{{ orgChart.values[i] }}</td>
              </tr>
            </tbody>
          </table>
        </section>
      </div>

      <!-- Breakdown table (expand a project to see its activities) -->
      <section class="rounded-xl border border-dark-border bg-dark-card p-2 shadow-sm">
        <div class="table-scroll">
        <DataTable
          v-model:expanded-rows="expandedRows"
          :value="projects"
          data-key="project_id"
          class="text-sm"
        >
          <Column expander style="width: 3rem" />
          <Column field="project_name" header="ผลผลิต/โครงการ">
            <template #body="{ data }">
              <div class="font-medium text-white">{{ data.project_name }}</div>
              <div class="text-xs text-dark-muted">{{ data.org_name }}</div>
            </template>
          </Column>
          <Column header="งบตาม พ.ร.บ." class="text-right">
            <template #body="{ data }">{{ formatPba(data.allocated_pba) }}</template>
          </Column>
          <Column header="ได้รับจัดสรร" class="text-right">
            <template #body="{ data }">{{ num.format(data.allocated) }}</template>
          </Column>
          <Column v-if="isSnapshot" header="พ.ร.บ. โอนกลับ" class="text-right">
            <template #body="{ data }">{{ num.format(data.act_returned) }}</template>
          </Column>
          <Column v-if="isSnapshot" header="โอนเปลี่ยนแปลง" class="text-right">
            <template #body="{ data }">{{ num.format(data.transfer) }}</template>
          </Column>
          <Column header="งบสุทธิ" class="text-right">
            <template #body="{ data }">{{ num.format(data.net_budget) }}</template>
          </Column>
          <Column header="ขออนุมัติ" class="text-right">
            <template #body="{ data }">{{ num.format(data.pending) }}</template>
          </Column>
          <Column header="ใช้ไป" class="text-right">
            <template #body="{ data }">{{ num.format(data.total_used) }}</template>
          </Column>
          <Column header="คงเหลือ" class="text-right">
            <template #body="{ data }">
              <span :class="data.balance_negative ? 'text-red-400' : ''">{{ num.format(data.balance) }}</span>
              <span v-if="data.balance_negative" class="block text-xs text-red-300">คงเหลือติดลบ</span>
            </template>
          </Column>
          <Column header="% ใช้ไป" class="text-right">
            <template #body="{ data }">
              <span
                class="rounded px-2 py-0.5 text-xs font-medium"
                :class="usedPercentClass(data.used_percent)"
              >
                {{ formatPercent(data.used_percent, data.used_percent_status) }}
              </span>
            </template>
          </Column>

          <template #expansion="{ data }">
            <div class="bg-dark-bg/60 p-3">
              <div class="table-scroll">
              <DataTable :value="data.activities" class="text-xs" data-key="activity_id">
                <Column field="activity_name" header="กิจกรรม" />
                <Column field="org_name" header="หน่วยงาน" />
                <Column header="งบตาม พ.ร.บ." class="text-right">
                  <template #body="{ data: a }">{{ formatPba(a.allocated_pba) }}</template>
                </Column>
                <Column header="ได้รับจัดสรร" class="text-right">
                  <template #body="{ data: a }">{{ num.format(a.allocated) }}</template>
                </Column>
                <Column v-if="isSnapshot" header="พ.ร.บ. โอนกลับ" class="text-right">
                  <template #body="{ data: a }">{{ num.format(a.act_returned) }}</template>
                </Column>
                <Column v-if="isSnapshot" header="โอนเปลี่ยนแปลง" class="text-right">
                  <template #body="{ data: a }">{{ num.format(a.transfer) }}</template>
                </Column>
                <Column header="งบสุทธิ" class="text-right">
                  <template #body="{ data: a }">{{ num.format(a.net_budget) }}</template>
                </Column>
                <Column header="เบิกจ่าย" class="text-right">
                  <template #body="{ data: a }">{{ num.format(a.disbursed) }}</template>
                </Column>
                <Column header="PO คงค้าง" class="text-right">
                  <template #body="{ data: a }">{{ num.format(a.po) }}</template>
                </Column>
                <Column header="ใช้ไป" class="text-right">
                  <template #body="{ data: a }">{{ num.format(a.total_used) }}</template>
                </Column>
                <Column header="คงเหลือ" class="text-right">
                  <template #body="{ data: a }">
                    <span :class="a.balance_negative ? 'text-red-400' : ''">{{ num.format(a.balance) }}</span>
                    <span v-if="a.balance_negative" class="block text-xs text-red-300">คงเหลือติดลบ</span>
                  </template>
                </Column>
                <Column header="% ใช้ไป" class="text-right">
                  <template #body="{ data: a }">{{ formatPercent(a.used_percent, a.used_percent_status) }}</template>
                </Column>
              </DataTable>
              </div>
            </div>
          </template>
        </DataTable>
        </div>
      </section>
    </template>

    <BudgetSnapshotImportDialog v-model:visible="importDialogVisible" @imported="onImported" />
  </div>
</template>
