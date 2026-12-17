<script setup lang="ts">
import { ArrowDown, ArrowUp, Plus } from '@lucide/vue'
import { ref, computed } from 'vue'
import { useForm } from 'vee-validate'
import { toTypedSchema } from '@vee-validate/zod'
import { z } from 'zod'
import DataTable from 'primevue/datatable'
import Column from 'primevue/column'
import Dialog from 'primevue/dialog'
import Button from 'primevue/button'
import InputText from 'primevue/inputtext'
import Select from 'primevue/select'
import Checkbox from 'primevue/checkbox'
import Tag from 'primevue/tag'
import PageHeader from '@/components/PageHeader.vue'
import FormField from '@/components/FormField.vue'
import QueryErrorState from '@/components/QueryErrorState.vue'
import ListEmptyState from '@/components/ListEmptyState.vue'
import RowActions from '@/components/RowActions.vue'
import { useDeleteConfirm } from '@/composables/useDeleteConfirm'
import { useNotify } from '@/composables/useNotify'
import type { Division } from '@/types/division'
import {
  useDivisionList,
  useCreateDivision,
  useUpdateDivision,
  useDeleteDivision,
} from '@/queries/useDivisions'

const notify = useNotify()
const confirmDelete = useDeleteConfirm()

const { data: divisions, isLoading, isError, error } = useDivisionList()
const createMutation = useCreateDivision()
const updateMutation = useUpdateDivision()
const deleteMutation = useDeleteDivision()

// Same labels as migration 009 divisions.type enum
const TYPE_LABELS: Record<string, string> = {
  central: 'ส่วนกลาง',
  regional: 'ภูมิภาค',
  provincial: 'จังหวัด',
}
const typeOptions = Object.entries(TYPE_LABELS).map(([value, label]) => ({ value, label }))

const showDialog = ref(false)
const editingId = ref<number | null>(null)
const dialogTitle = computed(() => (editingId.value ? 'แก้ไขกอง/สำนัก' : 'เพิ่มกอง/สำนัก'))
const saving = computed(() => createMutation.isPending.value || updateMutation.isPending.value)

const schema = toTypedSchema(
  z.object({
    code: z.string({ required_error: 'กรุณาระบุรหัส' }).min(1, 'กรุณาระบุรหัส').max(20, 'รหัสต้องไม่เกิน 20 ตัวอักษร'),
    name_th: z.string({ required_error: 'กรุณาระบุชื่อกอง/สำนัก' }).min(1, 'กรุณาระบุชื่อกอง/สำนัก').max(255, 'ชื่อต้องไม่เกิน 255 ตัวอักษร'),
    short_name: z.string().optional(),
    type: z.string().optional(),
    sort_order: z.coerce.number().int('ลำดับต้องเป็นจำนวนเต็ม').min(0, 'ลำดับต้องไม่น้อยกว่า 0').default(0),
    is_active: z.boolean().optional(),
  }),
)

const { defineField, handleSubmit, errors, resetForm } = useForm({ validationSchema: schema })
const [code] = defineField('code')
const [nameTh] = defineField('name_th')
const [shortName] = defineField('short_name')
const [type] = defineField('type')
const [sortOrder] = defineField('sort_order')
const [isActive] = defineField('is_active')

function openCreate(): void {
  editingId.value = null
  resetForm({
    values: {
      code: '',
      name_th: '',
      short_name: '',
      type: 'central',
      sort_order: (divisions.value?.length ?? 0) + 1,
      is_active: true,
    },
  })
  showDialog.value = true
}

function openEdit(division: Division): void {
  editingId.value = division.id
  resetForm({
    values: {
      code: division.code,
      name_th: division.name_th,
      short_name: division.short_name ?? '',
      type: division.type ?? 'central',
      sort_order: division.sort_order ?? 0,
      is_active: !!division.is_active,
    },
  })
  showDialog.value = true
}

const onSave = handleSubmit(async (values) => {
  try {
    if (editingId.value) {
      await updateMutation.mutateAsync({ id: editingId.value, data: values })
      notify.success('แก้ไขกอง/สำนักสำเร็จ')
    } else {
      await createMutation.mutateAsync(values)
      notify.success('เพิ่มกอง/สำนักสำเร็จ')
    }
    showDialog.value = false
  } catch (e: unknown) {
    notify.failure('บันทึกไม่สำเร็จ', e)
  }
})

function onDelete(division: Division): void {
  confirmDelete({
    message: `ยืนยันลบกอง/สำนัก "${division.name_th}"?`,
    accept: async () => {
      try {
        await deleteMutation.mutateAsync(division.id)
        notify.success('ลบกอง/สำนักสำเร็จ')
      } catch (e: unknown) {
        notify.failure('ลบไม่สำเร็จ', e)
      }
    },
  })
}

async function moveOrder(divisionId: number, direction: -1 | 1): Promise<void> {
  const list = divisions.value ?? []
  const index = list.findIndex((d) => d.id === divisionId)
  const current = list[index]
  const target = list[index + direction]
  if (index < 0 || !current || !target) return

  const currentOrder = current.sort_order ?? index + 1
  const targetOrder = target.sort_order ?? index + direction + 1
  const updates: Array<{ id: number; sort_order: number }> = []

  if (currentOrder !== targetOrder) {
    updates.push(
      { id: current.id, sort_order: targetOrder },
      { id: target.id, sort_order: currentOrder },
    )
  } else if (direction === -1) {
    if (currentOrder > 0) {
      updates.push({ id: current.id, sort_order: currentOrder - 1 })
    } else {
      updates.push({ id: target.id, sort_order: 1 })
    }
  } else {
    updates.push({ id: current.id, sort_order: currentOrder + 1 })
  }

  try {
    await Promise.all(
      updates.map((u) => updateMutation.mutateAsync({ id: u.id, data: { sort_order: u.sort_order } })),
    )
    notify.success('จัดลำดับกอง/สำนักสำเร็จ')
  } catch (e: unknown) {
    notify.failure('จัดลำดับไม่สำเร็จ', e)
  }
}

const activeSortField = ref<string | null>(null)
const activeSortDir = ref<number | null>(null)
const isCustomSorted = computed(
  () => activeSortField.value !== null && !(activeSortField.value === 'sort_order' && activeSortDir.value === 1),
)

function onTableSort(event: { sortField?: string | ((item: unknown) => string); sortOrder?: number | null }): void {
  activeSortField.value = typeof event.sortField === 'string' ? event.sortField : null
  activeSortDir.value = event.sortOrder ?? null
}

function divisionIndex(id: number): number {
  return (divisions.value ?? []).findIndex((d) => d.id === id)
}
</script>

<template>
  <div>
    <PageHeader title="กอง/สำนัก">
      <Button label="เพิ่มกอง/สำนัก" @click="openCreate" ><template #icon><Plus aria-hidden="true" class="h-4 w-4 shrink-0" /></template></Button>
    </PageHeader>

    <QueryErrorState v-if="isError" :error="error" />

    <div class="table-scroll" v-else>
    <DataTable
      :value="divisions ?? []"
      :loading="isLoading"
      paginator
      :rows="25"
      data-key="id"
      class="overflow-hidden rounded-lg border border-dark-border shadow"
      @sort="onTableSort"
    >
      <template #empty>
        <ListEmptyState message="ยังไม่มีข้อมูลกอง/สำนัก" />
      </template>

      <Column field="sort_order" header="ลำดับ" sortable class="w-28 text-center">
        <template #body="{ data }">
          <div class="inline-flex items-center gap-1">
            <span class="w-6 text-center font-mono text-sm">{{ data.sort_order ?? 0 }}</span>
            <Button
              text
              rounded
              size="small"
              aria-label="เลื่อนขึ้น"
              :disabled="isCustomSorted || divisionIndex(data.id) <= 0 || saving"
              @click="moveOrder(data.id, -1)"
            >
              <template #icon><ArrowUp aria-hidden="true" class="h-3.5 w-3.5" /></template>
            </Button>
            <Button
              text
              rounded
              size="small"
              aria-label="เลื่อนลง"
              :disabled="isCustomSorted || divisionIndex(data.id) < 0 || divisionIndex(data.id) >= (divisions?.length ?? 0) - 1 || saving"
              @click="moveOrder(data.id, 1)"
            >
              <template #icon><ArrowDown aria-hidden="true" class="h-3.5 w-3.5" /></template>
            </Button>
          </div>
        </template>
      </Column>

      <Column field="code" header="รหัส" sortable>
        <template #body="{ data }">
          <span class="font-mono text-sm">{{ data.code }}</span>
        </template>
      </Column>
      <Column field="name_th" header="ชื่อกอง/สำนัก" sortable>
        <template #body="{ data }">
          <span class="font-medium">{{ data.name_th }}</span>
          <span v-if="data.short_name" class="ml-1 text-sm text-dark-muted">({{ data.short_name }})</span>
        </template>
      </Column>
      <Column field="type" header="ประเภท" sortable>
        <template #body="{ data }">
          {{ data.type ? (TYPE_LABELS[data.type] ?? data.type) : '-' }}
        </template>
      </Column>
      <Column header="สถานะ">
        <template #body="{ data }">
          <Tag :value="data.is_active ? 'ใช้งาน' : 'ไม่ใช้งาน'" :severity="data.is_active ? 'success' : 'secondary'" />
        </template>
      </Column>
      <Column header="จัดการ" class="text-right">
        <template #body="{ data }">
          <RowActions @edit="openEdit(data)" @delete="onDelete(data)" />
        </template>
      </Column>
    </DataTable>
    </div>

    <Dialog v-model:visible="showDialog" :header="dialogTitle" modal class="w-full max-w-md">
      <form class="space-y-4" @submit.prevent="onSave">
        <FormField id="div-code" label="รหัส" :error="errors.code">
          <InputText
            id="div-code"
            v-model.trim="code"
            maxlength="20"
            :invalid="!!errors.code"
            :aria-describedby="errors.code ? 'div-code-error' : undefined"
            fluid
          />
        </FormField>

        <FormField id="div-name" label="ชื่อกอง/สำนัก" :error="errors.name_th">
          <InputText
            id="div-name"
            v-model.trim="nameTh"
            :invalid="!!errors.name_th"
            :aria-describedby="errors.name_th ? 'div-name-error' : undefined"
            fluid
          />
        </FormField>

        <FormField id="div-short" label="ชื่อย่อ">
          <InputText id="div-short" v-model.trim="shortName" fluid />
        </FormField>

        <FormField id="div-type" label="ประเภท">
          <Select
            v-model="type"
            label-id="div-type"
            :options="typeOptions"
            option-label="label"
            option-value="value"
            placeholder="-- เลือก --"
            fluid
          />
        </FormField>

        <FormField id="div-sort-order" label="ลำดับการแสดงผล" :error="errors.sort_order">
          <InputText
            id="div-sort-order"
            :model-value="String(sortOrder ?? 0)"
            type="number"
            min="0"
            step="1"
            :invalid="!!errors.sort_order"
            :aria-describedby="errors.sort_order ? 'div-sort-order-error' : undefined"
            fluid
            @update:model-value="sortOrder = Number($event)"
          />
        </FormField>

        <label v-if="editingId" class="flex items-center gap-2 text-sm">
          <Checkbox v-model="isActive" binary input-id="div-is-active" />
          ใช้งาน
        </label>

        <div class="flex justify-end gap-2 pt-2">
          <Button label="ยกเลิก" severity="secondary" text :disabled="saving" @click="showDialog = false" />
          <Button type="submit" label="บันทึก" :loading="saving" />
        </div>
      </form>
    </Dialog>
  </div>
</template>
