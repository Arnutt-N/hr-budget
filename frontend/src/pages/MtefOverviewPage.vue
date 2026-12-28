<script setup lang="ts">
import { computed, ref } from 'vue'
import { Inbox } from '@lucide/vue'
import Column from 'primevue/column'
import DataTable from 'primevue/datatable'
import Select from 'primevue/select'
import Tab from 'primevue/tab'
import TabList from 'primevue/tablist'
import TabPanel from 'primevue/tabpanel'
import TabPanels from 'primevue/tabpanels'
import Tabs from 'primevue/tabs'
import Tag from 'primevue/tag'
import PageHeader from '@/components/PageHeader.vue'
import QueryErrorState from '@/components/QueryErrorState.vue'
import ListEmptyState from '@/components/ListEmptyState.vue'
import GroupedBarChart from '@/components/GroupedBarChart.vue'
import OrgHierarchyFilter from '@/components/OrgHierarchyFilter.vue'
import { useOrgHierarchyFilter } from '@/composables/useOrgHierarchyFilter'
import { numberFormats } from '@/lib/format'
import { useSelectedFiscalYearReady, useFiscalYearOptions } from '@/queries/useFiscalYears'
import { useOrganizationList } from '@/queries/useOrganizations'
import { useMyPermissions } from '@/queries/usePermissions'
import {
  useMtefByAgency,
  useMtefSummary,
  useNonBudgetaryFunds,
  useStrategicLinks,
} from '@/queries/useBudgetDocuments'
import type {
  FundMetric,
  ProjectionType,
  StrategicNodeType,
} from '@/types/budget-document'

const { selected: selectedYear, year: readyYear } = useSelectedFiscalYearReady()
const yearOptions = useFiscalYearOptions()
const { data: permissions } = useMyPermissions()
const { data: organizations, isLoading: orgsLoading } = useOrganizationList(
  computed(() => permissions.value !== undefined),
)
const {
  filterSelection,
  effectiveOrgIds,
  isExactOrgSelection,
  permissionsLoaded,
  updateFilterSelection,
} = useOrgHierarchyFilter(organizations, permissions)

const activeTab = ref<'overview' | 'funds' | 'strategic'>('overview')
const overviewActive = computed(() => activeTab.value === 'overview')
const fundsActive = computed(() => activeTab.value === 'funds')
const strategicActive = computed(() => activeTab.value === 'strategic')

const summaryQuery = useMtefSummary(readyYear, effectiveOrgIds, isExactOrgSelection)
const byAgencyQuery = useMtefByAgency(readyYear, overviewActive, effectiveOrgIds, isExactOrgSelection)
const agencyKeyRows = computed(() =>
  (byAgencyQuery.data.value?.rows ?? []).map((row) => ({
    ...row,
    agencyKey: `${row.organization_id}-${row.target_fiscal_year}`,
  })),
)
const fundsQuery = useNonBudgetaryFunds(readyYear, effectiveOrgIds, fundsActive, isExactOrgSelection)
const strategicQuery = useStrategicLinks(readyYear, effectiveOrgIds, strategicActive, isExactOrgSelection)

const { bahtPlain: num } = numberFormats

const projectionLabel: Record<ProjectionType, string> = {
  actual_prior: 'ผลเบิกจ่ายจริงปีก่อน',
  approved_act: 'งบที่อนุมัติ',
  forward_estimate: 'ประมาณการล่วงหน้า',
}
const projectionOrder: ProjectionType[] = [
  'actual_prior',
  'approved_act',
  'forward_estimate',
]
const projectionColors: Record<ProjectionType, string> = {
  actual_prior: '#0ea5e9',
  approved_act: '#10b981',
  forward_estimate: '#f59e0b',
}

const metricLabel: Record<FundMetric, string> = {
  opening_balance: 'ยอดยกมา',
  revenue: 'รายรับ',
  expenditure: 'รายจ่าย',
  closing_balance: 'ยอดคงเหลือ',
  co_funding: 'เงินสมทบ',
}
const nodeTypeLabel: Record<StrategicNodeType, string> = {
  national_strategy: 'ยุทธศาสตร์ชาติ',
  master_plan: 'แผนแม่บท',
  allocation_strategy: 'ยุทธศาสตร์การจัดสรร',
}

// Amount per target year, grouped by projection type (budget sources summed).
const chart = computed(() => {
  const rows = summaryQuery.data.value?.rows ?? []
  const years = [...new Set(rows.map((row) => row.target_fiscal_year))].sort((a, b) => a - b)
  const series = projectionOrder
    .map((type) => ({
      label: projectionLabel[type],
      color: projectionColors[type],
      data: years.map((year) =>
        rows
          .filter((row) => row.target_fiscal_year === year && row.projection_type === type)
          .reduce((sum, row) => sum + row.total_amount, 0),
      ),
    }))
    .filter((item) => item.data.some((value) => value > 0))
  return { labels: years.map(String), series }
})

const agencyRows = computed(() => agencyKeyRows.value)

// Group outside-budget rows by fund + metric category.
const fundGroups = computed(() => {
  const groups = new Map<string, {
    fundName: string
    metric: FundMetric
    rows: { org_name: string; target_fiscal_year: number; amount: number; notes: string | null; rowKey: string }[]
  }>()
  for (const row of fundsQuery.data.value?.rows ?? []) {
    const key = `${row.fund_name}|${row.metric_category}`
    const group = groups.get(key) ?? {
      fundName: row.fund_name,
      metric: row.metric_category,
      rows: [],
    }
    group.rows.push({
      org_name: row.org_name,
      target_fiscal_year: row.target_fiscal_year,
      amount: row.amount,
      notes: row.notes,
      rowKey: `${row.organization_id}-${row.target_fiscal_year}`,
    })
    groups.set(key, group)
  }
  return [...groups.values()]
})

const strategicNodes = computed(() => strategicQuery.data.value?.nodes ?? [])
const strategicLinks = computed(() => strategicQuery.data.value?.links ?? [])
const hasStrategicData = computed(
  () => strategicNodes.value.length > 0 || strategicLinks.value.length > 0,
)
</script>

<template>
  <div class="space-y-6">
    <PageHeader
      title="ประมาณการรายจ่ายล่วงหน้า (MTEF)"
      :subtitle="`กรอบวงเงินล่วงหน้า เงินนอกงบประมาณ และความเชื่อมโยงยุทธศาสตร์ ปีฐาน พ.ศ. ${selectedYear}`"
    >
      <div class="flex flex-wrap items-center gap-3">
        <Select
          v-model="selectedYear"
          :options="yearOptions"
          option-label="label"
          option-value="value"
          aria-label="เลือกปีฐาน"
          class="w-40"
        />
      </div>
    </PageHeader>

    <OrgHierarchyFilter
      v-if="permissionsLoaded && ((organizations?.length ?? 0) > 0 || orgsLoading)"
      :organizations="organizations ?? []"
      :permissions="permissions"
      :model-value="filterSelection"
      :loading="orgsLoading"
      @update:model-value="updateFilterSelection"
    />

    <Tabs v-model:value="activeTab">
      <TabList>
        <Tab value="overview">ภาพรวม MTEF</Tab>
        <Tab value="funds">เงินนอกงบประมาณ</Tab>
        <Tab value="strategic">ความเชื่อมโยงยุทธศาสตร์</Tab>
      </TabList>

      <TabPanels>
        <!-- ===== ภาพรวม MTEF ===== -->
        <TabPanel value="overview">
          <div class="space-y-4">
            <QueryErrorState
              v-if="summaryQuery.isError.value"
              :error="summaryQuery.error.value"
              :retry="() => summaryQuery.refetch()"
            />

            <div
              v-else-if="summaryQuery.isLoading.value"
              class="h-80 animate-pulse rounded-xl border border-dark-border bg-dark-card"
            />

            <section v-else class="rounded-xl border border-dark-border bg-dark-card p-5 shadow-sm">
              <h2 class="mb-4 text-base font-semibold text-white">
                วงเงินประมาณการตามปีเป้าหมาย
              </h2>
              <GroupedBarChart
                :labels="chart.labels"
                :series="chart.series"
                title="ประมาณการรายจ่ายล่วงหน้าตามประเภทการประมาณการ"
              />
              <table class="sr-only">
                <caption>ประมาณการรายจ่ายล่วงหน้าตามประเภทการประมาณการ (บาท)</caption>
                <thead>
                  <tr>
                    <th scope="col">ปีเป้าหมาย</th>
                    <th v-for="item in chart.series" :key="item.label" scope="col">{{ item.label }} (บาท)</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="(label, i) in chart.labels" :key="label">
                    <th scope="row">{{ label }}</th>
                    <td v-for="item in chart.series" :key="item.label">{{ item.data[i] }}</td>
                  </tr>
                </tbody>
              </table>
            </section>

            <QueryErrorState
              v-if="byAgencyQuery.isError.value"
              :error="byAgencyQuery.error.value"
              :retry="() => byAgencyQuery.refetch()"
            />

            <section
              v-else
              class="rounded-xl border border-dark-border bg-dark-card p-2 shadow-sm"
            >
              <div class="table-scroll">
                <DataTable
                  :value="agencyRows"
                  :loading="byAgencyQuery.isLoading.value"
                  paginator
                  :rows="12"
                  data-key="agencyKey"
                  class="text-sm"
                >
                  <template #empty>
                    <ListEmptyState message="ยังไม่มีข้อมูล MTEF รายหน่วยงานในปีฐานนี้" />
                  </template>
                  <Column field="org_name" header="หน่วยงาน" />
                  <Column field="target_fiscal_year" header="ปีเป้าหมาย" />
                  <Column header="วงเงิน (บาท)" class="text-right">
                    <template #body="{ data }">{{ num.format(data.total_amount) }}</template>
                  </Column>
                </DataTable>
              </div>
            </section>
          </div>
        </TabPanel>

        <!-- ===== เงินนอกงบประมาณ ===== -->
        <TabPanel value="funds">
          <div class="space-y-4">
            <QueryErrorState
              v-if="fundsQuery.isError.value"
              :error="fundsQuery.error.value"
              :retry="() => fundsQuery.refetch()"
            />

            <div
              v-else-if="fundsQuery.isLoading.value"
              class="h-60 animate-pulse rounded-xl border border-dark-border bg-dark-card"
            />

            <div
              v-else-if="fundGroups.length === 0"
              class="flex flex-col items-center justify-center gap-2 rounded-xl border border-dark-border bg-dark-card py-16 text-dark-muted"
            >
              <Inbox aria-hidden="true" class="h-10 w-10" />
              <ListEmptyState message="ยังไม่มีข้อมูลเงินนอกงบประมาณในปีฐานนี้" />
            </div>

            <template v-else>
              <section
                v-for="group in fundGroups"
                :key="`${group.fundName}-${group.metric}`"
                class="rounded-xl border border-dark-border bg-dark-card p-2 shadow-sm"
              >
                <h2 class="px-3 pt-3 text-base font-semibold text-white">
                  {{ group.fundName }} · {{ metricLabel[group.metric] }}
                </h2>
                <div class="table-scroll mt-2">
                  <DataTable
                    :value="group.rows"
                    :rows="10"
                    data-key="rowKey"
                    class="text-sm"
                  >
                    <Column field="org_name" header="หน่วยงาน" />
                    <Column field="target_fiscal_year" header="ปีเป้าหมาย" />
                    <Column header="จำนวนเงิน (บาท)" class="text-right">
                      <template #body="{ data }">{{ num.format(data.amount) }}</template>
                    </Column>
                    <Column header="หมายเหตุ">
                      <template #body="{ data }">{{ data.notes ?? '-' }}</template>
                    </Column>
                  </DataTable>
                </div>
              </section>
            </template>
          </div>
        </TabPanel>

        <!-- ===== ความเชื่อมโยงยุทธศาสตร์ ===== -->
        <TabPanel value="strategic">
          <div class="space-y-4">
            <QueryErrorState
              v-if="strategicQuery.isError.value"
              :error="strategicQuery.error.value"
              :retry="() => strategicQuery.refetch()"
            />

            <div
              v-else-if="strategicQuery.isLoading.value"
              class="h-60 animate-pulse rounded-xl border border-dark-border bg-dark-card"
            />

            <div
              v-else-if="!hasStrategicData"
              class="flex flex-col items-center justify-center gap-2 rounded-xl border border-dark-border bg-dark-card py-16 text-dark-muted"
            >
              <Inbox aria-hidden="true" class="h-10 w-10" />
              <ListEmptyState
                message="ยังไม่มีข้อมูลความเชื่อมโยงยุทธศาสตร์ในปีฐานนี้"
              />
            </div>

            <template v-else>
              <section
                v-if="strategicNodes.length > 0"
                class="rounded-xl border border-dark-border bg-dark-card p-4"
              >
                <h2 class="mb-3 text-base font-semibold text-white">โหนดยุทธศาสตร์</h2>
                <div class="flex flex-wrap gap-2">
                  <div
                    v-for="node in strategicNodes"
                    :key="node.id"
                    class="rounded-lg border border-dark-border bg-dark-bg/60 px-3 py-2 text-sm"
                  >
                    <div class="font-medium text-white">{{ node.code }} — {{ node.name_th }}</div>
                    <Tag :value="nodeTypeLabel[node.node_type]" severity="info" />
                  </div>
                </div>
              </section>

              <section
                v-if="strategicLinks.length > 0"
                class="rounded-xl border border-dark-border bg-dark-card p-2 shadow-sm"
              >
                <div class="table-scroll">
                  <DataTable :value="strategicLinks" :rows="10" data-key="id" class="text-sm">
                    <Column field="plan_name" header="แผนงาน" />
                    <Column field="org_name" header="หน่วยงาน" />
                    <Column header="ยุทธศาสตร์การจัดสรร">
                      <template #body="{ data }">
                        {{ data.allocation_code }} — {{ data.allocation_name }}
                      </template>
                    </Column>
                    <Column header="แผนแม่บท">
                      <template #body="{ data }">
                        {{ data.master_plan_code ? `${data.master_plan_code} — ${data.master_plan_name}` : '-' }}
                      </template>
                    </Column>
                    <Column header="ยุทธศาสตร์ชาติ">
                      <template #body="{ data }">
                        {{ data.national_strategy_code ? `${data.national_strategy_code} — ${data.national_strategy_name}` : '-' }}
                      </template>
                    </Column>
                    <Column header="วงเงิน (บาท)" class="text-right">
                      <template #body="{ data }">{{ num.format(data.allocated_amount) }}</template>
                    </Column>
                  </DataTable>
                </div>
              </section>
            </template>
          </div>
        </TabPanel>
      </TabPanels>
    </Tabs>
  </div>
</template>
