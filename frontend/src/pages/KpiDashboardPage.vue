<script setup lang="ts">
import { computed, ref } from 'vue'
import { Gauge } from '@lucide/vue'
import Select from 'primevue/select'
import Tabs from 'primevue/tabs'
import TabList from 'primevue/tablist'
import Tab from 'primevue/tab'
import DataTable from 'primevue/datatable'
import Column from 'primevue/column'
import Tag from 'primevue/tag'
import Button from 'primevue/button'
import QueryErrorState from '@/components/QueryErrorState.vue'
import ListEmptyState from '@/components/ListEmptyState.vue'
import KpiActualEntryModal from '@/components/KpiActualEntryModal.vue'
import { useSelectedFiscalYearReady, useFiscalYearOptions } from '@/queries/useFiscalYears'
import { useKpiDashboard } from '@/queries/useKpi'
import { useMyPermissions } from '@/queries/usePermissions'
import { numberFormats } from '@/lib/format'
import { formatThaiDate } from '@/lib/date'
import type { KpiDashboardRow, KpiLevel, KpiStatus } from '@/types/kpi'

const { selected: selectedYear, year: readyYear } = useSelectedFiscalYearReady()
const yearOptions = useFiscalYearOptions()
const kpiLevel = ref<KpiLevel>('agency_goal')
const quarter = ref<number | null>(null)

const dashboardQuery = useKpiDashboard(readyYear, kpiLevel, quarter)
const permissionsQuery = useMyPermissions()

const quarterOptions = [
  { label: 'ทั้งปี', value: null },
  { label: 'ไตรมาส 1', value: 1 },
  { label: 'ไตรมาส 2', value: 2 },
  { label: 'ไตรมาส 3', value: 3 },
  { label: 'ไตรมาส 4', value: 4 },
]

const { bahtPlain: num } = numberFormats

const dashboard = computed(() => dashboardQuery.data.value)
const rows = computed<KpiDashboardRow[]>(() => dashboard.value?.rows ?? [])

const canRecordActual = computed(() => {
  const permissions = permissionsQuery.data.value
  return (
    !!permissions
    && (permissions.is_super_admin || permissions.permissions.includes('kpi.record_actual'))
  )
})

const summaryChips = computed(() => {
  const s = dashboard.value?.summary
  if (!s) return []
  return [
    { label: 'บรรลุเป้าหมาย', value: s.on_track, chipClass: 'bg-emerald-500/15 text-emerald-400' },
    { label: 'เกินเป้า', value: s.exceeded, chipClass: 'bg-sky-500/15 text-sky-400' },
    { label: 'เฝ้าระวัง', value: s.warning, chipClass: 'bg-amber-500/15 text-amber-400' },
    { label: 'วิกฤต', value: s.critical, chipClass: 'bg-rose-500/15 text-rose-400' },
    { label: 'รอผล', value: s.pending, chipClass: 'bg-slate-500/15 text-slate-300' },
  ]
})

const STATUS: Record<KpiStatus, { label: string; severity: 'success' | 'info' | 'warn' | 'danger' | 'secondary' }> = {
  achieved: { label: 'บรรลุเป้า', severity: 'success' },
  exceeded: { label: 'เกินเป้า', severity: 'info' },
  warning: { label: 'เฝ้าระวัง', severity: 'warn' },
  critical: { label: 'วิกฤต', severity: 'danger' },
  pending: { label: 'รอผล', severity: 'secondary' },
}

function statusMeta(status: KpiStatus) {
  return STATUS[status] ?? STATUS.pending
}

const isSnapshot = computed(() => dashboard.value?.data_source === 'snapshot')
const asOfDate = computed(() => dashboard.value?.as_of_date ?? null)

const entryVisible = ref(false)
const entryTarget = ref<KpiDashboardRow | null>(null)

function openEntry(target: KpiDashboardRow): void {
  entryTarget.value = target
  entryVisible.value = true
}
</script>

<template>
  <div class="space-y-6">
    <header class="flex flex-wrap items-end justify-between gap-4">
      <div>
        <h1 class="flex items-center gap-2 text-2xl font-bold text-white">
          <Gauge aria-hidden="true" class="h-6 w-6 text-primary-400" />
          ตัวชี้วัดและผลสัมฤทธิ์ (KPI)
        </h1>
        <p class="mt-1 text-sm text-dark-muted">
          เป้าหมายเทียบผลการดำเนินงานจริง ประจำปีงบ พ.ศ. {{ selectedYear }}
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
          v-model="quarter"
          :options="quarterOptions"
          option-label="label"
          option-value="value"
          aria-label="เลือกไตรมาส"
          class="w-36"
        />
      </div>
    </header>

    <Tabs :value="kpiLevel" @update:value="(value: string | number) => (kpiLevel = value as KpiLevel)">
      <TabList>
        <Tab value="ministry_goal">เป้าหมายกระทรวง</Tab>
        <Tab value="agency_goal">เป้าหมายหน่วยงาน</Tab>
        <Tab value="output_project">ผลผลิต/โครงการ</Tab>
        <Tab value="activity">กิจกรรม</Tab>
      </TabList>
    </Tabs>

    <!-- Data source badge -->
    <div v-if="dashboard" class="flex flex-wrap items-center gap-2 text-sm">
      <span
        v-if="isSnapshot && asOfDate"
        class="rounded-full border border-sky-800 bg-sky-950/50 px-3 py-1 text-xs font-medium text-sky-300"
      >
        ข้อมูลสะสม ณ วันที่ {{ formatThaiDate(asOfDate) }} (รายงานสะสม)
      </span>
      <span v-if="!isSnapshot" class="text-dark-muted">ยังไม่มีผลเบิกจ่ายสะสมในปีงบนี้</span>
    </div>

    <!-- Summary counters -->
    <div v-if="summaryChips.length" class="grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-5">
      <div
        v-for="chip in summaryChips"
        :key="chip.label"
        class="rounded-xl border border-dark-border bg-dark-card px-4 py-3"
      >
        <p class="text-xs text-dark-muted">{{ chip.label }}</p>
        <p class="mt-1 inline-flex items-center rounded-full px-2.5 py-0.5 text-lg font-bold" :class="chip.chipClass">
          {{ chip.value }}
        </p>
      </div>
    </div>

    <QueryErrorState
      v-if="dashboardQuery.isError.value"
      :error="dashboardQuery.error.value"
      :retry="() => dashboardQuery.refetch()"
    />

    <section class="rounded-xl border border-dark-border bg-dark-card p-2 shadow-sm">
      <div class="table-scroll">
        <DataTable
          :value="rows"
          :loading="dashboardQuery.isLoading.value"
          data-key="id"
          class="text-sm"
        >
          <template #empty><ListEmptyState message="ยังไม่มีตัวชี้วัดในปีงบและไตรมาสที่เลือก" /></template>

          <Column header="ตัวชี้วัด" style="min-width: 18rem">
            <template #body="{ data }">
              <div class="font-medium text-white">{{ data.kpi_name_th }}</div>
              <div class="text-xs text-dark-muted">{{ data.kpi_code }}</div>
            </template>
          </Column>
          <Column header="หน่วยนับ">
            <template #body="{ data }">{{ data.unit || '-' }}</template>
          </Column>
          <Column header="ค่าเป้าหมาย" class="text-right">
            <template #body="{ data }">{{ num.format(data.target_value) }}</template>
          </Column>
          <Column header="ผลจริงล่าสุด" class="text-right">
            <template #body="{ data }">
              {{ data.latest_actual ? num.format(data.latest_actual.actual_value) : '–' }}
            </template>
          </Column>
          <Column header="ความสำเร็จ %" class="text-right">
            <template #body="{ data }">
              {{ data.achievement_rate == null ? '–' : `${data.achievement_rate}%` }}
            </template>
          </Column>
          <Column header="ผลต่าง" class="text-right">
            <template #body="{ data }">
              {{ data.variance == null ? '–' : num.format(data.variance) }}
            </template>
          </Column>
          <Column header="สถานะ">
            <template #body="{ data }">
              <Tag :value="statusMeta(data.status).label" :severity="statusMeta(data.status).severity" />
            </template>
          </Column>
          <Column header="ผู้รับผิดชอบ" style="min-width: 12rem">
            <template #body="{ data }">
              <div class="flex flex-wrap gap-1">
                <Tag
                  v-for="owner in data.owners"
                  :key="owner.organization_id"
                  :value="owner.org_name"
                  severity="secondary"
                  :class="{ 'font-bold': owner.ownership_role === 'lead' }"
                />
                <span v-if="!data.owners.length" class="text-xs text-dark-muted">ไม่ระบุ</span>
              </div>
            </template>
          </Column>
          <Column header="% เบิกจ่ายงบประมาณ" class="text-right">
            <template #body="{ data }">
              {{ data.budget_execution_pct == null ? '–' : `${data.budget_execution_pct}%` }}
            </template>
          </Column>
          <Column v-if="canRecordActual" header="จัดการ" class="text-right">
            <template #body="{ data }">
              <Button label="บันทึกผลจริง" size="small" text @click="openEntry(data)" />
            </template>
          </Column>
        </DataTable>
      </div>
    </section>

    <KpiActualEntryModal v-model:visible="entryVisible" :target="entryTarget" />
  </div>
</template>
