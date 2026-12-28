<script setup lang="ts">
import { computed, reactive, ref } from 'vue'
import { Inbox, Plus } from '@lucide/vue'
import Button from 'primevue/button'
import Column from 'primevue/column'
import DataTable from 'primevue/datatable'
import Dialog from 'primevue/dialog'
import InputNumber from 'primevue/inputnumber'
import InputText from 'primevue/inputtext'
import Select from 'primevue/select'
import Tag from 'primevue/tag'
import PageHeader from '@/components/PageHeader.vue'
import FormField from '@/components/FormField.vue'
import QueryErrorState from '@/components/QueryErrorState.vue'
import ListEmptyState from '@/components/ListEmptyState.vue'
import ComparisonChart from '@/components/ComparisonChart.vue'
import OrgHierarchyFilter from '@/components/OrgHierarchyFilter.vue'
import RowActions from '@/components/RowActions.vue'
import { useOrgHierarchyFilter } from '@/composables/useOrgHierarchyFilter'
import { numberFormats } from '@/lib/format'
import { formatThaiDate } from '@/lib/date'
import { useDeleteAction } from '@/composables/useDeleteAction'
import { useNotify } from '@/composables/useNotify'
import { useSelectedFiscalYearReady, useFiscalYearOptions } from '@/queries/useFiscalYears'
import { useOrganizationList } from '@/queries/useOrganizations'
import { usePlanList } from '@/queries/usePlans'
import { useMyPermissions } from '@/queries/usePermissions'
import {
  useCreateQuarterlyPlan,
  useDeleteQuarterlyPlan,
  useQuarterlyPlans,
  useQuarterlyVsActual,
  useUpdateQuarterlyPlan,
} from '@/queries/useBudgetDocuments'
import type {
  ExecutionStatus,
  QuarterlyPlan,
  QuarterlyPlanPayload,
} from '@/types/budget-document'

const notify = useNotify()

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

const canEdit = computed(
  () =>
    permissions.value?.is_super_admin === true ||
    (permissions.value?.permissions.includes('budget.edit') ?? false),
)
const { data: plans } = usePlanList(canEdit)

const plansQuery = useQuarterlyPlans(readyYear, effectiveOrgIds, undefined, isExactOrgSelection)
const vsQuery = useQuarterlyVsActual(readyYear, effectiveOrgIds, undefined, isExactOrgSelection)

const { baht, bahtPlain: num } = numberFormats

const statusLabel: Record<ExecutionStatus, string> = {
  on_track: 'ตามแผน',
  warning: 'เฝ้าระวัง',
  behind: 'ล่าช้า',
}
const statusSeverity: Record<ExecutionStatus, 'success' | 'warn' | 'danger'> = {
  on_track: 'success',
  warning: 'warn',
  behind: 'danger',
}

const vs = computed(() => vsQuery.data.value)
const quarterRows = computed(() => vs.value?.quarters ?? [])
const chartLabels = computed(() =>
  quarterRows.value.map((q) => q.label || `ไตรมาส ${q.quarter}`),
)
const chartPlan = computed(() => quarterRows.value.map((q) => q.plan_amount))
const chartActual = computed(() => quarterRows.value.map((q) => q.actual_disbursed))
const hasChart = computed(() => quarterRows.value.some((q) => q.plan_amount > 0 || q.actual_disbursed > 0))

const planRows = computed(() => plansQuery.data.value ?? [])


interface PlanForm {
  fiscal_year: number
  organization_id: number | null
  plan_id: number | null
  project_id: number | null
  activity_id: number | null
  expense_type_id: number | null
  q1_amount: number | null
  q2_amount: number | null
  q3_amount: number | null
  q4_amount: number | null
  total_amount: number | null
  source_doc_ref: string
}

const showDialog = ref(false)
const editingId = ref<number | null>(null)
const formError = ref('')
const saving = ref(false)

const form = reactive<PlanForm>(emptyForm())
const dialogTitle = computed(() =>
  editingId.value === null ? 'เพิ่มแผนการใช้จ่ายรายไตรมาส' : 'แก้ไขแผนการใช้จ่ายรายไตรมาส',
)

function emptyForm(): PlanForm {
  return {
    fiscal_year: selectedYear.value,
    organization_id: effectiveOrgIds.value.length === 1 ? effectiveOrgIds.value[0] : null,
    plan_id: null,
    project_id: null,
    activity_id: null,
    expense_type_id: null,
    q1_amount: 0,
    q2_amount: 0,
    q3_amount: 0,
    q4_amount: 0,
    total_amount: null,
    source_doc_ref: '',
  }
}

const planOptions = computed(() =>
  (plans.value ?? [])
    .filter((p) => p.fiscal_year === form.fiscal_year)
    .map((p) => ({ label: p.name_th, value: p.id })),
)

const toSatang = (v: number | null | undefined): number => Math.round((v ?? 0) * 100)
const quarterSumSatang = computed(
  () =>
    toSatang(form.q1_amount) +
    toSatang(form.q2_amount) +
    toSatang(form.q3_amount) +
    toSatang(form.q4_amount),
)
const quarterSum = computed(() => quarterSumSatang.value / 100)

function openCreate(): void {
  editingId.value = null
  formError.value = ''
  Object.assign(form, emptyForm())
  showDialog.value = true
}

function openEdit(row: QuarterlyPlan): void {
  editingId.value = row.id
  formError.value = ''
  Object.assign(form, {
    fiscal_year: row.fiscal_year,
    organization_id: row.organization_id,
    plan_id: row.plan_id,
    project_id: row.project_id,
    activity_id: row.activity_id,
    expense_type_id: row.expense_type_id,
    q1_amount: row.q1_amount,
    q2_amount: row.q2_amount,
    q3_amount: row.q3_amount,
    q4_amount: row.q4_amount,
    total_amount: row.total_amount,
    source_doc_ref: row.source_doc_ref ?? '',
  })
  showDialog.value = true
}

async function save(): Promise<void> {
  formError.value = ''
  if (form.organization_id === null) {
    formError.value = 'กรุณาระบุหน่วยงาน'
    return
  }
  if (form.plan_id === null) {
    formError.value = 'กรุณาระบุแผนงาน'
    return
  }
  const quarters = [
    form.q1_amount ?? 0,
    form.q2_amount ?? 0,
    form.q3_amount ?? 0,
    form.q4_amount ?? 0,
  ]
  if (quarters.some((value) => value < 0)) {
    formError.value = 'จำนวนเงินต้องไม่ติดลบ'
    return
  }
  if (
    form.total_amount !== null &&
    Math.abs(toSatang(form.total_amount) - quarterSumSatang.value) > 5
  ) {
    formError.value = 'ยอดรวมต้องเท่ากับผลรวมไตรมาส 1 ถึง 4 (อนุโลม 0.05 บาท)'
    return
  }

  const payload: QuarterlyPlanPayload = {
    fiscal_year: form.fiscal_year,
    organization_id: form.organization_id,
    plan_id: form.plan_id,
    project_id: form.project_id,
    activity_id: form.activity_id,
    expense_type_id: form.expense_type_id,
    q1_amount: quarters[0],
    q2_amount: quarters[1],
    q3_amount: quarters[2],
    q4_amount: quarters[3],
    total_amount: form.total_amount,
    source_doc_ref: form.source_doc_ref.trim() || null,
  }

  saving.value = true
  try {
    if (editingId.value === null) {
      await createMutation.mutateAsync(payload)
      notify.success('เพิ่มแผนรายไตรมาสสำเร็จ')
    } else {
      await updateMutation.mutateAsync({ id: editingId.value, payload })
      notify.success('แก้ไขแผนรายไตรมาสสำเร็จ')
    }
    showDialog.value = false
  } catch (e: unknown) {
    notify.failure('บันทึกไม่สำเร็จ', e)
  } finally {
    saving.value = false
  }
}

function onDelete(row: QuarterlyPlan): void {
  confirmQuarterlyPlanDelete(`ยืนยันลบแผนรายไตรมาสของ "${row.plan_name ?? row.org_name}"?`, row.id)
}

const createMutation = useCreateQuarterlyPlan()
const updateMutation = useUpdateQuarterlyPlan()
const confirmQuarterlyPlanDelete = useDeleteAction(useDeleteQuarterlyPlan(), { success: 'ลบแผนรายไตรมาสสำเร็จ' })
</script>

<template>
  <div class="space-y-6">
    <PageHeader
      title="แผนการใช้จ่ายรายไตรมาส"
      :subtitle="`แผน Q1 ถึง Q4 เทียบผลเบิกจ่ายจริง ปีงบประมาณ พ.ศ. ${selectedYear}`"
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
        <Button v-if="canEdit" label="เพิ่มแผนรายไตรมาส" @click="openCreate">
          <template #icon><Plus aria-hidden="true" class="h-4 w-4 shrink-0" /></template>
        </Button>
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

    <!-- Plan vs actual -->
    <QueryErrorState
      v-if="vsQuery.isError.value"
      :error="vsQuery.error.value"
      :retry="() => vsQuery.refetch()"
    />

    <div
      v-else-if="vsQuery.isLoading.value"
      class="h-72 animate-pulse rounded-xl border border-dark-border bg-dark-card"
    />

    <section v-else-if="vs" class="rounded-xl border border-dark-border bg-dark-card p-5 shadow-sm">
      <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <h2 class="text-base font-semibold text-white">แผนเทียบผลเบิกจ่ายรายไตรมาส</h2>
        <span
          v-if="vs.data_source === 'snapshot' && vs.as_of_date"
          class="rounded-full border border-sky-800 bg-sky-950/50 px-3 py-1 text-xs font-medium text-sky-300"
        >
          ข้อมูลสะสม ณ วันที่ {{ formatThaiDate(vs.as_of_date) }}
        </span>
      </div>

      <div v-if="quarterRows.length === 0" class="text-sm text-dark-muted">
        ยังไม่มีข้อมูลแผนหรือผลเบิกจ่ายในปีงบนี้
      </div>

      <template v-else>
        <ComparisonChart
          v-if="hasChart"
          :labels="chartLabels"
          :budget="chartPlan"
          :disbursed="chartActual"
          budget-label="แผนรายไตรมาส"
          disbursed-label="เบิกจ่ายจริง"
          title="แผนเทียบผลเบิกจ่ายรายไตรมาส"
        />
        <table class="sr-only">
          <caption>แผนเทียบผลเบิกจ่ายรายไตรมาส (บาท)</caption>
          <thead>
            <tr><th scope="col">ไตรมาส</th><th scope="col">แผนรายไตรมาส (บาท)</th><th scope="col">เบิกจ่ายจริง (บาท)</th></tr>
          </thead>
          <tbody>
            <tr v-for="(label, i) in chartLabels" :key="label">
              <th scope="row">{{ label }}</th>
              <td>{{ chartPlan[i] }}</td>
              <td>{{ chartActual[i] }}</td>
            </tr>
          </tbody>
        </table>

        <div class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
          <div
            v-for="q in quarterRows"
            :key="q.quarter"
            class="rounded-lg border border-dark-border bg-dark-bg/60 p-4"
          >
            <div class="flex items-center justify-between gap-2">
              <span class="font-medium text-white">
                {{ q.label || `ไตรมาส ${q.quarter}` }}
              </span>
              <Tag :value="statusLabel[q.status]" :severity="statusSeverity[q.status]" />
            </div>
            <dl class="mt-3 space-y-1 text-sm">
              <div class="flex justify-between gap-3">
                <dt class="text-dark-muted">แผน</dt>
                <dd>{{ num.format(q.plan_amount) }}</dd>
              </div>
              <div class="flex justify-between gap-3">
                <dt class="text-dark-muted">เบิกจ่ายจริง</dt>
                <dd>{{ num.format(q.actual_disbursed) }}</dd>
              </div>
              <div class="flex justify-between gap-3">
                <dt class="text-dark-muted">% เทียบแผน</dt>
                <dd>{{ q.execution_pct }}%</dd>
              </div>
            </dl>
          </div>
        </div>

        <p class="mt-3 text-sm text-dark-muted">
          รวมทั้งปี: แผน {{ baht.format(vs.totals.plan_amount) }} ·
          เบิกจ่ายจริง {{ baht.format(vs.totals.actual_disbursed) }} ·
          {{ vs.totals.execution_pct }}%
        </p>
      </template>
    </section>

    <!-- Plan rows -->
    <QueryErrorState
      v-if="plansQuery.isError.value"
      :error="plansQuery.error.value"
      :retry="() => plansQuery.refetch()"
    />

    <section v-else class="rounded-xl border border-dark-border bg-dark-card p-2 shadow-sm">
      <div class="table-scroll">
        <DataTable
          :value="planRows"
          :loading="plansQuery.isLoading.value"
          paginator
          :rows="10"
          data-key="id"
          class="text-sm"
        >
          <template #empty>
            <div class="flex flex-col items-center justify-center gap-2 py-10 text-dark-muted">
              <Inbox aria-hidden="true" class="h-10 w-10" />
              <ListEmptyState message="ยังไม่มีแผนการใช้จ่ายรายไตรมาสในปีงบนี้" />
            </div>
          </template>

          <Column field="org_name" header="หน่วยงาน" />
          <Column header="แผนงาน">
            <template #body="{ data }">{{ data.plan_name ?? 'ไม่ระบุแผนงาน' }}</template>
          </Column>
          <Column header="ไตรมาส 1" class="text-right">
            <template #body="{ data }">{{ num.format(data.q1_amount) }}</template>
          </Column>
          <Column header="ไตรมาส 2" class="text-right">
            <template #body="{ data }">{{ num.format(data.q2_amount) }}</template>
          </Column>
          <Column header="ไตรมาส 3" class="text-right">
            <template #body="{ data }">{{ num.format(data.q3_amount) }}</template>
          </Column>
          <Column header="ไตรมาส 4" class="text-right">
            <template #body="{ data }">{{ num.format(data.q4_amount) }}</template>
          </Column>
          <Column header="รวม" class="text-right">
            <template #body="{ data }">{{ num.format(data.total_amount) }}</template>
          </Column>
          <Column header="เอกสารอ้างอิง">
            <template #body="{ data }">{{ data.source_doc_ref ?? '-' }}</template>
          </Column>
          <Column v-if="canEdit" header="จัดการ" class="text-right">
            <template #body="{ data }">
              <RowActions @edit="openEdit(data)" @delete="onDelete(data)" />
            </template>
          </Column>
        </DataTable>
      </div>
    </section>

    <Dialog v-model:visible="showDialog" :header="dialogTitle" modal class="w-full max-w-2xl">
      <form class="space-y-4" @submit.prevent="save">
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
          <FormField id="qp-org" labelled-by label="หน่วยงาน">
            <Select aria-labelledby="qp-org-label" v-model="form.organization_id"
              :options="organizations ?? []"
              option-label="name_th"
              option-value="id"
              placeholder="-- เลือกหน่วยงาน --"
              fluid
            />
          </FormField>

          <FormField id="qp-plan" labelled-by label="แผนงาน">
            <Select aria-labelledby="qp-plan-label" v-model="form.plan_id"
              :options="planOptions"
              option-label="label"
              option-value="value"
              placeholder="-- เลือกแผนงาน --"
              fluid
            />
          </FormField>
        </div>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
          <FormField id="qp-project" label="รหัสผลผลิต/โครงการ">
            <InputNumber input-id="qp-project" v-model="form.project_id" :min="1" :use-grouping="false" fluid />
          </FormField>
          <FormField id="qp-activity" label="รหัสกิจกรรม">
            <InputNumber input-id="qp-activity" v-model="form.activity_id" :min="1" :use-grouping="false" fluid />
          </FormField>
          <FormField id="qp-expense" label="รหัสประเภทรายจ่าย">
            <InputNumber input-id="qp-expense" v-model="form.expense_type_id" :min="1" :use-grouping="false" fluid />
          </FormField>
        </div>

        <div class="grid grid-cols-2 gap-4 sm:grid-cols-4">
          <FormField id="qp-q1" label="ไตรมาส 1">
            <InputNumber input-id="qp-q1" v-model="form.q1_amount" :min="0" :max-fraction-digits="2" fluid />
          </FormField>
          <FormField id="qp-q2" label="ไตรมาส 2">
            <InputNumber input-id="qp-q2" v-model="form.q2_amount" :min="0" :max-fraction-digits="2" fluid />
          </FormField>
          <FormField id="qp-q3" label="ไตรมาส 3">
            <InputNumber input-id="qp-q3" v-model="form.q3_amount" :min="0" :max-fraction-digits="2" fluid />
          </FormField>
          <FormField id="qp-q4" label="ไตรมาส 4">
            <InputNumber input-id="qp-q4" v-model="form.q4_amount" :min="0" :max-fraction-digits="2" fluid />
          </FormField>
        </div>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
          <FormField id="qp-total" label="ยอดรวมทั้งปี (เว้นว่าง = คำนวณจากไตรมาส)">
            <InputNumber input-id="qp-total" v-model="form.total_amount" :min="0" :max-fraction-digits="2" fluid />
            <small class="text-xs text-dark-muted">ผลรวมไตรมาส: {{ num.format(quarterSum) }}</small>
          </FormField>
          <FormField id="qp-doc" label="เอกสารอ้างอิง">
            <InputText id="qp-doc" v-model.trim="form.source_doc_ref" maxlength="100" fluid />
          </FormField>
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
