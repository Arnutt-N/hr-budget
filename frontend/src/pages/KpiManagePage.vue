<script setup lang="ts">
import { computed, nextTick, reactive, ref, watch } from 'vue'
import { Plus, ShieldAlert } from '@lucide/vue'
import Button from 'primevue/button'
import Column from 'primevue/column'
import DataTable from 'primevue/datatable'
import Dialog from 'primevue/dialog'
import InputNumber from 'primevue/inputnumber'
import InputText from 'primevue/inputtext'
import Message from 'primevue/message'
import MultiSelect from 'primevue/multiselect'
import Select from 'primevue/select'
import Tabs from 'primevue/tabs'
import TabList from 'primevue/tablist'
import Tab from 'primevue/tab'
import TabPanels from 'primevue/tabpanels'
import TabPanel from 'primevue/tabpanel'
import Textarea from 'primevue/textarea'
import PageHeader from '@/components/PageHeader.vue'
import FormField from '@/components/FormField.vue'
import QueryErrorState from '@/components/QueryErrorState.vue'
import ListEmptyState from '@/components/ListEmptyState.vue'
import { useDeleteConfirm } from '@/composables/useDeleteConfirm'
import { useMyPermissions } from '@/queries/usePermissions'
import { useOrganizationList } from '@/queries/useOrganizations'
import { useSelectedFiscalYear, useFiscalYearOptions } from '@/queries/useFiscalYears'
import {
  useCreateKpiDefinition,
  useCreateKpiTarget,
  useDeleteKpiDefinition,
  useDeleteKpiTarget,
  useKpiDefinitions,
  useKpiSources,
  useKpiTargets,
  useUpdateKpiDefinition,
  useUpdateKpiTarget,
} from '@/queries/useKpi'
import { buildOwnerPayload, fetchKpiTarget, type KpiTargetFilters } from '@/api/kpi'
import type {
  KpiDefinition,
  KpiIndicatorCategory,
  KpiLevel,
  KpiOwnershipRole,
  KpiPeriodType,
  KpiTarget,
} from '@/types/kpi'

const { selected: selectedYear } = useSelectedFiscalYear()
const yearOptions = useFiscalYearOptions()
const { data: permissions } = useMyPermissions()
const canManage = computed(
  () =>
    permissions.value?.is_super_admin === true ||
    (permissions.value?.permissions.includes('kpi.manage') ?? false),
)
// Backend rejects definition create/update/delete for org-scoped kpi.manage
// holders (KpiService requires a full-scope caller), so gate those buttons
// on full scope only.
const canManageDefinitions = computed(
  () =>
    permissions.value?.is_super_admin === true ||
    (permissions.value?.kpi_manage_scope !== undefined
      ? permissions.value.kpi_manage_scope.has_all_orgs
      : permissions.value?.has_all_orgs === true &&
        (permissions.value?.permissions.includes('kpi.manage') ?? false)),
)

const activeTab = ref<'definitions' | 'targets'>('definitions')
const num = new Intl.NumberFormat('th-TH', { minimumFractionDigits: 2, maximumFractionDigits: 2 })

const { data: sources } = useKpiSources()
const { data: organizations } = useOrganizationList()
const sourceOptions = computed(() =>
  (sources.value ?? []).map((s) => ({ label: `${s.code} — ${s.name_th}`, value: s.id })),
)
const orgOptions = computed(() =>
  (organizations.value ?? []).map((o) => ({ label: o.name_th, value: o.id })),
)
function orgName(id: number | null): string {
  if (id === null) return '—'
  return organizations.value?.find((o) => o.id === id)?.name_th ?? `#${id}`
}

/**
 * List endpoint (KpiService::targets) does not attach owners — only the
 * detail/dashboard payloads carry `owners`. Fall back to the legacy single
 * owner when present so multi-owner rows do not render a blank dash.
 */
function targetOwnersText(target: KpiTarget): string {
  if (target.owners && target.owners.length > 0) {
    return target.owners
      .map((owner) => owner.org_name || orgName(owner.organization_id))
      .join(', ')
  }
  return orgName(target.organization_id)
}

const levelOptions: { label: string; value: KpiLevel }[] = [
  { label: 'เป้าหมายกระทรวง', value: 'ministry_goal' },
  { label: 'เป้าหมายหน่วยงาน', value: 'agency_goal' },
  { label: 'ผลผลิต/โครงการ', value: 'output_project' },
  { label: 'กิจกรรม', value: 'activity' },
]
const categoryOptions: { label: string; value: KpiIndicatorCategory }[] = [
  { label: 'เชิงปริมาณ', value: 'quantity' },
  { label: 'เชิงคุณภาพ', value: 'quality' },
]
const metricLabels: Record<string, string> = {
  disbursement_pct: 'ร้อยละการเบิกจ่าย',
  approval_count: 'จำนวนคำขอที่อนุมัติ',
  processing_time: 'เวลาดำเนินการ',
  project_count: 'จำนวนผลผลิต/โครงการ',
  activity_completed: 'จำนวนกิจกรรมที่เสร็จสิ้น',
  percentage: 'ร้อยละ',
  amount: 'จำนวนเงิน',
  count: 'จำนวน',
  days: 'จำนวนวัน',
  ratio: 'สัดส่วน',
  custom: 'กำหนดเอง',
}
const metricOptions = Object.keys(metricLabels).map((value) => ({
  label: metricLabels[value],
  value,
}))
const periodOptions: { label: string; value: KpiPeriodType }[] = [
  { label: 'รายปี', value: 'yearly' },
  { label: 'รายไตรมาส', value: 'quarterly' },
  { label: 'รายเดือน', value: 'monthly' },
  { label: 'รายสัปดาห์', value: 'weekly' },
]
const quarterOptions = [1, 2, 3, 4].map((value) => ({ label: `ไตรมาส ${value}`, value }))
const monthOptions = Array.from({ length: 12 }, (_, index) => ({ label: `เดือน ${index + 1}`, value: index + 1 }))
const weekOptions = Array.from({ length: 52 }, (_, index) => ({ label: `สัปดาห์ ${index + 1}`, value: index + 1 }))
const ownershipOptions: { label: string; value: KpiOwnershipRole }[] = [
  { label: 'หน่วยงานหลัก', value: 'lead' },
  { label: 'หน่วยงานร่วม', value: 'co_owner' },
]

const definitionLevel = ref<KpiLevel | null>(null)
const { data: definitions, isLoading: defLoading, error: defErrorValue, refetch: refetchDefs } =
  useKpiDefinitions(selectedYear, definitionLevel)
const createDefinition = useCreateKpiDefinition()
const updateDefinition = useUpdateKpiDefinition()
const deleteDefinition = useDeleteKpiDefinition()
const confirmDelete = useDeleteConfirm()

const defDialog = ref(false)
const defEditingId = ref<number | null>(null)
const defSaving = computed(() => createDefinition.isPending.value || updateDefinition.isPending.value)
const defError = ref('')
const defListError = ref('')
const defForm = reactive({
  kpi_source_id: null as number | null,
  code: '',
  name_th: '',
  name_en: '',
  description: '',
  metric_type: 'percentage',
  unit: '%',
  kpi_level: 'activity' as KpiLevel,
  indicator_category: 'quantity' as KpiIndicatorCategory,
  service_goal_text: '',
  fiscal_year: 0,
  is_active: true,
})

function openDefinitionCreate(): void {
  defEditingId.value = null
  defError.value = ''
  Object.assign(defForm, {
    kpi_source_id: sources.value?.[0]?.id ?? null,
    code: '',
    name_th: '',
    name_en: '',
    description: '',
    metric_type: 'percentage',
    unit: '%',
    kpi_level: 'activity',
    indicator_category: 'quantity',
    service_goal_text: '',
    fiscal_year: selectedYear.value,
    is_active: true,
  })
  defDialog.value = true
}

function openDefinitionEdit(definition: KpiDefinition): void {
  defEditingId.value = definition.id
  defError.value = ''
  Object.assign(defForm, {
    kpi_source_id: definition.kpi_source_id,
    code: definition.code,
    name_th: definition.name_th,
    name_en: definition.name_en ?? '',
    description: definition.description ?? '',
    metric_type: definition.metric_type,
    unit: definition.unit ?? '',
    kpi_level: definition.kpi_level,
    indicator_category: definition.indicator_category,
    service_goal_text: definition.service_goal_text ?? '',
    fiscal_year: definition.fiscal_year,
    is_active: definition.is_active === 1,
  })
  defDialog.value = true
}

async function saveDefinition(): Promise<void> {
  defError.value = ''
  if (defForm.kpi_source_id === null || defForm.code.trim() === '' || defForm.name_th.trim() === '') {
    defError.value = 'กรุณาระบุแหล่งข้อมูล รหัส และชื่อตัวชี้วัด'
    return
  }
  const payload = {
    kpi_source_id: defForm.kpi_source_id,
    code: defForm.code.trim(),
    name_th: defForm.name_th.trim(),
    name_en: defForm.name_en.trim() || null,
    description: defForm.description.trim() || null,
    metric_type: defForm.metric_type,
    unit: defForm.unit.trim() || null,
    kpi_level: defForm.kpi_level,
    indicator_category: defForm.indicator_category,
    service_goal_text: defForm.service_goal_text.trim() || null,
    fiscal_year: defForm.fiscal_year,
    is_active: defForm.is_active,
  }
  try {
    if (defEditingId.value === null) await createDefinition.mutateAsync(payload)
    else await updateDefinition.mutateAsync({ id: defEditingId.value, payload })
    defDialog.value = false
  } catch (error) {
    defError.value = error instanceof Error ? error.message : 'บันทึกนิยามไม่สำเร็จ'
  }
}

function removeDefinition(definition: KpiDefinition): void {
  confirmDelete({
    message: `ลบนิยาม ${definition.code} — ${definition.name_th}?`,
    accept: async () => {
      try {
        await deleteDefinition.mutateAsync(definition.id)
      } catch (error) {
        toastError(error, 'ลบนิยามไม่สำเร็จ')
      }
    },
  })
}

const targetFilters = computed<KpiTargetFilters>(() => ({
  fiscalYear: selectedYear.value,
}))
const { data: targets, isLoading: targetLoading, error: targetErrorValue, refetch: refetchTargets } =
  useKpiTargets(targetFilters)
const createTarget = useCreateKpiTarget()
const updateTarget = useUpdateKpiTarget()
const deleteTarget = useDeleteKpiTarget()

const targetDialog = ref(false)
const targetEditingId = ref<number | null>(null)
const targetSaving = computed(() => createTarget.isPending.value || updateTarget.isPending.value)
const targetError = ref('')
const targetListError = ref('')
const targetForm = reactive({
  kpi_definition_id: null as number | null,
  fiscal_year: 0,
  period_type: 'yearly' as KpiPeriodType,
  period_value: null as number | null,
  period_start_date: '',
  period_end_date: '',
  target_value: null as number | null,
  threshold_warning: null as number | null,
  threshold_critical: null as number | null,
  plan_id: null as number | null,
  project_id: null as number | null,
  activity_id: null as number | null,
  notes: '',
  is_active: true,
})
interface OwnerRow {
  organization_id: number
  ownership_role: KpiOwnershipRole
  sub_target_value: string
  sub_target_note: string
}
const ownerRows = ref<OwnerRow[]>([])
const selectedOrgIds = ref<number[]>([])

const definitionOptions = computed(() =>
  (definitions.value ?? []).map((d) => ({ label: `${d.code} — ${d.name_th}`, value: d.id })),
)
const periodValueOptions = computed(() => {
  if (targetForm.period_type === 'quarterly') return quarterOptions
  if (targetForm.period_type === 'monthly') return monthOptions
  if (targetForm.period_type === 'weekly') return weekOptions
  return []
})

const hydratingTarget = ref(false)
watch(
  () => targetForm.period_type,
  () => {
    if (!hydratingTarget.value) {
      targetForm.period_value = null
    }
  },
)

function syncOwnerRows(): void {
  const existing = new Map(ownerRows.value.map((row) => [row.organization_id, row]))
  ownerRows.value = selectedOrgIds.value.map(
    (id) =>
      existing.get(id) ?? {
        organization_id: id,
        ownership_role: 'co_owner' as KpiOwnershipRole,
        sub_target_value: '',
        sub_target_note: '',
      },
  )
}

function openTargetCreate(): void {
  targetEditingId.value = null
  targetError.value = ''
  Object.assign(targetForm, {
    kpi_definition_id: definitions.value?.[0]?.id ?? null,
    fiscal_year: selectedYear.value,
    period_type: 'yearly',
    period_value: null,
    period_start_date: '',
    period_end_date: '',
    target_value: null,
    threshold_warning: null,
    threshold_critical: null,
    plan_id: null,
    project_id: null,
    activity_id: null,
    notes: '',
    is_active: true,
  })
  ownerRows.value = []
  selectedOrgIds.value = []
  targetDialog.value = true
  void nextTick(() => {
    hydratingTarget.value = false
  })
}

function openTargetEdit(target: KpiTarget): void {
  targetEditingId.value = target.id
  targetError.value = ''
  hydratingTarget.value = true
  Object.assign(targetForm, {
    kpi_definition_id: target.kpi_definition_id,
    fiscal_year: target.fiscal_year,
    period_type: target.period_type,
    period_value: target.period_value,
    period_start_date: target.period_start_date ?? '',
    period_end_date: target.period_end_date ?? '',
    target_value: target.target_value,
    threshold_warning: target.threshold_warning,
    threshold_critical: target.threshold_critical,
    plan_id: target.plan_id,
    project_id: target.project_id,
    activity_id: target.activity_id,
    notes: target.notes ?? '',
    is_active: target.is_active === 1,
  })
  ownerRows.value = (target.owners ?? []).map((owner) => ({
    organization_id: owner.organization_id,
    ownership_role: owner.ownership_role,
    sub_target_value: owner.sub_target_value === null ? '' : String(owner.sub_target_value),
    sub_target_note: owner.sub_target_note ?? '',
  }))
  selectedOrgIds.value = ownerRows.value.map((row) => row.organization_id)
  targetDialog.value = true
  void nextTick(() => {
    hydratingTarget.value = false
  })
}

/** List rows omit owners; fetch the detail before opening the edit dialog. */
async function editTarget(target: KpiTarget): Promise<void> {
  targetListError.value = ''
  try {
    const res = await fetchKpiTarget(target.id)
    openTargetEdit(res.data ?? target)
  } catch (error) {
    targetListError.value = error instanceof Error ? error.message : 'โหลดรายละเอียดเป้าหมายไม่สำเร็จ'
  }
}

function validateTarget(): string {
  if (targetForm.kpi_definition_id === null) return 'กรุณาเลือกตัวชี้วัด'
  if (targetForm.target_value === null || targetForm.target_value < 0) return 'กรุณาระบุค่าเป้าหมาย'
  if (targetForm.period_type === 'quarterly' && targetForm.period_value === null) return 'กรุณาเลือกไตรมาส'
  if (targetForm.period_type === 'monthly' && targetForm.period_value === null) return 'กรุณาเลือกเดือน'
  if (
    targetForm.period_type === 'weekly' &&
    (targetForm.period_value === null || targetForm.period_value < 1 || targetForm.period_value > 52)
  ) {
    return 'กรุณาเลือกสัปดาห์ (1 ถึง 52)'
  }
  if (targetForm.period_type === 'weekly' && (targetForm.period_start_date === '' || targetForm.period_end_date === '')) {
    return 'กรุณาระบุช่วงวันที่สำหรับเป้าหมายรายสัปดาห์'
  }
  if (ownerRows.value.length === 0) return 'กรุณาเลือกหน่วยงานผู้รับผิดชอบอย่างน้อย 1 หน่วยงาน'
  return ''
}

async function saveTarget(): Promise<void> {
  targetError.value = validateTarget()
  if (targetError.value !== '') return

  const value = targetForm.target_value as number
  const payload = {
    kpi_definition_id: targetForm.kpi_definition_id as number,
    fiscal_year: targetForm.fiscal_year,
    target_value: String(value),
    period_type: targetForm.period_type,
    period_value: targetForm.period_type === 'yearly' ? null : targetForm.period_value,
    period_start_date: targetForm.period_type === 'weekly' ? targetForm.period_start_date : null,
    period_end_date: targetForm.period_type === 'weekly' ? targetForm.period_end_date : null,
    threshold_warning: targetForm.threshold_warning === null ? null : String(targetForm.threshold_warning),
    threshold_critical: targetForm.threshold_critical === null ? null : String(targetForm.threshold_critical),
    plan_id: targetForm.plan_id,
    project_id: targetForm.project_id,
    activity_id: targetForm.activity_id,
    notes: targetForm.notes.trim() || null,
    is_active: targetForm.is_active,
    organization_ids: buildOwnerPayload(ownerRows.value),
  }
  try {
    if (targetEditingId.value === null) await createTarget.mutateAsync(payload)
    else await updateTarget.mutateAsync({ id: targetEditingId.value, payload })
    targetDialog.value = false
  } catch (error) {
    targetError.value = error instanceof Error ? error.message : 'บันทึกเป้าหมายไม่สำเร็จ'
  }
}

function removeTarget(target: KpiTarget): void {
  confirmDelete({
    message: `ลบเป้าหมาย ${target.kpi_code} ปีงบ ${target.fiscal_year}?`,
    accept: async () => {
      try {
        await deleteTarget.mutateAsync(target.id)
      } catch (error) {
        toastError(error, 'ลบเป้าหมายไม่สำเร็จ')
      }
    },
  })
}

function toastError(error: unknown, fallback: string): void {
  const message = error instanceof Error ? error.message : fallback
  if (activeTab.value === 'definitions') defListError.value = message
  else targetListError.value = message
}
</script>

<template>
  <div class="space-y-6">
    <PageHeader title="จัดการตัวชี้วัด (KPI)" subtitle="นิยามตัวชี้วัด เป้าหมาย และหน่วยงานผู้รับผิดชอบ">
      <Select
        v-model="selectedYear"
        :options="yearOptions"
        option-label="label"
        option-value="value"
        aria-label="เลือกปีงบประมาณ"
        class="w-40"
      />
    </PageHeader>

    <div
      v-if="!canManage"
      class="flex items-center gap-2 rounded-xl border border-amber-800 bg-amber-950/40 px-4 py-3 text-sm text-amber-300"
      role="status"
    >
      <ShieldAlert aria-hidden="true" class="h-4 w-4" />
      <span>คุณไม่มีสิทธิ์จัดการตัวชี้วัด (ต้องมีสิทธิ์ kpi.manage)</span>
    </div>

    <Tabs v-else v-model:value="activeTab">
      <TabList>
        <Tab value="definitions">นิยามตัวชี้วัด</Tab>
        <Tab value="targets">เป้าหมาย</Tab>
      </TabList>

      <TabPanels>
        <!-- ===== Definitions ===== -->
        <TabPanel value="definitions">
          <div class="space-y-4">
            <div class="flex flex-wrap items-end justify-between gap-3">
              <div class="flex items-end gap-3">
                <FormField id="definition-level" label="ระดับตัวชี้วัด">
                  <Select
                    v-model="definitionLevel"
                    :options="levelOptions"
                    option-label="label"
                    option-value="value"
                    placeholder="ทุกระดับ"
                    show-clear
                    class="w-52"
                  />
                </FormField>
              </div>
              <Button v-if="canManageDefinitions" label="เพิ่มนิยาม" @click="openDefinitionCreate">
                <template #icon><Plus aria-hidden="true" class="h-4 w-4" /></template>
              </Button>
            </div>

            <QueryErrorState v-if="defListError" :error="new Error(defListError)" :retry="() => { defListError = ''; return refetchDefs() }" />
            <QueryErrorState v-if="defErrorValue" :error="defErrorValue" :retry="() => refetchDefs()" />

            <div v-if="defLoading" class="h-40 animate-pulse rounded-xl border border-dark-border bg-dark-card" />
            <ListEmptyState v-else-if="(definitions ?? []).length === 0" message="ยังไม่มีนิยามตัวชี้วัดในปีงบนี้" />
            <DataTable v-else :value="definitions ?? []" data-key="id" class="text-sm">
              <Column field="code" header="รหัส" />
              <Column field="name_th" header="ชื่อตัวชี้วัด" />
              <Column header="แหล่งข้อมูล">
                <template #body="{ data }">{{ data.source_name }}</template>
              </Column>
              <Column header="ระดับ">
                <template #body="{ data }">{{ levelOptions.find((o) => o.value === data.kpi_level)?.label ?? data.kpi_level }}</template>
              </Column>
              <Column header="ประเภท">
                <template #body="{ data }">{{ categoryOptions.find((o) => o.value === data.indicator_category)?.label ?? data.indicator_category }}</template>
              </Column>
              <Column field="unit" header="หน่วย" />
              <Column field="fiscal_year" header="ปีงบ" />
              <Column header="">
                <template #body="{ data }">
                  <div v-if="canManageDefinitions" class="flex justify-end gap-2">
                    <Button label="แก้ไข" text size="small" @click="openDefinitionEdit(data)" />
                    <Button label="ลบ" text severity="danger" size="small" @click="removeDefinition(data)" />
                  </div>
                </template>
              </Column>
            </DataTable>
          </div>
        </TabPanel>

        <!-- ===== Targets ===== -->
        <TabPanel value="targets">
          <div class="space-y-4">
            <div class="flex justify-end">
              <Button label="เพิ่มเป้าหมาย" @click="openTargetCreate">
                <template #icon><Plus aria-hidden="true" class="h-4 w-4" /></template>
              </Button>
            </div>

            <QueryErrorState v-if="targetListError" :error="new Error(targetListError)" :retry="() => { targetListError = ''; return refetchTargets() }" />
            <QueryErrorState v-if="targetErrorValue" :error="targetErrorValue" :retry="() => refetchTargets()" />

            <div v-if="targetLoading" class="h-40 animate-pulse rounded-xl border border-dark-border bg-dark-card" />
            <ListEmptyState v-else-if="(targets ?? []).length === 0" message="ยังไม่มีเป้าหมาย KPI ในปีงบนี้" />
            <DataTable v-else :value="targets ?? []" data-key="id" class="text-sm">
              <Column header="ตัวชี้วัด">
                <template #body="{ data }">
                  <div class="font-medium text-white">{{ data.kpi_name_th }}</div>
                  <div class="text-xs text-dark-muted">{{ data.kpi_code }}</div>
                </template>
              </Column>
              <Column field="fiscal_year" header="ปีงบ" />
              <Column header="งวด">
                <template #body="{ data }">
                  {{ periodOptions.find((o) => o.value === data.period_type)?.label ?? data.period_type }}
                  <span v-if="data.period_value !== null"> {{ data.period_value }}</span>
                </template>
              </Column>
              <Column header="เป้าหมาย" class="text-right">
                <template #body="{ data }">{{ num.format(data.target_value) }} {{ data.unit }}</template>
              </Column>
              <Column header="หน่วยงาน">
                <template #body="{ data }">{{ targetOwnersText(data) }}</template>
              </Column>
              <Column header="">
                <template #body="{ data }">
                  <div class="flex justify-end gap-2">
                    <Button label="แก้ไข" text size="small" @click="editTarget(data)" />
                    <Button label="ลบ" text severity="danger" size="small" @click="removeTarget(data)" />
                  </div>
                </template>
              </Column>
            </DataTable>
          </div>
        </TabPanel>
      </TabPanels>
    </Tabs>

    <!-- ===== Definition dialog ===== -->
    <Dialog v-model:visible="defDialog" :header="defEditingId === null ? 'เพิ่มนิยามตัวชี้วัด' : 'แก้ไขนิยามตัวชี้วัด'" modal class="w-full max-w-2xl">
      <div class="space-y-3">
        <Message v-if="defError" severity="error" :closable="false">{{ defError }}</Message>
        <FormField id="def-source" label="แหล่งข้อมูล" labelled-by>
          <Select aria-labelledby="def-source-label" v-model="defForm.kpi_source_id" :options="sourceOptions" option-label="label" option-value="value" />
        </FormField>
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
          <FormField id="def-code" label="รหัส">
            <InputText id="def-code" v-model="defForm.code" maxlength="50" />
          </FormField>
          <FormField id="def-year" label="ปีงบประมาณ">
            <InputNumber input-id="def-year" v-model="defForm.fiscal_year" :use-grouping="false" :min="2500" :max="2600" />
          </FormField>
        </div>
        <FormField id="def-name" label="ชื่อตัวชี้วัด">
          <InputText id="def-name" v-model="defForm.name_th" maxlength="500" />
        </FormField>
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
          <FormField id="def-level" label="ระดับตัวชี้วัด" labelled-by>
            <Select aria-labelledby="def-level-label" v-model="defForm.kpi_level" :options="levelOptions" option-label="label" option-value="value" />
          </FormField>
          <FormField id="def-category" label="ประเภทตัวชี้วัด" labelled-by>
            <Select aria-labelledby="def-category-label" v-model="defForm.indicator_category" :options="categoryOptions" option-label="label" option-value="value" />
          </FormField>
        </div>
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
          <FormField id="def-metric" label="ประเภทค่า" labelled-by>
            <Select aria-labelledby="def-metric-label" v-model="defForm.metric_type" :options="metricOptions" option-label="label" option-value="value" />
          </FormField>
          <FormField id="def-unit" label="หน่วยนับ">
            <InputText id="def-unit" v-model="defForm.unit" maxlength="50" />
          </FormField>
        </div>
        <FormField id="def-goal" label="กลุ่มเป้าหมายการให้บริการ">
          <Textarea id="def-goal" v-model="defForm.service_goal_text" rows="2" maxlength="500" />
        </FormField>
        <FormField id="def-description" label="คำอธิบาย">
          <Textarea id="def-description" v-model="defForm.description" rows="2" />
        </FormField>
      </div>
      <template #footer>
        <div class="flex justify-end gap-2">
          <Button label="ยกเลิก" text @click="defDialog = false" />
          <Button label="บันทึก" :loading="defSaving" @click="saveDefinition" />
        </div>
      </template>
    </Dialog>

    <!-- ===== Target dialog ===== -->
    <Dialog v-model:visible="targetDialog" :header="targetEditingId === null ? 'เพิ่มเป้าหมาย KPI' : 'แก้ไขเป้าหมาย KPI'" modal class="w-full max-w-3xl">
      <div class="space-y-3">
        <Message v-if="targetError" severity="error" :closable="false">{{ targetError }}</Message>
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
          <FormField id="target-definition" label="ตัวชี้วัด" labelled-by>
            <Select aria-labelledby="target-definition-label" v-model="targetForm.kpi_definition_id" :options="definitionOptions" option-label="label" option-value="value" filter />
          </FormField>
          <FormField id="target-year" label="ปีงบประมาณ">
            <InputNumber input-id="target-year" v-model="targetForm.fiscal_year" :use-grouping="false" :min="2500" :max="2600" />
          </FormField>
        </div>
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
          <FormField id="target-period" label="ประเภทงวด" labelled-by>
            <Select aria-labelledby="target-period-label" v-model="targetForm.period_type" :options="periodOptions" option-label="label" option-value="value" />
          </FormField>
          <FormField v-if="periodValueOptions.length > 0" id="target-period-value" label="งวด" labelled-by>
            <Select aria-labelledby="target-period-value-label" v-model="targetForm.period_value" :options="periodValueOptions" option-label="label" option-value="value" />
          </FormField>
          <FormField id="target-value" label="ค่าเป้าหมาย">
            <InputNumber input-id="target-value" v-model="targetForm.target_value" :min="0" :min-fraction-digits="0" :max-fraction-digits="2" />
          </FormField>
        </div>
        <div v-if="targetForm.period_type === 'weekly'" class="grid grid-cols-1 gap-3 sm:grid-cols-2">
          <FormField id="target-start" label="วันที่เริ่มต้น">
            <InputText id="target-start" v-model="targetForm.period_start_date" placeholder="YYYY-MM-DD" />
          </FormField>
          <FormField id="target-end" label="วันที่สิ้นสุด">
            <InputText id="target-end" v-model="targetForm.period_end_date" placeholder="YYYY-MM-DD" />
          </FormField>
        </div>
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
          <FormField id="target-warning" label="ขีดเตือน">
            <InputNumber input-id="target-warning" v-model="targetForm.threshold_warning" :min="0" :max-fraction-digits="2" />
          </FormField>
          <FormField id="target-critical" label="ขีดวิกฤต">
            <InputNumber input-id="target-critical" v-model="targetForm.threshold_critical" :min="0" :max-fraction-digits="2" />
          </FormField>
        </div>
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
          <FormField id="target-plan" label="รหัสแผนงาน (ถ้ามี)">
            <InputNumber input-id="target-plan" v-model="targetForm.plan_id" :use-grouping="false" :min="1" />
          </FormField>
          <FormField id="target-project" label="รหัสโครงการ (ถ้ามี)">
            <InputNumber input-id="target-project" v-model="targetForm.project_id" :use-grouping="false" :min="1" />
          </FormField>
          <FormField id="target-activity" label="รหัสกิจกรรม (ถ้ามี)">
            <InputNumber input-id="target-activity" v-model="targetForm.activity_id" :use-grouping="false" :min="1" />
          </FormField>
        </div>
        <FormField id="target-notes" label="หมายเหตุ">
          <Textarea id="target-notes" v-model="targetForm.notes" rows="2" />
        </FormField>

        <FormField id="target-orgs" label="หน่วยงานผู้รับผิดชอบ" labelled-by>
          <MultiSelect
            aria-labelledby="target-orgs-label"
            v-model="selectedOrgIds"
            :options="orgOptions"
            option-label="label"
            option-value="value"
            filter
            display="chip"
            placeholder="เลือกหน่วยงาน"
            @change="syncOwnerRows"
          />
        </FormField>
        <div v-if="ownerRows.length > 0" class="space-y-2 rounded-lg border border-dark-border bg-dark-bg p-3">
          <div v-for="row in ownerRows" :key="row.organization_id" class="grid grid-cols-1 items-end gap-2 sm:grid-cols-4">
            <span class="text-sm text-white">{{ orgName(row.organization_id) }}</span>
            <Select v-model="row.ownership_role" :options="ownershipOptions" option-label="label" option-value="value" aria-label="บทบาทความรับผิดชอบ" />
            <InputText v-model="row.sub_target_value" placeholder="เป้าหมายย่อย (ถ้ามี)" aria-label="เป้าหมายย่อย" />
            <InputText v-model="row.sub_target_note" placeholder="หมายเหตุ (ถ้ามี)" aria-label="หมายเหตุเป้าหมายย่อย" />
          </div>
        </div>
      </div>
      <template #footer>
        <div class="flex justify-end gap-2">
          <Button label="ยกเลิก" text @click="targetDialog = false" />
          <Button label="บันทึก" :loading="targetSaving" @click="saveTarget" />
        </div>
      </template>
    </Dialog>
  </div>
</template>
