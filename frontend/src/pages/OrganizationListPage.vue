<script setup lang="ts">
import { Plus } from '@lucide/vue'
import { ref, computed } from 'vue'
import { useForm } from 'vee-validate'
import { toTypedSchema } from '@vee-validate/zod'
import { z } from 'zod'
import { useToast } from 'primevue/usetoast'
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
import { useDeleteConfirm } from '@/composables/useDeleteConfirm'
import type { Organization } from '@/types/organization'
import {
  useOrganizationPage,
  useCreateOrganization,
  useUpdateOrganization,
  useDeleteOrganization,
} from '@/queries/useOrganizations'

const toast = useToast()
const confirmDelete = useDeleteConfirm()

const page = ref(1)
const perPage = 10
const { data: organizationPage, isLoading, isError, error } = useOrganizationPage(page, perPage)
const organizations = computed(() => organizationPage.value?.rows ?? [])
const totalOrganizations = computed(() => organizationPage.value?.total ?? 0)
// PrimeVue pages are 0-based; the API contract is 1-based.
function onPage(event: { page: number }): void {
  page.value = event.page + 1
}
const createMutation = useCreateOrganization()
const updateMutation = useUpdateOrganization()
const deleteMutation = useDeleteOrganization()

// Same labels as legacy Organization::getTypeLabels()
const ORG_TYPE_LABELS: Record<string, string> = {
  ministry: 'กระทรวง',
  department: 'กรม',
  division: 'กอง/สำนัก',
  section: 'กลุ่มงาน',
  province: 'จังหวัด',
  office: 'ส่วนราชการ',
}
const orgTypeOptions = Object.entries(ORG_TYPE_LABELS).map(([value, label]) => ({ value, label }))

const showDialog = ref(false)
const editingId = ref<number | null>(null)
const dialogTitle = computed(() => (editingId.value ? 'แก้ไขหน่วยงาน' : 'เพิ่มหน่วยงาน'))
const saving = computed(() => createMutation.isPending.value || updateMutation.isPending.value)

const schema = toTypedSchema(
  z.object({
    code: z.string({ required_error: 'กรุณาระบุรหัสหน่วยงาน' }).min(1, 'กรุณาระบุรหัสหน่วยงาน').max(50, 'รหัสต้องไม่เกิน 50 ตัวอักษร'),
    name_th: z.string({ required_error: 'กรุณาระบุชื่อหน่วยงาน' }).min(1, 'กรุณาระบุชื่อหน่วยงาน').max(255, 'ชื่อต้องไม่เกิน 255 ตัวอักษร'),
    abbreviation: z.string().optional(),
    org_type: z.string().optional(),
    is_active: z.boolean().optional(),
  }),
)

const { defineField, handleSubmit, errors, resetForm } = useForm({ validationSchema: schema })
const [code] = defineField('code')
const [nameTh] = defineField('name_th')
const [abbreviation] = defineField('abbreviation')
const [orgType] = defineField('org_type')
const [isActive] = defineField('is_active')

function openCreate(): void {
  editingId.value = null
  resetForm({ values: { code: '', name_th: '', abbreviation: '', org_type: undefined, is_active: true } })
  showDialog.value = true
}

function openEdit(org: Organization): void {
  editingId.value = org.id
  resetForm({
    values: {
      code: org.code,
      name_th: org.name_th,
      abbreviation: org.abbreviation ?? '',
      org_type: org.org_type ?? undefined,
      is_active: !!org.is_active,
    },
  })
  showDialog.value = true
}

const onSave = handleSubmit(async (values) => {
  try {
    if (editingId.value) {
      await updateMutation.mutateAsync({ id: editingId.value, data: values })
      toast.add({ severity: 'success', summary: 'แก้ไขหน่วยงานสำเร็จ', life: 3000 })
    } else {
      await createMutation.mutateAsync(values)
      toast.add({ severity: 'success', summary: 'เพิ่มหน่วยงานสำเร็จ', life: 3000 })
    }
    showDialog.value = false
  } catch (e: unknown) {
    const message = e instanceof Error ? e.message : 'เกิดข้อผิดพลาด'
    toast.add({ severity: 'error', summary: 'บันทึกไม่สำเร็จ', detail: message, life: 5000 })
  }
})

function onDelete(org: Organization): void {
  confirmDelete({
    message: `ยืนยันลบหน่วยงาน "${org.name_th}"?`,
    accept: async () => {
      try {
        await deleteMutation.mutateAsync(org.id)
        toast.add({ severity: 'success', summary: 'ลบหน่วยงานสำเร็จ', life: 3000 })
      } catch (e: unknown) {
        const message = e instanceof Error ? e.message : 'เกิดข้อผิดพลาด'
        toast.add({ severity: 'error', summary: 'ลบไม่สำเร็จ', detail: message, life: 5000 })
      }
    },
  })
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

      <Column field="code" header="รหัส" sortable>
        <template #body="{ data }">
          <span class="font-mono text-sm">{{ data.code }}</span>
        </template>
      </Column>
      <Column field="name_th" header="ชื่อหน่วยงาน" sortable>
        <template #body="{ data }">
          <span class="font-medium">{{ data.name_th }}</span>
          <span v-if="data.abbreviation" class="ml-1 text-sm text-dark-muted">({{ data.abbreviation }})</span>
        </template>
      </Column>
      <Column field="org_type" header="ประเภท" sortable>
        <template #body="{ data }">
          {{ data.org_type ? (ORG_TYPE_LABELS[data.org_type] ?? data.org_type) : '-' }}
        </template>
      </Column>
      <Column header="สถานะ">
        <template #body="{ data }">
          <Tag :value="data.is_active ? 'ใช้งาน' : 'ไม่ใช้งาน'" :severity="data.is_active ? 'success' : 'secondary'" />
        </template>
      </Column>
      <Column header="จัดการ" class="text-right">
        <template #body="{ data }">
          <div class="flex justify-end gap-1">
            <Button label="แก้ไข" size="small" text @click="openEdit(data)" />
            <Button label="ลบ" size="small" text severity="danger" @click="onDelete(data)" />
          </div>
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

        <FormField id="org-type" label="ประเภท">
          <Select
            v-model="orgType"
            label-id="org-type"
            :options="orgTypeOptions"
            option-label="label"
            option-value="value"
            placeholder="-- เลือก --"
            show-clear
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
