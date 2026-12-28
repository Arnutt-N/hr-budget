<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { Landmark, Banknote, Wallet, Percent, Download, Inbox } from '@lucide/vue'
import Button from 'primevue/button'
import Select from 'primevue/select'
import TreeTable from 'primevue/treetable'
import Column from 'primevue/column'
import DataTable from 'primevue/datatable'
import Tag from 'primevue/tag'
import StatCard from '@/components/StatCard.vue'
import QueryErrorState from '@/components/QueryErrorState.vue'
import ListEmptyState from '@/components/ListEmptyState.vue'
import OrgHierarchyFilter from '@/components/OrgHierarchyFilter.vue'
import UsedBudgetBreakdown from '@/components/UsedBudgetBreakdown.vue'
import { useSelectedFiscalYearReady, useFiscalYearOptions } from '@/queries/useFiscalYears'
import { useOrganizationList } from '@/queries/useOrganizations'
import { useMyPermissions } from '@/queries/usePermissions'
import { useSnapshotDates } from '@/queries/useBudgetSnapshots'
import { usePlanVsActualHierarchy, usePlanVsActualSummary } from '@/queries/usePlanVsActual'
import { planVsActualExportUrl } from '@/api/planVsActual'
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
import type {
  PlanVsActualActivityNode,
  PlanVsActualNodeTotals,
  PlanVsActualPlanNode,
  PlanVsActualProjectNode,
  PlanVsActualRow,
} from '@/types/plan-vs-actual'

const route = useRoute()
const router = useRouter()
const { selected: selectedYear, year: readyYear } = useSelectedFiscalYearReady()
const selectedAsOfDate = ref<string | null>(null)

const yearOptions = useFiscalYearOptions()
const permissionsQuery = useMyPermissions()
const permissionsLoaded = computed(() => permissionsQuery.data.value !== undefined)
const orgQuery = useOrganizationList(permissionsLoaded)
const snapshotDatesQuery = useSnapshotDates(readyYear)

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
const summaryQuery = usePlanVsActualSummary(
  readyYear,
  effectiveOrgIds,
  selectedAsOfDate,
  isExactOrgSelection,
)
const hierarchyQuery = usePlanVsActualHierarchy(
  readyYear,
  effectiveOrgIds,
  selectedAsOfDate,
  undefined,
  isExactOrgSelection,
)

// The close-of-period list belongs to one fiscal year; reset with the year.
watch(selectedYear, () => {
  selectedAsOfDate.value = null
})

// null = the latest close-of-period date (server default).
const asOfOptions = computed(() => [
  { label: 'ล่าสุด', value: null },
  ...(snapshotDatesQuery.data.value ?? []).map((date) => ({ label: formatThaiDate(date), value: date })),
])
const asOfDisabled = computed(
  () => snapshotDatesQuery.isLoading.value || (snapshotDatesQuery.data.value ?? []).length === 0,
)

const { baht, bahtPlain: num } = numberFormats

const report = computed(() => summaryQuery.data.value)
const rows = computed<PlanVsActualRow[]>(() => report.value?.rows ?? [])
const hasRows = computed(() => rows.value.length > 0)
const isLoading = computed(() => summaryQuery.isLoading.value)
const isError = computed(() => summaryQuery.isError.value && !report.value)

function formatPercent(value: number, status?: string, suppressed?: boolean): string {
  if (suppressed || status === 'unavailable') return 'คำนวณไม่ได้'
  if (status === 'below_threshold') return '< 0.01%'
  return `${value}%`
}

const summary = computed(() => report.value?.summary)
const netBudget = computed(() => {
  const s = summary.value
  return s ? s.allocated_received + s.act_returned + s.transfer : 0
})

const isSnapshot = computed(() => report.value?.data_source === 'snapshot')
const asOfDate = computed(() => report.value?.as_of_date ?? null)
const isOrgOnly = computed(() => report.value?.granularity === 'org_only')

// The rows of an org_only year carry zeros where the report has no amounts.
function formatActual(amount: number): string {
  return isOrgOnly.value ? '-' : num.format(amount)
}

const exportUrl = computed(() =>
  planVsActualExportUrl({
    fiscal_year: selectedYear.value,
    org_ids: effectiveOrgIds.value.length > 0 ? effectiveOrgIds.value : null,
    exact_orgs: isExactOrgSelection.value,
    as_of_date: selectedAsOfDate.value,
  }),
)

interface PlanVsTreeNodeData extends PlanVsActualNodeTotals {
  kind: 'plan' | 'project' | 'activity' | 'expense'
  name: string
  code: string
  org_names: string
}

interface PlanVsTreeNode {
  key: string
  data: PlanVsTreeNodeData
  children?: PlanVsTreeNode[]
}

function totalsOf(node: PlanVsActualNodeTotals): PlanVsActualNodeTotals {
  const {
    has_plan,
    has_actual,
    plan_allocated_pba,
    plan_computed_pba,
    plan_manual_pba,
    allocated_received,
    act_returned,
    transfer,
    disbursed,
    po_commitment,
    pending,
    remaining,
    actual_total_used,
    plan_vs_received_diff,
    remaining_negative,
    rate_suppressed,
    plan_execution_pct,
    net_execution_pct,
    plan_execution_pct_status,
    net_execution_pct_status,
  } = node
  return {
    has_plan,
    has_actual,
    plan_allocated_pba,
    plan_computed_pba,
    plan_manual_pba,
    allocated_received,
    act_returned,
    transfer,
    disbursed,
    po_commitment,
    pending,
    remaining,
    actual_total_used,
    plan_vs_received_diff,
    remaining_negative,
    rate_suppressed,
    plan_execution_pct,
    net_execution_pct,
    plan_execution_pct_status,
    net_execution_pct_status,
  }
}

function planOrgNames(plan: PlanVsActualPlanNode): string {
  const names = new Set<string>()
  for (const project of plan.projects) {
    for (const activity of project.activities) {
      for (const expense of activity.expense_types) {
        if (expense.org_name) names.add(expense.org_name)
      }
    }
  }
  return [...names].join(', ')
}

function projectNode(plan: PlanVsActualPlanNode, project: PlanVsActualProjectNode): PlanVsTreeNode {
  return {
    key: `p${plan.plan_id}-${project.project_id}`,
    data: {
      ...totalsOf(project),
      kind: 'project',
      name: project.project_name || 'ไม่ระบุผลผลิต/โครงการ',
      code: project.project_fiscal_code,
      org_names: '',
    },
    children: project.activities.map((activity) => activityNode(plan, project, activity)),
  }
}

function activityNode(
  plan: PlanVsActualPlanNode,
  project: PlanVsActualProjectNode,
  activity: PlanVsActualActivityNode,
): PlanVsTreeNode {
  return {
    key: `a${plan.plan_id}-${project.project_id}-${activity.activity_id}`,
    data: {
      ...totalsOf(activity),
      kind: 'activity',
      name: activity.activity_name || 'ไม่ระบุกิจกรรม',
      code: '',
      org_names: '',
    },
    children: activity.expense_types.map((expense) => ({
      key: `e${expense.organization_id}-${expense.plan_id}-${expense.project_id}-${expense.activity_id}-${expense.expense_type_id}`,
      data: {
        ...totalsOf(expense),
        kind: 'expense',
        name: expense.expense_type_name || 'ไม่ระบุงบรายจ่าย',
        code: expense.expense_type_fiscal_code,
        org_names: expense.org_name,
      },
    })),
  }
}

const flatRows = computed(() =>
  rows.value.map((row) => ({
    ...row,
    flatKey: [
      row.organization_id,
      row.plan_id,
      row.project_id,
      row.activity_id,
      row.expense_type_id,
    ].join('-'),
  })),
)

const treeNodes = computed<PlanVsTreeNode[]>(() => {
  const plans = hierarchyQuery.data.value?.plans ?? []
  return plans.map((plan) => ({
    key: `plan-${plan.plan_id}`,
    data: {
      ...totalsOf(plan),
      kind: 'plan',
      name: plan.plan_name || 'ไม่ระบุแผนงาน',
      code: plan.plan_activity_code,
      org_names: planOrgNames(plan),
    },
    children: plan.projects.map((project) => projectNode(plan, project)),
  }))
})

// Hierarchy failure or an empty tree still leaves the flat summary usable.
const showFlat = computed(() => treeNodes.value.length === 0 && hasRows.value)
</script>

<template>
  <div class="space-y-6">
    <header class="flex flex-wrap items-end justify-between gap-4">
      <div>
        <h1 class="text-2xl font-bold text-white">แผนงบประมาณเทียบผลเบิกจ่าย</h1>
        <p class="mt-1 text-sm text-dark-muted">
          เปรียบเทียบงบตาม พ.ร.บ. กับผลเบิกจ่ายจริงตามรหัสงบประมาณ ประจำปีงบ พ.ศ. {{ selectedYear }}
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
          as="a"
          :href="hasRows ? exportUrl : undefined"
          label="ส่งออก Excel"
          severity="success"
          :disabled="!hasRows"
          :class="{ 'pointer-events-none': !hasRows }"
          :aria-disabled="!hasRows ? 'true' : undefined"
          :title="!hasRows ? 'ยังไม่มีข้อมูลให้ส่งออก' : undefined"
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

    <!-- Data source badges -->
    <div v-if="report" class="space-y-2 text-sm">
      <div class="flex flex-wrap items-center gap-2">
        <span
          v-if="isSnapshot && asOfDate"
          class="rounded-full border border-sky-800 bg-sky-950/50 px-3 py-1 text-xs font-medium text-sky-300"
        >
          ข้อมูลสะสม ณ วันที่ {{ formatThaiDate(asOfDate) }} (รายงานสะสม)
        </span>
        <span v-if="!isSnapshot" class="text-dark-muted">ยังไม่มีผลเบิกจ่ายสะสมในปีงบนี้</span>
        <span v-if="report.organization_label" class="text-dark-muted">{{ report.organization_label }}</span>
        <span v-if="report.summary.remaining_negative" class="rounded-full border border-red-800 bg-red-950/40 px-3 py-1 text-xs font-medium text-red-300">คงเหลือติดลบ</span>
      </div>
      <p
        v-if="isOrgOnly"
        class="rounded-lg border border-amber-800 bg-amber-950/40 px-3 py-2 text-xs text-amber-300"
      >
        ปีงบนี้ยังไม่มีข้อมูลสะสมระดับกิจกรรม ผลเบิกจ่ายจึงเป็นยอดระดับหน่วยงาน
        และอัตราเทียบรายกิจกรรมไม่มีความหมาย — ตารางแสดงเฉพาะฝั่งแผน
      </p>
    </div>

    <QueryErrorState
      v-if="isError"
      :error="summaryQuery.error.value"
      :retry="() => summaryQuery.refetch()"
    />

    <!-- KPI cards -->
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
      <template v-if="isLoading">
        <div
          v-for="n in 4"
          :key="n"
          class="h-36 animate-pulse rounded-xl border border-dark-border bg-dark-card"
        />
      </template>
      <template v-else-if="summary">
        <StatCard
          label="งบตาม พ.ร.บ."
          :value="baht.format(summary.plan_allocated_pba)"
          accent="sky"
          hero
          :icon="Landmark"
          :sub="summary.plan_pba_source === 'report' ? 'จากรายงานผลเบิกจ่าย (ยังไม่มียอดในแผน)' : undefined"
        />
        <StatCard label="งบสุทธิ" :value="baht.format(netBudget)" accent="emerald" :icon="Banknote" />
        <StatCard label="ใช้ไปแล้ว" :value="baht.format(summary.actual_total_used)" accent="amber" :icon="Wallet">
          <template #details>
            <UsedBudgetBreakdown
              :disbursed="summary.disbursed"
              :pending="summary.pending"
              :po="summary.po_commitment"
              :total-used="summary.actual_total_used"
              :total-budget="netBudget"
            />
          </template>
        </StatCard>
        <StatCard
          label="อัตราเบิกจ่ายเทียบ พ.ร.บ."
          :value="formatPercent(summary.plan_execution_pct, summary.plan_execution_pct_status)"
          accent="violet"
          :icon="Percent"
        />
      </template>
    </div>

    <!-- Empty state -->
    <div
      v-if="!isLoading && !isError && !hasRows"
      class="flex flex-col items-center justify-center gap-2 rounded-xl border border-dark-border bg-dark-card py-16 text-dark-muted"
    >
      <Inbox aria-hidden="true" class="h-10 w-10" />
      <ListEmptyState message="ยังไม่มีข้อมูลแผนงบประมาณในปีงบนี้" />
    </div>

    <section
      v-else-if="!isError && hasRows && (treeNodes.length > 0 || showFlat)"
      class="rounded-xl border border-dark-border bg-dark-card p-2 shadow-sm"
    >
      <div class="table-scroll">
        <TreeTable
          v-if="treeNodes.length > 0"
          :value="treeNodes"
          data-key="key"
          class="text-sm"
        >
          <template #empty><ListEmptyState message="ยังไม่มีข้อมูลแผนงบประมาณในปีงบนี้" /></template>
          <Column header="แผนงาน/โครงการ/กิจกรรม" expander style="min-width: 20rem">
            <template #body="{ node }">
              <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-2 font-medium text-white">
                  <span>{{ node.data.name }}</span>
                  <Tag
                    v-if="node.data.kind === 'expense' && node.data.plan_computed_pba > 0"
                    value="คำนวณอัตรากำลัง"
                    severity="info"
                  />
                </div>
                <div v-if="node.data.org_names" class="text-xs text-dark-muted">
                  {{ node.data.org_names }}
                </div>
              </div>
            </template>
          </Column>
          <Column header="รหัส">
            <template #body="{ node }">
              <span class="font-mono text-xs text-dark-muted">{{ node.data.code || '-' }}</span>
            </template>
          </Column>
          <Column header="งบตาม พ.ร.บ." class="text-right">
            <template #body="{ node }">{{ num.format(node.data.plan_allocated_pba) }}</template>
          </Column>
          <Column header="ได้รับจัดสรร" class="text-right">
            <template #body="{ node }">{{ formatActual(node.data.allocated_received) }}</template>
          </Column>
          <Column header="โอนเปลี่ยนแปลง" class="text-right">
            <template #body="{ node }">{{ formatActual(node.data.transfer) }}</template>
          </Column>
          <Column header="เบิกจ่าย" class="text-right">
            <template #body="{ node }">{{ formatActual(node.data.disbursed) }}</template>
          </Column>
          <Column header="PO คงค้าง" class="text-right">
            <template #body="{ node }">{{ formatActual(node.data.po_commitment) }}</template>
          </Column>
          <Column header="ใช้ไป" class="text-right">
            <template #body="{ node }">{{ formatActual(node.data.actual_total_used) }}</template>
          </Column>
          <Column header="ผลต่าง (ได้รับจัดสรร - พ.ร.บ.)" class="text-right">
            <template #body="{ node }">
              <span :class="isOrgOnly ? undefined : node.data.plan_vs_received_diff < 0 ? 'text-red-400' : 'text-emerald-400'">
                {{ formatActual(node.data.plan_vs_received_diff) }}
              </span>
            </template>
          </Column>
          <Column header="% เทียบ พ.ร.บ." class="text-right">
            <template #body="{ node }">{{ formatPercent(node.data.plan_execution_pct, node.data.plan_execution_pct_status, node.data.rate_suppressed) }}</template>
          </Column>
          <Column header="% เทียบงบสุทธิ" class="text-right">
            <template #body="{ node }">{{ formatPercent(node.data.net_execution_pct, node.data.net_execution_pct_status, node.data.rate_suppressed) }}</template>
          </Column>
        </TreeTable>

        <!-- Fallback when the hierarchy endpoint fails or returns nothing -->
        <DataTable v-else :value="flatRows" data-key="flatKey" class="text-sm">
          <template #empty><ListEmptyState message="ยังไม่มีข้อมูลแผนงบประมาณในปีงบนี้" /></template>
          <Column field="org_name" header="หน่วยงาน" />
          <Column header="แผนงาน/ผลผลิต/กิจกรรม">
            <template #body="{ data }">
              <div class="font-medium text-white">{{ data.plan_name || '-' }}</div>
              <div class="text-xs text-dark-muted">
                {{ data.project_name || '-' }} · {{ data.activity_name || '-' }} ·
                {{ data.expense_type_name || '-' }}
              </div>
            </template>
          </Column>
          <Column header="รหัส">
            <template #body="{ data }">
              <span class="font-mono text-xs text-dark-muted">
                {{ data.project_fiscal_code || data.plan_activity_code || '-' }}
              </span>
            </template>
          </Column>
          <Column header="งบตาม พ.ร.บ." class="text-right">
            <template #body="{ data }">{{ num.format(data.plan_allocated_pba) }}</template>
          </Column>
          <Column header="ได้รับจัดสรร" class="text-right">
            <template #body="{ data }">{{ formatActual(data.allocated_received) }}</template>
          </Column>
          <Column header="เบิกจ่าย" class="text-right">
            <template #body="{ data }">{{ formatActual(data.disbursed) }}</template>
          </Column>
          <Column header="PO คงค้าง" class="text-right">
            <template #body="{ data }">{{ formatActual(data.po_commitment) }}</template>
          </Column>
          <Column header="ใช้ไป" class="text-right">
            <template #body="{ data }">{{ formatActual(data.actual_total_used) }}</template>
          </Column>
          <Column header="ผลต่าง (ได้รับจัดสรร - พ.ร.บ.)" class="text-right">
            <template #body="{ data }">{{ formatActual(data.plan_vs_received_diff) }}</template>
          </Column>
          <Column header="% เทียบ พ.ร.บ." class="text-right">
            <template #body="{ data }">{{ formatPercent(data.plan_execution_pct, data.plan_execution_pct_status, data.rate_suppressed) }}</template>
          </Column>
        </DataTable>
      </div>
    </section>
  </div>
</template>
