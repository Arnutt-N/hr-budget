<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue'
import { Inbox, Plus } from '@lucide/vue'
import Button from 'primevue/button'
import Column from 'primevue/column'
import DataTable from 'primevue/datatable'
import Dialog from 'primevue/dialog'
import InputNumber from 'primevue/inputnumber'
import InputText from 'primevue/inputtext'
import Select from 'primevue/select'
import SelectButton from 'primevue/selectbutton'
import Tag from 'primevue/tag'
import Textarea from 'primevue/textarea'
import { useToast } from 'primevue/usetoast'
import PageHeader from '@/components/PageHeader.vue'
import FormField from '@/components/FormField.vue'
import QueryErrorState from '@/components/QueryErrorState.vue'
import ListEmptyState from '@/components/ListEmptyState.vue'
import CommitmentSchedulesTimeline from '@/components/CommitmentSchedulesTimeline.vue'
import { numberFormats } from '@/lib/format'
import { queryClient } from '@/lib/queryClient'
import { useDeleteConfirm } from '@/composables/useDeleteConfirm'
import { useSelectedFiscalYear, useFiscalYearOptions } from '@/queries/useFiscalYears'
import { useOrganizationList } from '@/queries/useOrganizations'
import { usePlanList } from '@/queries/usePlans'
import { useMyPermissions } from '@/queries/usePermissions'
import {
  commitmentQueryOptions,
  useCommitmentSummary,
  useCommitments,
  useCreateCommitment,
  useDeleteCommitment,
  useUpdateCommitment,
} from '@/queries/useBudgetDocuments'
import type {
  BudgetSource,
  Commitment,
  CommitmentFilters,
  CommitmentPayload,
  CommitmentScheduleInput,
  CommitmentStatus,
  ScheduleType,
} from '@/types/budget-document'

const toast = useToast()
const confirmDelete = useDeleteConfirm()

const { selected: selectedYear } = useSelectedFiscalYear()
const yearOptions = useFiscalYearOptions()
const selectedOrg = ref<number | null>(null)
const commitmentStatus = ref<CommitmentStatus | null>(null)
const budgetSource = ref<BudgetSource | null>(null)

const { data: organizations } = useOrganizationList()
const { data: permissions } = useMyPermissions()

const canEdit = computed(
  () =>
    permissions.value?.is_super_admin === true ||
    (permissions.value?.permissions.includes('budget.edit') ?? false),
)
const { data: plans } = usePlanList(canEdit)

const orgOptions = computed(() => [
  { label: 'ทุกหน่วยงาน', value: null },
  ...(organizations.value ?? []).map((o) => ({ label: o.name_th, value: o.id })),
])

const statusOptions: { label: string; value: CommitmentStatus | null }[] = [
  { label: 'ทั้งหมด', value: null },
  { label: 'ดำเนินการต่อ', value: 'ongoing' },
  { label: 'ใหม่', value: 'new' },
  { label: 'รอรับการสนับสนุน', value: 'waitlist' },
]
const budgetSourceOptions: { label: string; value: BudgetSource | null }[] = [
  { label: 'ทุกแหล่งเงิน', value: null },
  { label: 'งบประมาณ', value: 'budgetary' },
  { label: 'นอกงบประมาณ', value: 'non_budgetary' },
]

const filters = computed<CommitmentFilters>(() => ({
  fiscal_year: selectedYear.value,
  org_id: selectedOrg.value,
  status: commitmentStatus.value,
  budget_source: budgetSource.value,
}))

const commitmentsQuery = useCommitments(filters)
const summaryQuery = useCommitmentSummary(selectedYear, selectedOrg)

const { bahtPlain: num, count } = numberFormats

const statusLabel: Record<CommitmentStatus, string> = {
  ongoing: 'ดำเนินการต่อ',
  new: 'ใหม่',
  waitlist: 'รอรับการสนับสนุน',
}
const statusSeverity: Record<CommitmentStatus, 'success' | 'info' | 'warn'> = {
  ongoing: 'success',
  new: 'info',
  waitlist: 'warn',
}

function statusText(value: unknown): string {
  return statusLabel[value as CommitmentStatus] ?? String(value ?? '')
}

function statusTagSeverity(value: unknown): 'success' | 'info' | 'warn' {
  return statusSeverity[value as CommitmentStatus] ?? 'info'
}
const scheduleLabel: Record<ScheduleType, string> = {
  prior_allocated: 'จัดสรรปีก่อน',
  current_fy: 'ปีงบปัจจุบัน',
  future_committed: 'ผูกพันล่วงหน้า',
}
const scheduleTypeOptions = (Object.keys(scheduleLabel) as ScheduleType[]).map((value) => ({
  label: scheduleLabel[value],
  value,
}))

const rows = computed(() => commitmentsQuery.data.value ?? [])
const summaryRows = computed(() => summaryQuery.data.value?.rows ?? [])
const expandedRows = ref<Record<string, boolean>>({})

watch([selectedYear, selectedOrg, commitmentStatus, budgetSource], () => {
  expandedRows.value = {}
})

function locationText(row: Commitment): string {
  const parts: string[] = []
  if (row.province_id !== null) parts.push(`จังหวัด #${row.province_id}`)
  if (row.district_id !== null) parts.push(`อำเภอ #${row.district_id}`)
  if (row.location_detail) parts.push(row.location_detail)
  return parts.join(' · ') || '-'
}


interface CommitmentForm {
  fiscal_year: number
  organization_id: number | null
  plan_id: number | null
  project_id: number | null
  activity_id: number | null
  expense_type_id: number | null
  item_name: string
  commitment_status: CommitmentStatus
  budget_source: BudgetSource
  total_ceiling: number | null
  quantity: number | null
  unit: string
  unit_price: number | null
  province_id: number | null
  district_id: number | null
  location_detail: string
  start_fiscal_year: number | null
  end_fiscal_year: number | null
  source_doc_ref: string
  remarks: string
}

const showDialog = ref(false)
const editingId = ref<number | null>(null)
const formError = ref('')
const saving = ref(false)
const scheduleRows = ref<CommitmentScheduleInput[]>([])

const form = reactive<CommitmentForm>(emptyForm())

function emptyForm(): CommitmentForm {
  return {
    fiscal_year: selectedYear.value,
    organization_id: selectedOrg.value,
    plan_id: null,
    project_id: null,
    activity_id: null,
    expense_type_id: null,
    item_name: '',
    commitment_status: 'ongoing',
    budget_source: 'budgetary',
    total_ceiling: 0,
    quantity: null,
    unit: '',
    unit_price: null,
    province_id: null,
    district_id: null,
    location_detail: '',
    start_fiscal_year: null,
    end_fiscal_year: null,
    source_doc_ref: '',
    remarks: '',
  }
}

const dialogTitle = computed(() =>
  editingId.value === null ? 'เพิ่มรายการผูกพันข้ามปี' : 'แก้ไขรายการผูกพันข้ามปี',
)
const planOptions = computed(() =>
  (plans.value ?? [])
    .filter((p) => p.fiscal_year === form.fiscal_year)
    .map((p) => ({ label: p.name_th, value: p.id })),
)

function openCreate(): void {
  editingId.value = null
  formError.value = ''
  Object.assign(form, emptyForm())
  scheduleRows.value = [
    { schedule_fiscal_year: selectedYear.value, schedule_type: 'current_fy', amount: 0 },
  ]
  showDialog.value = true
}

async function openEdit(row: Commitment): Promise<void> {
  try {
    const detail = await queryClient.fetchQuery(commitmentQueryOptions(row.id))
    editingId.value = detail.id
    formError.value = ''
    Object.assign(form, {
      fiscal_year: detail.fiscal_year,
      organization_id: detail.organization_id,
      plan_id: detail.plan_id,
      project_id: detail.project_id,
      activity_id: detail.activity_id,
      expense_type_id: detail.expense_type_id,
      item_name: detail.item_name,
      commitment_status: detail.commitment_status,
      budget_source: detail.budget_source,
      total_ceiling: detail.total_ceiling,
      quantity: detail.quantity,
      unit: detail.unit ?? '',
      unit_price: detail.unit_price,
      province_id: detail.province_id,
      district_id: detail.district_id,
      location_detail: detail.location_detail ?? '',
      start_fiscal_year: detail.start_fiscal_year,
      end_fiscal_year: detail.end_fiscal_year,
      source_doc_ref: detail.source_doc_ref ?? '',
      remarks: detail.remarks ?? '',
    })
    scheduleRows.value = detail.schedules.map((schedule) => ({
      schedule_fiscal_year: schedule.schedule_fiscal_year,
      schedule_type: schedule.schedule_type,
      amount: schedule.amount,
    }))
    showDialog.value = true
  } catch (e: unknown) {
    toast.add({
      severity: 'error',
      summary: 'โหลดรายละเอียดไม่สำเร็จ',
      detail: e instanceof Error ? e.message : 'เกิดข้อผิดพลาด',
      life: 5000,
    })
  }
}

function addScheduleRow(): void {
  scheduleRows.value.push({
    schedule_fiscal_year: selectedYear.value,
    schedule_type: 'current_fy',
    amount: 0,
  })
}

function removeScheduleRow(index: number): void {
  scheduleRows.value.splice(index, 1)
}

async function save(): Promise<void> {
  formError.value = ''
  if (form.organization_id === null) {
    formError.value = 'กรุณาระบุหน่วยงาน'
    return
  }
  if (form.item_name.trim() === '') {
    formError.value = 'กรุณาระบุชื่อรายการ'
    return
  }

  const seenYears = new Set<number>()
  for (const schedule of scheduleRows.value) {
    if (schedule.schedule_fiscal_year < 2500 || schedule.schedule_fiscal_year > 2600) {
      formError.value = 'ปีงบประมาณในรายการผูกพันไม่ถูกต้อง'
      return
    }
    if (seenYears.has(schedule.schedule_fiscal_year)) {
      formError.value = 'มีปีงบประมาณซ้ำในรายการผูกพัน'
      return
    }
    seenYears.add(schedule.schedule_fiscal_year)
    if (schedule.amount === null || schedule.amount < 0) {
      formError.value = 'จำนวนเงินในรายการผูกพันต้องไม่ติดลบ'
      return
    }
  }
  if (
    form.start_fiscal_year !== null &&
    form.end_fiscal_year !== null &&
    form.start_fiscal_year > form.end_fiscal_year
  ) {
    formError.value = 'ปีสิ้นสุดต้องไม่น้อยกว่าปีเริ่มต้น'
    return
  }
  const toSatang = (v: number | null | undefined): number => Math.round((v ?? 0) * 100)
  const scheduleTotalSatang = scheduleRows.value.reduce((sum, schedule) => sum + toSatang(schedule.amount), 0)
  if (scheduleTotalSatang > toSatang(form.total_ceiling)) {
    formError.value = 'ยอดรวมงวดผูกพันต้องไม่เกินวงเงินทั้งสิ้น'
    return
  }

  const payload: CommitmentPayload = {
    fiscal_year: form.fiscal_year,
    organization_id: form.organization_id,
    plan_id: form.plan_id,
    project_id: form.project_id,
    activity_id: form.activity_id,
    expense_type_id: form.expense_type_id,
    item_name: form.item_name.trim(),
    commitment_status: form.commitment_status,
    budget_source: form.budget_source,
    total_ceiling: form.total_ceiling ?? 0,
    quantity: form.quantity,
    unit: form.unit.trim() || null,
    unit_price: form.unit_price,
    province_id: form.province_id,
    district_id: form.district_id,
    location_detail: form.location_detail.trim() || null,
    start_fiscal_year: form.start_fiscal_year,
    end_fiscal_year: form.end_fiscal_year,
    source_doc_ref: form.source_doc_ref.trim() || null,
    remarks: form.remarks.trim() || null,
    schedules: scheduleRows.value.map((schedule) => ({
      schedule_fiscal_year: schedule.schedule_fiscal_year,
      schedule_type: schedule.schedule_type,
      amount: schedule.amount,
    })),
  }

  saving.value = true
  try {
    if (editingId.value === null) {
      await createMutation.mutateAsync(payload)
      toast.add({ severity: 'success', summary: 'เพิ่มรายการผูกพันสำเร็จ', life: 3000 })
    } else {
      await updateMutation.mutateAsync({ id: editingId.value, payload })
      toast.add({ severity: 'success', summary: 'แก้ไขรายการผูกพันสำเร็จ', life: 3000 })
    }
    showDialog.value = false
  } catch (e: unknown) {
    toast.add({
      severity: 'error',
      summary: 'บันทึกไม่สำเร็จ',
      detail: e instanceof Error ? e.message : 'เกิดข้อผิดพลาด',
      life: 5000,
    })
  } finally {
    saving.value = false
  }
}

function onDelete(row: Commitment): void {
  confirmDelete({
    message: `ยืนยันลบรายการ "${row.item_name}"?`,
    accept: async () => {
      try {
        await deleteMutation.mutateAsync(row.id)
        toast.add({ severity: 'success', summary: 'ลบรายการผูกพันสำเร็จ', life: 3000 })
      } catch (e: unknown) {
        toast.add({
          severity: 'error',
          summary: 'ลบไม่สำเร็จ',
          detail: e instanceof Error ? e.message : 'เกิดข้อผิดพลาด',
          life: 5000,
        })
      }
    },
  })
}

const createMutation = useCreateCommitment()
const updateMutation = useUpdateCommitment()
const deleteMutation = useDeleteCommitment()
</script>

<template>
  <div class="space-y-6">
    <PageHeader
      title="รายการผูกพันข้ามปี"
      :subtitle="`รายการผูกพันและรายการรอรับการสนับสนุนเพิ่มเติม ปีงบประมาณ พ.ศ. ${selectedYear}`"
    >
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
          v-model="selectedOrg"
          :options="orgOptions"
          option-label="label"
          option-value="value"
          aria-label="เลือกหน่วยงาน"
          placeholder="ทุกหน่วยงาน"
          class="w-56"
        />
        <Select
          v-model="budgetSource"
          :options="budgetSourceOptions"
          option-label="label"
          option-value="value"
          aria-label="เลือกแหล่งเงิน"
          class="w-44"
        />
        <Button v-if="canEdit" label="เพิ่มรายการผูกพัน" @click="openCreate">
          <template #icon><Plus aria-hidden="true" class="h-4 w-4 shrink-0" /></template>
        </Button>
      </div>
    </PageHeader>

    <div class="flex flex-wrap items-center gap-3">
      <span class="text-sm text-dark-muted">สถานะ:</span>
      <SelectButton
        v-model="commitmentStatus"
        :options="statusOptions"
        option-label="label"
        option-value="value"
        :allow-empty="false"
        aria-label="กรองตามสถานะรายการ"
      />
    </div>

    <!-- Per-year burden summary -->
    <QueryErrorState
      v-if="summaryQuery.isError.value"
      :error="summaryQuery.error.value"
      :retry="() => summaryQuery.refetch()"
    />
    <section
      v-else-if="summaryRows.length > 0"
      class="rounded-xl border border-dark-border bg-dark-card p-4"
    >
      <h2 class="mb-3 text-sm font-semibold text-white">ภาระผูกพันตามปีงบประมาณ</h2>
      <div class="flex flex-wrap gap-2">
        <div
          v-for="row in summaryRows"
          :key="`${row.schedule_fiscal_year}-${row.schedule_type}`"
          class="rounded-lg border border-dark-border bg-dark-bg/60 px-3 py-2 text-sm"
        >
          <span class="font-medium text-white">ปี {{ row.schedule_fiscal_year }}</span>
          <span class="text-dark-muted"> · {{ scheduleLabel[row.schedule_type] }}</span>
          <div class="text-xs text-dark-muted">
            {{ count.format(row.commitment_count) }} รายการ ·            {{ num.format(row.total_amount) }} บาท
          </div>
        </div>
      </div>
    </section>

    <QueryErrorState
      v-if="commitmentsQuery.isError.value"
      :error="commitmentsQuery.error.value"
      :retry="() => commitmentsQuery.refetch()"
    />

    <section v-else class="rounded-xl border border-dark-border bg-dark-card p-2 shadow-sm">
      <div class="table-scroll">
        <DataTable
          v-model:expanded-rows="expandedRows"
          :value="rows"
          :loading="commitmentsQuery.isLoading.value"
          paginator
          :rows="10"
          data-key="id"
          class="text-sm"
        >
          <template #empty>
            <div class="flex flex-col items-center justify-center gap-2 py-10 text-dark-muted">
              <Inbox aria-hidden="true" class="h-10 w-10" />
              <ListEmptyState message="ยังไม่มีรายการผูกพันในปีงบนี้" />
            </div>
          </template>

          <template #expansion="{ data }">
            <CommitmentSchedulesTimeline :commitment-id="data.id" />
          </template>

          <Column expander style="width: 3rem" />
          <Column header="รายการ">
            <template #body="{ data }">
              <div class="font-medium text-white">{{ data.item_name }}</div>
              <div class="text-xs text-dark-muted">
                {{ data.org_name }}<template v-if="data.plan_name"> · {{ data.plan_name }}</template>
              </div>
            </template>
          </Column>
          <Column header="สถานะ">
            <template #body="{ data }">
              <Tag :value="statusText(data.commitment_status)" :severity="statusTagSeverity(data.commitment_status)" />
            </template>
          </Column>
          <Column header="วงเงินทั้งสิ้น" class="text-right">
            <template #body="{ data }">{{ num.format(data.total_ceiling) }}</template>
          </Column>
          <Column header="จำนวน">
            <template #body="{ data }">
              {{ data.quantity === null ? '-' : num.format(data.quantity) }}
              {{ data.unit ?? '' }}
            </template>
          </Column>
          <Column header="ช่วงปี">
            <template #body="{ data }">
              {{ data.start_fiscal_year ?? '-' }} – {{ data.end_fiscal_year ?? '-' }}
            </template>
          </Column>
          <Column header="สถานที่">
            <template #body="{ data }">{{ locationText(data) }}</template>
          </Column>
          <Column header="เอกสารอ้างอิง">
            <template #body="{ data }">{{ data.source_doc_ref ?? '-' }}</template>
          </Column>
          <Column v-if="canEdit" header="จัดการ" class="text-right">
            <template #body="{ data }">
              <div class="flex justify-end gap-1">
                <Button label="แก้ไข" size="small" text @click="openEdit(data)" />
                <Button label="ลบ" size="small" text severity="danger" @click="onDelete(data)" />
              </div>
            </template>
          </Column>
        </DataTable>
      </div>
    </section>

    <Dialog v-model:visible="showDialog" :header="dialogTitle" modal class="w-full max-w-3xl">
      <form class="space-y-4" @submit.prevent="save">
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
          <FormField id="cm-org" labelled-by label="หน่วยงาน">
            <Select
              aria-labelledby="cm-org-label"
              v-model="form.organization_id"
              :options="organizations ?? []"
              option-label="name_th"
              option-value="id"
              placeholder="-- เลือกหน่วยงาน --"
              fluid
            />
          </FormField>
          <FormField id="cm-plan" labelled-by label="แผนงาน (ไม่บังคับ)">
            <Select
              aria-labelledby="cm-plan-label"
              v-model="form.plan_id"
              :options="planOptions"
              option-label="label"
              option-value="value"
              placeholder="-- ไม่ระบุ --"
              show-clear
              fluid
            />
          </FormField>
        </div>

        <FormField id="cm-item" label="ชื่อรายการ">
          <InputText id="cm-item" v-model.trim="form.item_name" maxlength="500" fluid />
        </FormField>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
          <FormField id="cm-project" label="รหัสผลผลิต/โครงการ">
            <InputNumber input-id="cm-project" v-model="form.project_id" :min="1" :use-grouping="false" fluid />
          </FormField>
          <FormField id="cm-activity" label="รหัสกิจกรรม">
            <InputNumber input-id="cm-activity" v-model="form.activity_id" :min="1" :use-grouping="false" fluid />
          </FormField>
          <FormField id="cm-expense" label="รหัสประเภทรายจ่าย">
            <InputNumber input-id="cm-expense" v-model="form.expense_type_id" :min="1" :use-grouping="false" fluid />
          </FormField>
        </div>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
          <FormField id="cm-status" labelled-by label="สถานะ">
            <Select
              aria-labelledby="cm-status-label"
              v-model="form.commitment_status"
              :options="statusOptions.filter((o) => o.value !== null)"
              option-label="label"
              option-value="value"
              fluid
            />
          </FormField>
          <FormField id="cm-source" labelled-by label="แหล่งเงิน">
            <Select
              aria-labelledby="cm-source-label"
              v-model="form.budget_source"
              :options="budgetSourceOptions.filter((o) => o.value !== null)"
              option-label="label"
              option-value="value"
              fluid
            />
          </FormField>
          <FormField id="cm-ceiling" label="วงเงินทั้งสิ้น">
            <InputNumber input-id="cm-ceiling" v-model="form.total_ceiling" :min="0" :max-fraction-digits="2" fluid />
          </FormField>
        </div>

        <div class="grid grid-cols-2 gap-4 sm:grid-cols-4">
          <FormField id="cm-quantity" label="จำนวน">
            <InputNumber input-id="cm-quantity" v-model="form.quantity" :min="0" :max-fraction-digits="2" fluid />
          </FormField>
          <FormField id="cm-unit" label="หน่วย">
            <InputText id="cm-unit" v-model.trim="form.unit" maxlength="50" fluid />
          </FormField>
          <FormField id="cm-unit-price" label="ราคาต่อหน่วย">
            <InputNumber input-id="cm-unit-price" v-model="form.unit_price" :min="0" :max-fraction-digits="2" fluid />
          </FormField>
          <FormField id="cm-start" label="ปีเริ่มต้น">
            <InputNumber input-id="cm-start" v-model="form.start_fiscal_year" :min="2500" :max="2600" :use-grouping="false" fluid />
          </FormField>
        </div>

        <div class="grid grid-cols-2 gap-4 sm:grid-cols-4">
          <FormField id="cm-end" label="ปีสิ้นสุด">
            <InputNumber input-id="cm-end" v-model="form.end_fiscal_year" :min="2500" :max="2600" :use-grouping="false" fluid />
          </FormField>
          <FormField id="cm-province" label="รหัสจังหวัด">
            <InputNumber input-id="cm-province" v-model="form.province_id" :min="1" :use-grouping="false" fluid />
          </FormField>
          <FormField id="cm-district" label="รหัสอำเภอ">
            <InputNumber input-id="cm-district" v-model="form.district_id" :min="1" :use-grouping="false" fluid />
          </FormField>
          <FormField id="cm-doc" label="เอกสารอ้างอิง">
            <InputText id="cm-doc" v-model.trim="form.source_doc_ref" maxlength="100" fluid />
          </FormField>
        </div>

        <FormField id="cm-location" label="รายละเอียดสถานที่">
          <InputText id="cm-location" v-model.trim="form.location_detail" maxlength="500" fluid />
        </FormField>

        <FormField id="cm-remarks" label="หมายเหตุ">
          <Textarea id="cm-remarks" v-model.trim="form.remarks" rows="2" fluid />
        </FormField>

        <div>
          <div class="mb-2 flex items-center justify-between">
            <span class="text-sm font-medium text-dark-muted">งวดผูกพันรายปี</span>
            <Button label="เพิ่มงวด" size="small" text @click="addScheduleRow" />
          </div>
          <div class="space-y-2">
            <div
              v-for="(schedule, index) in scheduleRows"
              :key="index"
              class="grid grid-cols-1 items-end gap-2 sm:grid-cols-[8rem,12rem,1fr,auto]"
            >
              <InputNumber
                v-model="schedule.schedule_fiscal_year"
                :min="2500"
                :max="2600"
                :use-grouping="false"
                aria-label="ปีงบประมาณของงวด"
                fluid
              />
              <Select
                v-model="schedule.schedule_type"
                :options="scheduleTypeOptions"
                option-label="label"
                option-value="value"
                aria-label="ประเภทงวด"
                fluid
              />
              <InputNumber
                v-model="schedule.amount"
                :min="0"
                :max-fraction-digits="2"
                aria-label="จำนวนเงินของงวด"
                fluid
              />
              <Button
                label="ลบงวด"
                size="small"
                text
                severity="danger"
                :disabled="scheduleRows.length <= 1"
                @click="removeScheduleRow(index)"
              />
            </div>
          </div>
        </div>

        <p v-if="formError" class="text-sm text-red-400" role="alert">{{ formError }}</p>

        <div class="flex justify-end gap-2 pt-2">
          <Button label="ยกเลิก" severity="secondary" text :disabled="saving" @click="showDialog = false" />
          <Button type="submit" label="บันทึก" :loading="saving" />
        </div>
      </form>
    </Dialog>
  </div>
</template>
