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
  buildUnitTree,
  canHaveSubUnits,
  flattenUnitTree,
  countOpenSubUnits,
  isActiveOrganization,
  isSubUnit,
  nextSortOrder,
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
  () => `${props.unit ? 'แก้ไข' : 'เพิ่ม'}${isDivisionLevel.value ? 'กอง/สำนัก' : 'หน่วยย่อย'}`,
)

const typeOptions = computed(() => {
  const types = isDivisionLevel.value ? DIVISION_TYPES : SUB_UNIT_TYPES
  const current = props.unit?.org_type
  const offered = current && !types.includes(current) ? [current, ...types] : types
  return offered.map((value) => ({ value, label: ORG_TYPE_LABELS[value] ?? value }))
})

const parentOptions = computed(() => {
  // The current parent stays selectable even when closed, so the field is never blank.
  const currentParentId = props.unit ? props.unit.parent_id : props.parentId
  const selectable = (row: Organization): boolean => row.id === currentParentId || isActiveOrganization(row)

  if (isDivisionLevel.value) {
    return props.rows
      .filter((row) => row.org_type === 'department' && selectable(row))
      .map((row) => ({ value: row.id, label: row.name_th }))
  }
  if (props.departmentId === null) return []
  const tree = buildUnitTree(props.rows, props.departmentId, { includeInactive: true })
  const names = new Map(props.rows.map((row) => [row.id, row.name_th]))
  return flattenUnitTree(tree, props.unit?.id)
    .map((node) => node.data)
    .filter((row) => canHaveSubUnits(row) && selectable(row))
    .map((row) => ({
      value: row.id,
      // Sub-unit names repeat across กอง, so a sub-unit parent shows its own parent too.
      label: isSubUnit(row) ? `${names.get(row.parent_id ?? 0)} / ${row.name_th}` : row.name_th,
    }))
})

const schema = toTypedSchema(
  z.object({
    code: z.string({ required_error: 'กรุณาระบุรหัส' }).min(1, 'กรุณาระบุรหัส').max(50, 'รหัสต้องไม่เกิน 50 ตัวอักษร'),
    name_th: z
      .string({ required_error: 'กรุณาระบุชื่อหน่วยงาน' })
      .min(1, 'กรุณาระบุชื่อหน่วยงาน')
      .max(255, 'ชื่อต้องไม่เกิน 255 ตัวอักษร'),
    abbreviation: z.string().max(100, 'ชื่อย่อต้องไม่เกิน 100 ตัวอักษร').optional(),
    parent_id: z.number({ required_error: 'กรุณาเลือกต้นสังกัด', invalid_type_error: 'กรุณาเลือกต้นสังกัด' }),
    org_type: z.string({ required_error: 'กรุณาเลือกประเภท' }).min(1, 'กรุณาเลือกประเภท'),
    sort_order: z.coerce.number().int('ลำดับต้องเป็นจำนวนเต็ม').min(0, 'ลำดับต้องไม่น้อยกว่า 0'),
    is_active: z.boolean().optional(),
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

function defaultType(parentId: number | null): string {
  if (isDivisionLevel.value) return 'division'
  return props.rows.find((row) => row.id === parentId)?.org_type === 'province' ? 'office' : 'section'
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

async function save(write: () => Promise<unknown>, parentId: number, success: string, detail?: string): Promise<void> {
  try {
    await write()
    notify.success(success, detail)
    visible.value = false
    emit('saved', parentId)
  } catch (e: unknown) {
    notify.failure('บันทึกไม่สำเร็จ', e)
  }
}

const onSave = handleSubmit(async ({ is_active: active, abbreviation: abbr, ...fields }) => {
  const unit = props.unit
  if (!unit) {
    const data = { ...fields, abbreviation: abbr || undefined }
    return save(() => createMutation.mutateAsync(data), fields.parent_id, 'เพิ่มกอง/สำนักสำเร็จ')
  }

  const closes = !active && isActiveOrganization(unit)
  const openSubUnits = closes ? countOpenSubUnits(props.rows, unit.id) : 0
  const data = { ...fields, abbreviation: abbr ?? '', is_active: active }
  const update = () =>
    save(
      () => updateMutation.mutateAsync({ id: unit.id, data }),
      fields.parent_id,
      'แก้ไขกอง/สำนักสำเร็จ',
      openSubUnits ? 'ปิดหน่วยย่อยที่อยู่ใต้ลงไปทั้งหมดด้วยแล้ว' : undefined,
    )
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

      <FormField id="unit-parent" labelled-by label="ต้นสังกัด" :error="errors.parent_id">
        <Select
          :model-value="parent"
          label-id="unit-parent"
          aria-labelledby="unit-parent-label"
          :options="parentOptions"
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
          v-model="orgType"
          label-id="unit-type"
          aria-labelledby="unit-type-label"
          :options="typeOptions"
          option-label="label"
          option-value="value"
          fluid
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
