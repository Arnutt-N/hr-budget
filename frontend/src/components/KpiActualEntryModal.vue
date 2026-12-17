<script setup lang="ts">
import { reactive, ref, watch, useTemplateRef } from 'vue'
import { z } from 'zod'
import Dialog from 'primevue/dialog'
import Button from 'primevue/button'
import InputText from 'primevue/inputtext'
import Textarea from 'primevue/textarea'
import FormField from '@/components/FormField.vue'
import ThaiDateInput from '@/components/ThaiDateInput.vue'
import { useNotify } from '@/composables/useNotify'
import { useRecordKpiActual } from '@/queries/useKpi'
import type { KpiDashboardRow } from '@/types/kpi'

const recordedDateInput = useTemplateRef<InstanceType<typeof ThaiDateInput>>('recordedDateInput')

const props = defineProps<{ visible: boolean; target: KpiDashboardRow | null }>()
const emit = defineEmits<{ 'update:visible': [value: boolean] }>()

const notify = useNotify()
const mutation = useRecordKpiActual()

const actualValue = ref('')
const recordedDate = ref(todayYmd())
const remarks = ref('')
const sourceReference = ref('')
const errors = reactive<Record<string, string | undefined>>({})
const serverError = ref<string | null>(null)

const schema = z.object({
  actual_value: z
    .string()
    .trim()
    .min(1, 'กรุณาระบุผลการดำเนินงาน')
    .refine(
      (value) => /^\d+(\.\d+)?$/.test(value) && Number.isFinite(Number(value)),
      'ต้องเป็นตัวเลขตั้งแต่ 0 ขึ้นไป',
    ),
  recorded_date: z
    .string()
    .regex(/^\d{4}-\d{2}-\d{2}$/, 'กรุณาเลือกวันที่บันทึกผล'),
  remarks: z.string(),
  source_reference: z.string().max(255, 'แหล่งอ้างอิงต้องไม่เกิน 255 ตัวอักษร'),
})

function clearErrors(): void {
  for (const key of Object.keys(errors)) delete errors[key]
  serverError.value = null
}

function reset(): void {
  actualValue.value = ''
  recordedDate.value = todayYmd()
  remarks.value = ''
  sourceReference.value = ''
  clearErrors()
}

watch(
  () => props.visible,
  (open) => {
    if (open) reset()
  },
)

function todayYmd(): string {
  const date = new Date()
  const year = date.getFullYear()
  const month = String(date.getMonth() + 1).padStart(2, '0')
  const day = String(date.getDate()).padStart(2, '0')
  return `${year}-${month}-${day}`
}

async function onSubmit(): Promise<void> {
  if (!props.target || !recordedDateInput.value?.commitDraft()) return
  clearErrors()

  const parsed = schema.safeParse({
    actual_value: actualValue.value,
    recorded_date: recordedDate.value,
    remarks: remarks.value,
    source_reference: sourceReference.value,
  })
  if (!parsed.success) {
    for (const issue of parsed.error.issues) {
      const field = String(issue.path[0] ?? 'actual_value')
      errors[field] ??= issue.message
    }
    return
  }

  try {
    await mutation.mutateAsync({
      kpi_target_id: props.target.id,
      actual_value: parsed.data.actual_value,
      recorded_date: parsed.data.recorded_date,
      remarks: parsed.data.remarks.trim() || null,
      source_reference: parsed.data.source_reference.trim() || null,
    })
    notify.success('บันทึกผลการดำเนินงานสำเร็จ')
    emit('update:visible', false)
  } catch (e: unknown) {
    serverError.value = e instanceof Error ? e.message : 'เกิดข้อผิดพลาด'
  }
}
</script>

<template>
  <Dialog
    :visible="props.visible"
    modal
    header="บันทึกผลการดำเนินงาน KPI"
    class="w-full max-w-md"
    @update:visible="(value: boolean) => emit('update:visible', value)"
  >
    <form class="space-y-4" @submit.prevent="onSubmit">
      <p v-if="props.target" class="text-sm text-dark-muted">
        {{ props.target.kpi_name_th }}
        <span class="text-xs">(เป้าหมาย {{ props.target.target_value }} {{ props.target.unit || '' }})</span>
      </p>

      <p v-if="serverError" class="rounded-lg border border-red-800 bg-red-950/40 px-3 py-2 text-sm text-red-300" role="alert">
        {{ serverError }}
      </p>

      <FormField id="kpi-actual-value" label="ผลการดำเนินงาน" :error="errors.actual_value">
        <InputText
          id="kpi-actual-value"
          v-model.trim="actualValue"
          inputmode="decimal"
          :invalid="!!errors.actual_value"
          :aria-describedby="errors.actual_value ? 'kpi-actual-value-error' : undefined"
          fluid
        />
      </FormField>

      <FormField id="kpi-actual-date" label="วันที่บันทึกผล" :error="errors.recorded_date">
        <ThaiDateInput
          ref="recordedDateInput"
          input-id="kpi-actual-date"
          v-model="recordedDate"
          :invalid="!!errors.recorded_date"
          :aria-describedby="errors.recorded_date ? 'kpi-actual-date-error' : undefined"
        />
      </FormField>

      <FormField id="kpi-actual-remarks" label="หมายเหตุ">
        <Textarea id="kpi-actual-remarks" v-model.trim="remarks" rows="3" fluid />
      </FormField>

      <FormField id="kpi-actual-source" label="แหล่งอ้างอิง" :error="errors.source_reference">
        <InputText
          id="kpi-actual-source"
          v-model.trim="sourceReference"
          maxlength="255"
          :invalid="!!errors.source_reference"
          :aria-describedby="errors.source_reference ? 'kpi-actual-source-error' : undefined"
          fluid
        />
      </FormField>

      <div class="flex justify-end gap-2 pt-2">
        <Button label="ยกเลิก" severity="secondary" text :disabled="mutation.isPending.value" @click="emit('update:visible', false)" />
        <Button type="submit" label="บันทึกผล" :loading="mutation.isPending.value" />
      </div>
    </form>
  </Dialog>
</template>
