<script setup lang="ts">
import { Plus } from '@lucide/vue'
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
import ToggleSwitch from 'primevue/toggleswitch'
import PageHeader from '@/components/PageHeader.vue'
import FormField from '@/components/FormField.vue'
import QueryErrorState from '@/components/QueryErrorState.vue'
import ListEmptyState from '@/components/ListEmptyState.vue'
import RowActions from '@/components/RowActions.vue'
import { useDeleteAction } from '@/composables/useDeleteAction'
import { useNotify } from '@/composables/useNotify'
import { ORG_TYPE_LABELS, isActiveOrganization } from '@/lib/organizationTree'
import type { Organization } from '@/types/organization'
import {
  useAllOrganizations,
  useOrganizationPage,
  useCreateOrganization,
  useUpdateOrganization,
  useDeleteOrganization,
} from '@/queries/useOrganizations'

const notify = useNotify()

const page = ref(1)
const perPage = 25
const { data: organizationPage, isLoading, isError, error } = useOrganizationPage(page, perPage)
const organizations = computed(() => organizationPage.value?.rows ?? [])
const totalOrganizations = computed(() => organizationPage.value?.total ?? 0)
// PrimeVue pages are 0-based; the API contract is 1-based.
function onPage(event: { page: number }): void {
  page.value = event.page + 1
}
const createMutation = useCreateOrganization()
const updateMutation = useUpdateOrganization()
const confirmOrganizationDelete = useDeleteAction(useDeleteOrganization(), {
  success: 'ลบหน่วยงานสำเร็จ',
  onDeleted: () => {
    page.value = 1
  },
})

// หน่วยงาน menu holds only กระทรวง and กรม.
const orgTypeOptions = ['ministry', 'department'].map((value) => ({ value, label: ORG_TYPE_LABELS[value] }))

// The paged list can split a กรม from its กระทรวง, so names come from the full list.
const { data: allOrganizations } = useAllOrganizations()
const ministries = computed(() => (allOrganizations.value ?? []).filter((org) => org.org_type === 'ministry'))

function ministryName(org: Organization): string {
  if (org.org_type !== 'department') return '-'
  return ministries.value.find((ministry) => ministry.id === org.parent_id)?.name_th ?? '-'
}

const showDialog = ref(false)
const editingId = ref<number | null>(null)
const togglingId = ref<number | null>(null)
const dialogTitle = computed(() => (editingId.value ? 'แก้ไขหน่วยงาน' : 'เพิ่มหน่วยงาน'))
const editingParentId = ref<number | null>(null)
const saving = computed(() => createMutation.isPending.value || updateMutation.isPending.value)

// A closed กระทรวง stays listed for the กรม that already sits under it.
const ministryOptions = computed(() =>
  ministries.value
    .filter((org) => isActiveOrganization(org) || org.id === editingParentId.value)
    .map((org) => ({ value: org.id, label: org.name_th })),
)

const schema = toTypedSchema(
  z
    .object({
      code: z.string({ required_error: 'กรุณาระบุรหัสหน่วยงาน' }).min(1, 'กรุณาระบุรหัสหน่วยงาน').max(50, 'รหัสต้องไม่เกิน 50 ตัวอักษร'),
      name_th: z.string({ required_error: 'กรุณาระบุชื่อหน่วยงาน' }).min(1, 'กรุณาระบุชื่อหน่วยงาน').max(255, 'ชื่อต้องไม่เกิน 255 ตัวอักษร'),
      abbreviation: z.string().optional(),
      org_type: z.string({ required_error: 'กรุณาเลือกประเภท' }).min(1, 'กรุณาเลือกประเภท'),
      parent_id: z.number().nullable().optional(),
      is_active: z.boolean().optional(),
    })
    .superRefine((values, ctx) => {
      if (values.org_type === 'department' && !values.parent_id) {
        ctx.addIssue({ code: z.ZodIssueCode.custom, path: ['parent_id'], message: 'กรุณาเลือกกระทรวง' })
      }
    }),
)

const { defineField, handleSubmit, errors, resetForm } = useForm({ validationSchema: schema })
const [code] = defineField('code')
const [nameTh] = defineField('name_th')
const [abbreviation] = defineField('abbreviation')
const [orgType] = defineField('org_type')
const [parentMinistryId] = defineField('parent_id')
const [isActive] = defineField('is_active')

function openCreate(): void {
  editingId.value = null
  editingParentId.value = null
  resetForm({
    values: {
      code: '',
      name_th: '',
      abbreviation: '',
      org_type: 'department',
      parent_id: ministryOptions.value.length === 1 ? ministryOptions.value[0].value : null,
      is_active: true,
    },
  })
  showDialog.value = true
}

function openEdit(org: Organization): void {
  editingId.value = org.id
  editingParentId.value = org.parent_id
  resetForm({
    values: {
      code: org.code,
      name_th: org.name_th,
      abbreviation: org.abbreviation ?? '',
      org_type: org.org_type ?? undefined,
      parent_id: org.parent_id,
      is_active: !!org.is_active,
    },
  })
  showDialog.value = true
}

const onSave = handleSubmit(async (values) => {
  // A กระทรวง is a root, whatever the hidden field last held.
  const data = { ...values, parent_id: values.org_type === 'department' ? values.parent_id : null }
  try {
    if (editingId.value) {
      await updateMutation.mutateAsync({ id: editingId.value, data })
      notify.success('แก้ไขหน่วยงานสำเร็จ')
    } else {
      await createMutation.mutateAsync(data)
      notify.success('เพิ่มหน่วยงานสำเร็จ')
    }
    showDialog.value = false
  } catch (e: unknown) {
    notify.failure('บันทึกไม่สำเร็จ', e)
  }
})

function onDelete(org: Organization): void {
  confirmOrganizationDelete(`ยืนยันลบหน่วยงาน "${org.name_th}"?`, org.id)
}

async function toggleActive(org: Organization, nextActive: boolean): Promise<void> {
  togglingId.value = org.id
  await notify.run(updateMutation.mutateAsync({ id: org.id, data: { is_active: nextActive } }), {
    success: nextActive ? 'เปิดใช้งานหน่วยงานแล้ว' : 'ปิดใช้งานหน่วยงานแล้ว',
    error: 'เปลี่ยนสถานะไม่สำเร็จ',
  })
  togglingId.value = null
}
</script>

<template>
  <div>
    <PageHeader title="หน่วยงาน">
      <Button label="เพิ่มหน่วยงาน" @click="openCreate" ><template #icon><Plus aria-hidden="true" class="h-4 w-4 shrink-0" /></template></Button>
    </PageHeader>

    <QueryErrorState v-if="isError" :error="error" />

    <div class="table-scroll" v-else>
    <DataTable
      :value="organizations"
      :loading="isLoading"
      lazy
      paginator
      :rows="perPage"
      :first="(page - 1) * perPage"
      :total-records="totalOrganizations"
      data-key="id"
      class="overflow-hidden rounded-lg border border-dark-border shadow"
      @page="onPage"
    >
      <template #empty>
        <ListEmptyState message="ยังไม่มีข้อมูลหน่วยงาน" />
      </template>

      <Column field="code" header="รหัส">
        <template #body="{ data }">
          <span class="whitespace-nowrap font-mono text-sm">{{ data.code }}</span>
        </template>
      </Column>
      <Column field="name_th" header="ชื่อหน่วยงาน">
        <template #body="{ data }">
          <span class="font-medium">{{ data.name_th }}</span>
          <span v-if="data.abbreviation" class="ml-1 text-sm text-dark-muted">({{ data.abbreviation }})</span>
        </template>
      </Column>
      <Column field="org_type" header="ประเภท">
        <template #body="{ data }">
          {{ data.org_type ? (ORG_TYPE_LABELS[data.org_type] ?? data.org_type) : '-' }}
        </template>
      </Column>
      <Column header="สังกัด">
        <template #body="{ data }">{{ ministryName(data) }}</template>
      </Column>
      <Column header="สถานะ">
        <template #body="{ data }">
          <div class="inline-flex items-center gap-2">
            <ToggleSwitch
              :model-value="!!data.is_active"
              :disabled="togglingId === data.id"
              :aria-label="`สลับสถานะ ${data.name_th}`"
              @update:model-value="(val: boolean) => toggleActive(data, val)"
            />
            <Tag :value="data.is_active ? 'ใช้งาน' : 'ไม่ใช้งาน'" :severity="data.is_active ? 'success' : 'secondary'" />
          </div>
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
        <FormField id="org-code" label="รหัสหน่วยงาน" :error="errors.code">
          <InputText
            id="org-code"
            v-model.trim="code"
            maxlength="50"
            :invalid="!!errors.code"
            :aria-describedby="errors.code ? 'org-code-error' : undefined"
            fluid
          />
        </FormField>

        <FormField id="org-name" label="ชื่อหน่วยงาน" :error="errors.name_th">
          <InputText
            id="org-name"
            v-model.trim="nameTh"
            :invalid="!!errors.name_th"
            :aria-describedby="errors.name_th ? 'org-name-error' : undefined"
            fluid
          />
        </FormField>

        <FormField id="org-abbr" label="ชื่อย่อ">
          <InputText id="org-abbr" v-model.trim="abbreviation" fluid />
        </FormField>

        <FormField id="org-type" labelled-by label="ประเภท" :error="errors.org_type">
          <Select
            v-model="orgType"
            label-id="org-type"
            aria-labelledby="org-type-label"
            :options="orgTypeOptions"
            option-label="label"
            option-value="value"
            placeholder="-- เลือก --"
            fluid
          />
        </FormField>

        <FormField
          v-if="orgType === 'department'"
          id="org-parent"
          labelled-by
          label="กระทรวง"
          :error="errors.parent_id"
        >
          <Select
            v-model="parentMinistryId"
            label-id="org-parent"
            aria-labelledby="org-parent-label"
            :options="ministryOptions"
            option-label="label"
            option-value="value"
            placeholder="-- เลือกกระทรวง --"
            fluid
          />
        </FormField>

        <label v-if="editingId" class="flex items-center gap-2 text-sm">
          <Checkbox v-model="isActive" binary input-id="org-is-active" />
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
