<script setup lang="ts">
import { computed, watch } from 'vue'
import { useForm } from 'vee-validate'
import { toTypedSchema } from '@vee-validate/zod'
import { z } from 'zod'
import Dialog from 'primevue/dialog'
import Button from 'primevue/button'
import InputText from 'primevue/inputtext'
import Select from 'primevue/select'
import Checkbox from 'primevue/checkbox'
import FormField from '@/components/FormField.vue'
import { useCloseUnitConfirm } from '@/composables/useCloseUnitConfirm'
import { useNotify } from '@/composables/useNotify'
import {
  DIVISION_TYPES,
  ORG_TYPE_LABELS,
  SUB_UNIT_TYPES,
  TOP_TYPES,
  countOpenSubUnits,
  isActiveOrganization,
  isSubUnit,
  needsParent,
  nextSortOrder,
  parentAfterTypeChange,
  parentOptions,
} from '@/lib/organizationTree'
import { useCreateOrganization, useUpdateOrganization } from '@/queries/useOrganizations'
import type { Organization } from '@/types/organization'

const props = defineProps<{
  rows: Organization[]
  departmentId: number | null
  /** The unit being edited; null to create one. */
  unit: Organization | null
  /** Parent of a new unit. */
  parentId: number | null
}>()
const visible = defineModel<boolean>('visible', { required: true })
const emit = defineEmits<{ saved: [parentId: number] }>()

const notify = useNotify()
const confirmCloseUnit = useCloseUnitConfirm()
const createMutation = useCreateOrganization()
const updateMutation = useUpdateOrganization()
const saving = computed(() => createMutation.isPending.value || updateMutation.isPending.value)

const isDivisionLevel = computed(() =>
  props.unit ? DIVISION_TYPES.includes(props.unit.org_type ?? '') : props.parentId === props.departmentId,
)
const title = computed(
  () => `${props.unit ? 'แก้ไข' : 'เพิ่ม'}${isDivisionLevel.value ? 'สำนัก/กอง' : 'หน่วยย่อย'}`,
)

// A new unit starts at the level of the button pressed; an existing one can move to any level.
const typeOptions = computed(() => {
  const types = props.unit ? Object.keys(ORG_TYPE_LABELS) : isDivisionLevel.value ? DIVISION_TYPES : SUB_UNIT_TYPES
  return types.map((value) => ({ value, label: ORG_TYPE_LABELS[value] }))
})

const schema = toTypedSchema(
  z
    .object({
      code: z.string({ required_error: 'กรุณาระบุรหัส' }).min(1, 'กรุณาระบุรหัส').max(50, 'รหัสต้องไม่เกิน 50 ตัวอักษร'),
      name_th: z
        .string({ required_error: 'กรุณาระบุชื่อหน่วยงาน' })
        .min(1, 'กรุณาระบุชื่อหน่วยงาน')
        .max(255, 'ชื่อต้องไม่เกิน 255 ตัวอักษร'),
      abbreviation: z.string().max(100, 'ชื่อย่อต้องไม่เกิน 100 ตัวอักษร').optional(),
      parent_id: z.number().nullable().optional(),
      org_type: z.string({ required_error: 'กรุณาเลือกประเภท' }).min(1, 'กรุณาเลือกประเภท'),
      sort_order: z.coerce.number().int('ลำดับต้องเป็นจำนวนเต็ม').min(0, 'ลำดับต้องไม่น้อยกว่า 0'),
      is_active: z.boolean().optional(),
    })
    .superRefine((values, ctx) => {
      if (needsParent(values.org_type) && !values.parent_id) {
        ctx.addIssue({ code: z.ZodIssueCode.custom, path: ['parent_id'], message: 'กรุณาเลือกต้นสังกัด' })
      }
    }),
)

const { defineField, handleSubmit, errors, resetForm } = useForm({ validationSchema: schema })
const [code] = defineField('code')
const [nameTh] = defineField('name_th')
const [abbreviation] = defineField('abbreviation')
const [parent] = defineField('parent_id')
const [orgType] = defineField('org_type')
const [sortOrder] = defineField('sort_order')
const [isActive] = defineField('is_active')

const parentChoices = computed(() =>
  parentOptions(props.rows, orgType.value ?? '', {
    unit: props.unit,
    currentParentId: props.unit ? props.unit.parent_id : props.parentId,
    departmentId: props.departmentId,
  }),
)

function defaultType(parentId: number | null): string {
  if (isDivisionLevel.value) return 'division'
  const owner = props.rows.find((row) => row.id === parentId)
  // A provincial office's sub-units are its branches; province_code marks an office.
  const isOffice = !!owner && !isSubUnit(owner) && (owner.org_type === 'province' || !!owner.province_code)
  return isOffice ? 'office' : 'section'
}

function initialValues() {
  const { unit, parentId } = props
  if (unit) {
    return {
      code: unit.code,
      name_th: unit.name_th,
      abbreviation: unit.abbreviation ?? '',
      parent_id: unit.parent_id ?? undefined,
      org_type: unit.org_type ?? undefined,
      sort_order: unit.sort_order ?? 0,
      is_active: isActiveOrganization(unit),
    }
  }
  return {
    code: '',
    name_th: '',
    abbreviation: '',
    parent_id: parentId ?? undefined,
    org_type: defaultType(parentId),
    sort_order: parentId === null ? 1 : nextSortOrder(props.rows, parentId),
    is_active: true,
  }
}

watch(
  visible,
  (open) => {
    if (open) resetForm({ values: initialValues() })
  },
  { immediate: true },
)

function onParentChange(id: number): void {
  parent.value = id
  if (props.unit) return
  sortOrder.value = nextSortOrder(props.rows, id)
  if (!isDivisionLevel.value) orgType.value = defaultType(id)
}

function onTypeChange(type: string): void {
  orgType.value = type
  if (!props.unit) return
  parent.value = parentAfterTypeChange(props.rows, props.unit, parentChoices.value, parent.value)
}

async function save(write: () => Promise<unknown>, parentId: number | null, success: string, detail?: string): Promise<void> {
  try {
    await write()
    notify.success(success, detail)
    visible.value = false
    if (parentId !== null) emit('saved', parentId)
  } catch (e: unknown) {
    notify.failure('บันทึกไม่สำเร็จ', e)
  }
}

const onSave = handleSubmit(async ({ is_active: active, abbreviation: abbr, ...values }) => {
  // A กระทรวง is a root, whatever the hidden field last held.
  const fields = { ...values, parent_id: needsParent(values.org_type) ? (values.parent_id ?? null) : null }
  const unit = props.unit
  if (!unit) {
    const data = { ...fields, abbreviation: abbr || undefined }
    return save(() => createMutation.mutateAsync(data), fields.parent_id, 'เพิ่มสำนัก/กองสำเร็จ')
  }

  const closes = !active && isActiveOrganization(unit)
  const openSubUnits = closes ? countOpenSubUnits(props.rows, unit.id) : 0
  const data = { ...fields, abbreviation: abbr ?? '', is_active: active }
  const detail = TOP_TYPES.includes(fields.org_type)
    ? 'ย้ายไปอยู่ในเมนูหน่วยงานแล้ว'
    : openSubUnits
      ? 'ปิดหน่วยย่อยที่อยู่ใต้ลงไปทั้งหมดด้วยแล้ว'
      : undefined
  const update = () =>
    save(() => updateMutation.mutateAsync({ id: unit.id, data }), fields.parent_id, 'แก้ไขสำนัก/กองสำเร็จ', detail)
  if (closes) confirmCloseUnit(unit.name_th, openSubUnits, update)
  else await update()
})
</script>

<template>
  <Dialog v-model:visible="visible" :header="title" modal class="w-full max-w-md">
    <form class="space-y-4" @submit.prevent="onSave">
      <FormField id="unit-code" label="รหัส" :error="errors.code">
        <InputText
          id="unit-code"
          v-model.trim="code"
          maxlength="50"
          :invalid="!!errors.code"
          :aria-describedby="errors.code ? 'unit-code-error' : undefined"
          fluid
        />
      </FormField>

      <FormField id="unit-name" label="ชื่อหน่วยงาน" :error="errors.name_th">
        <InputText
          id="unit-name"
          v-model.trim="nameTh"
          maxlength="255"
          :invalid="!!errors.name_th"
          :aria-describedby="errors.name_th ? 'unit-name-error' : undefined"
          fluid
        />
      </FormField>

      <FormField id="unit-abbr" label="ชื่อย่อ" :error="errors.abbreviation">
        <InputText id="unit-abbr" v-model.trim="abbreviation" maxlength="100" fluid />
      </FormField>

      <FormField v-if="needsParent(orgType)" id="unit-parent" labelled-by label="ต้นสังกัด" :error="errors.parent_id">
        <Select
          :model-value="parent"
          label-id="unit-parent"
          aria-labelledby="unit-parent-label"
          :options="parentChoices"
          option-label="label"
          option-value="value"
          placeholder="-- เลือก --"
          filter
          fluid
          @update:model-value="onParentChange"
        />
      </FormField>

      <FormField id="unit-type" labelled-by label="ประเภท" :error="errors.org_type">
        <Select
          :model-value="orgType"
          label-id="unit-type"
          aria-labelledby="unit-type-label"
          :options="typeOptions"
          option-label="label"
          option-value="value"
          fluid
          @update:model-value="onTypeChange"
        />
      </FormField>

      <FormField id="unit-sort-order" label="ลำดับการแสดงผล" :error="errors.sort_order">
        <InputText
          id="unit-sort-order"
          :model-value="String(sortOrder ?? 0)"
          type="number"
          min="0"
          step="1"
          :invalid="!!errors.sort_order"
          :aria-describedby="errors.sort_order ? 'unit-sort-order-error' : undefined"
          fluid
          @update:model-value="sortOrder = Number($event)"
        />
      </FormField>

      <label v-if="unit" class="flex items-center gap-2 text-sm">
        <Checkbox v-model="isActive" binary input-id="unit-is-active" />
        ใช้งาน
      </label>

      <div class="flex justify-end gap-2 pt-2">
        <Button label="ยกเลิก" severity="secondary" text :disabled="saving" @click="visible = false" />
        <Button type="submit" label="บันทึก" :loading="saving" />
      </div>
    </form>
  </Dialog>
</template>
