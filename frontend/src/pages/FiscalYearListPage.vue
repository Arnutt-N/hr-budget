<script setup lang="ts">
import { Plus } from '@lucide/vue'
import { ref, computed, useTemplateRef } from 'vue'
import { useForm } from 'vee-validate'
import { toTypedSchema } from '@vee-validate/zod'
import { z } from 'zod'
import DataTable from 'primevue/datatable'
import Column from 'primevue/column'
import Dialog from 'primevue/dialog'
import Button from 'primevue/button'
import InputNumber from 'primevue/inputnumber'
import Checkbox from 'primevue/checkbox'
import Tag from 'primevue/tag'
import PageHeader from '@/components/PageHeader.vue'
import FormField from '@/components/FormField.vue'
import ThaiDateInput from '@/components/ThaiDateInput.vue'
import QueryErrorState from '@/components/QueryErrorState.vue'
import ListEmptyState from '@/components/ListEmptyState.vue'
import RowActions from '@/components/RowActions.vue'
import { useAppConfirm } from '@/composables/useAppConfirm'
import { useDeleteAction } from '@/composables/useDeleteAction'
import { useNotify } from '@/composables/useNotify'
import { formatThaiDate } from '@/lib/date'
import type { FiscalYear } from '@/types/fiscal-year'
import {
  useFiscalYearList,
  useCreateFiscalYear,
  useUpdateFiscalYear,
  useDeleteFiscalYear,
  useSetCurrentFiscalYear,
} from '@/queries/useFiscalYears'

const startDateInput = useTemplateRef<InstanceType<typeof ThaiDateInput>>('startDateInput')
const endDateInput = useTemplateRef<InstanceType<typeof ThaiDateInput>>('endDateInput')

const notify = useNotify()
const confirmAction = useAppConfirm()

const { data: fiscalYears, isLoading, isError, error } = useFiscalYearList()
const createMutation = useCreateFiscalYear()
const updateMutation = useUpdateFiscalYear()
const confirmFiscalYearDelete = useDeleteAction(useDeleteFiscalYear(), { success: 'ลบปีงบประมาณสำเร็จ' })
const setCurrentMutation = useSetCurrentFiscalYear()

const showDialog = ref(false)
const editingId = ref<number | null>(null)
const dialogTitle = computed(() => (editingId.value ? 'แก้ไขปีงบประมาณ' : 'เพิ่มปีงบประมาณ'))
const saving = computed(() => createMutation.isPending.value || updateMutation.isPending.value)

const schema = toTypedSchema(
  z.object({
    year: z.coerce
      .number({ invalid_type_error: 'กรุณากรอกปีงบประมาณ' })
      .int()
      .min(2400, 'ปี พ.ศ. ไม่ถูกต้อง')
      .max(2700, 'ปี พ.ศ. ไม่ถูกต้อง'),
    start_date: z.string({ required_error: 'กรุณาเลือกวันเริ่มต้น' }).min(1, 'กรุณาเลือกวันเริ่มต้น'),
    end_date: z.string({ required_error: 'กรุณาเลือกวันสิ้นสุด' }).min(1, 'กรุณาเลือกวันสิ้นสุด'),
    is_current: z.boolean().optional(),
  }),
)

const { defineField, handleSubmit, errors, resetForm } = useForm({ validationSchema: schema })
const [year] = defineField('year')
const [startDate] = defineField('start_date')
const [endDate] = defineField('end_date')
const [isCurrent] = defineField('is_current')

function openCreate(): void {
  editingId.value = null
  resetForm({
    values: {
      year: new Date().getFullYear() + 543,
      start_date: '',
      end_date: '',
      is_current: false,
    },
  })
  showDialog.value = true
}

function openEdit(fy: FiscalYear): void {
  editingId.value = fy.id
  resetForm({
    values: {
      year: fy.year,
      start_date: fy.start_date,
      end_date: fy.end_date,
      is_current: !!fy.is_current,
    },
  })
  showDialog.value = true
}

const onSave = handleSubmit(async (values) => {
  try {
    if (editingId.value) {
      await updateMutation.mutateAsync({ id: editingId.value, data: values })
      notify.success('แก้ไขปีงบประมาณสำเร็จ')
    } else {
      await createMutation.mutateAsync(values)
      notify.success('เพิ่มปีงบประมาณสำเร็จ')
    }
    showDialog.value = false
  } catch (e: unknown) {
    notify.failure('บันทึกไม่สำเร็จ', e)
  }
})

function submitDates(event: SubmitEvent): void {
  const startValid = startDateInput.value?.commitDraft()
  const endValid = endDateInput.value?.commitDraft()
  if (startValid && endValid) void onSave(event)
}

function onDelete(fy: FiscalYear): void {
  confirmFiscalYearDelete(`ยืนยันลบปีงบประมาณ ${fy.year}?`, fy.id)
}

function confirmSetCurrent(fy: FiscalYear): void {
  confirmAction({
    tone: 'primary',
    message: `ตั้งปีงบประมาณ ${fy.year} เป็นปีปัจจุบัน?`,
    header: 'ยืนยันการตั้งปีปัจจุบัน',
    accept: async () => {
      await notify.run(setCurrentMutation.mutateAsync(fy.id), {
        success: `ตั้งปี ${fy.year} เป็นปีปัจจุบันแล้ว`,
        error: 'ตั้งปีปัจจุบันไม่สำเร็จ',
      })
    },
  })
}

function statusOf(fy: FiscalYear): { label: string; severity: string } {
  if (fy.is_current) return { label: 'ปีปัจจุบัน', severity: 'success' }
  if (fy.is_closed) return { label: 'ปิดแล้ว', severity: 'secondary' }
  return { label: 'เปิดใช้', severity: 'info' }
}
</script>

<template>
  <div>
    <PageHeader title="ปีงบประมาณ">
      <Button label="เพิ่มปีงบประมาณ" @click="openCreate" ><template #icon><Plus aria-hidden="true" class="h-4 w-4 shrink-0" /></template></Button>
    </PageHeader>

    <QueryErrorState v-if="isError" :error="error" />

    <div class="table-scroll" v-else>
    <DataTable
      :value="fiscalYears ?? []"
      :loading="isLoading"
      paginator
      :rows="10"
      sort-field="year"
      :sort-order="-1"
      data-key="id"
      class="overflow-hidden rounded-lg border border-dark-border shadow"
    >
      <template #empty>
        <ListEmptyState message="ยังไม่มีข้อมูลปีงบประมาณ" />
      </template>

      <Column field="year" header="ปีงบประมาณ" sortable>
        <template #body="{ data }">
          <span class="font-medium">{{ data.year }}</span>
        </template>
      </Column>
      <Column field="start_date" header="วันเริ่มต้น" sortable>
        <template #body="{ data }">{{ formatThaiDate(data.start_date) }}</template>
      </Column>
      <Column field="end_date" header="วันสิ้นสุด" sortable>
        <template #body="{ data }">{{ formatThaiDate(data.end_date) }}</template>
      </Column>
      <Column header="สถานะ">
        <template #body="{ data }">
          <Tag :value="statusOf(data).label" :severity="statusOf(data).severity" />
        </template>
      </Column>
      <Column header="จัดการ" class="text-right">
        <template #body="{ data }">
          <RowActions @edit="openEdit(data)" @delete="onDelete(data)">
            <template #before>
              <Button
                v-if="!data.is_current"
                label="ตั้งเป็นปีปัจจุบัน"
                size="small"
                text
                severity="success"
                @click="confirmSetCurrent(data)"
              />
            </template>
          </RowActions>
        </template>
      </Column>
    </DataTable>
    </div>

    <Dialog v-model:visible="showDialog" :header="dialogTitle" modal class="w-full max-w-md">
      <form class="space-y-4" @submit.prevent="submitDates">
        <FormField id="fy-year" label="ปีงบประมาณ (พ.ศ.)" :error="errors.year">
          <InputNumber
            v-model="year"
            input-id="fy-year"
            :use-grouping="false"
            :invalid="!!errors.year"
            :aria-describedby="errors.year ? 'fy-year-error' : undefined"
            fluid
          />
        </FormField>

        <FormField id="fy-start" label="วันเริ่มต้น" :error="errors.start_date">
          <ThaiDateInput
            ref="startDateInput"
            input-id="fy-start"
            v-model="startDate"
            :invalid="!!errors.start_date"
            :aria-describedby="errors.start_date ? 'fy-start-error' : undefined"
          />
        </FormField>

        <FormField id="fy-end" label="วันสิ้นสุด" :error="errors.end_date">
          <ThaiDateInput
            ref="endDateInput"
            input-id="fy-end"
            v-model="endDate"
            :invalid="!!errors.end_date"
            :aria-describedby="errors.end_date ? 'fy-end-error' : undefined"
          />
        </FormField>

        <label class="flex items-center gap-2 text-sm">
          <Checkbox v-model="isCurrent" binary input-id="fy-is-current" />
          ตั้งเป็นปีงบประมาณปัจจุบัน
        </label>

        <div class="flex justify-end gap-2 pt-2">
          <Button label="ยกเลิก" severity="secondary" text :disabled="saving" @click="showDialog = false" />
          <Button type="submit" label="บันทึก" :loading="saving" />
        </div>
      </form>
    </Dialog>
  </div>
</template>
