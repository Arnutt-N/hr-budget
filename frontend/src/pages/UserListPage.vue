<script setup lang="ts">
import { ref, computed } from 'vue'
import { Plus, Shield } from '@lucide/vue'
import { useRouter } from 'vue-router'
import { useForm } from 'vee-validate'
import { toTypedSchema } from '@vee-validate/zod'
import { z } from 'zod'
import { useToast } from 'primevue/usetoast'
import DataTable from 'primevue/datatable'
import Column from 'primevue/column'
import Dialog from 'primevue/dialog'
import Button from 'primevue/button'
import InputText from 'primevue/inputtext'
import Password from 'primevue/password'
import Select from 'primevue/select'
import Checkbox from 'primevue/checkbox'
import Tag from 'primevue/tag'
import PageHeader from '@/components/PageHeader.vue'
import FormField from '@/components/FormField.vue'
import QueryErrorState from '@/components/QueryErrorState.vue'
import ListEmptyState from '@/components/ListEmptyState.vue'
import { useDeleteConfirm } from '@/composables/useDeleteConfirm'
import type { User, UpdateUser } from '@/types/user'
import { useUserPage, useCreateUser, useUpdateUser, useDeleteUser } from '@/queries/useUsers'
import { useAuthStore } from '@/stores/auth'
import { useMyPermissions } from '@/queries/usePermissions'

const toast = useToast()
const confirmDelete = useDeleteConfirm()
const router = useRouter()
const auth = useAuthStore()
const { data: myPermissions } = useMyPermissions()

const page = ref(1)
const perPage = 10
const { data: userPage, isLoading, isError, error } = useUserPage(page, perPage)
const users = computed(() => userPage.value?.rows ?? [])
const totalUsers = computed(() => userPage.value?.total ?? 0)
// PrimeVue pages are 0-based; the API contract is 1-based.
function onPage(event: { page: number }): void {
  page.value = event.page + 1
}
const createMutation = useCreateUser()
const updateMutation = useUpdateUser()
const deleteMutation = useDeleteUser()

const isSuperAdmin = computed(
  () => auth.user?.role === 'admin' || myPermissions.value?.is_super_admin === true,
)
const roleOptions = computed(() => (isSuperAdmin.value ? ['admin', 'editor', 'viewer'] : ['editor', 'viewer']))

const showDialog = ref(false)
const editingId = ref<number | null>(null)
const dialogTitle = computed(() => (editingId.value ? 'แก้ไขผู้ใช้' : 'เพิ่มผู้ใช้'))
const saving = computed(() => createMutation.isPending.value || updateMutation.isPending.value)

// Password is required on create only — on edit, leaving it blank keeps the old one
const schema = toTypedSchema(
  z
    .object({
      email: z.string({ required_error: 'กรุณากรอกอีเมล' }).min(1, 'กรุณากรอกอีเมล').email('รูปแบบอีเมลไม่ถูกต้อง'),
      password: z.string().optional(),
      name: z.string({ required_error: 'กรุณากรอกชื่อ' }).min(1, 'กรุณากรอกชื่อ'),
      role: z.string({ required_error: 'กรุณาเลือกบทบาท' }).min(1, 'กรุณาเลือกบทบาท'),
      department: z.string().optional(),
      is_active: z.boolean().optional(),
    })
    .superRefine((data, ctx) => {
      if (!editingId.value && !data.password) {
        ctx.addIssue({ code: z.ZodIssueCode.custom, path: ['password'], message: 'กรุณากรอกรหัสผ่าน' })
      }
      if (data.password && data.password.length > 0 && data.password.length < 8) {
        ctx.addIssue({ code: z.ZodIssueCode.custom, path: ['password'], message: 'รหัสผ่านต้องมีอย่างน้อย 8 ตัวอักษร' })
      }
    }),
)

const { defineField, handleSubmit, errors, resetForm } = useForm({ validationSchema: schema })
const [email] = defineField('email')
const [password] = defineField('password')
const [name] = defineField('name')
const [role] = defineField('role')
const [department] = defineField('department')
const [isActive] = defineField('is_active')

function openCreate(): void {
  editingId.value = null
  resetForm({ values: { email: '', password: '', name: '', role: 'viewer', department: '', is_active: true } })
  showDialog.value = true
}

function openEdit(user: User): void {
  editingId.value = user.id
  resetForm({
    values: {
      email: user.email,
      password: '',
      name: user.name,
      role: user.role,
      department: user.department ?? '',
      is_active: !!user.is_active,
    },
  })
  showDialog.value = true
}

const onSave = handleSubmit(async (values) => {
  try {
    if (editingId.value) {
      // Never send an empty password on update — omit the key entirely
      const { password: pwd, ...rest } = values
      const data: UpdateUser = pwd ? { ...rest, password: pwd } : rest
      await updateMutation.mutateAsync({ id: editingId.value, data })
      toast.add({ severity: 'success', summary: 'แก้ไขผู้ใช้สำเร็จ', life: 3000 })
    } else {
      await createMutation.mutateAsync({ ...values, password: values.password ?? '' })
      toast.add({ severity: 'success', summary: 'เพิ่มผู้ใช้สำเร็จ', life: 3000 })
    }
    showDialog.value = false
  } catch (e: unknown) {
    const message = e instanceof Error ? e.message : 'เกิดข้อผิดพลาด'
    toast.add({ severity: 'error', summary: 'บันทึกไม่สำเร็จ', detail: message, life: 5000 })
  }
})

function onDelete(user: User): void {
  confirmDelete({
    message: `ยืนยันลบผู้ใช้ "${user.name}"?`,
    accept: async () => {
      try {
        await deleteMutation.mutateAsync(user.id)
        toast.add({ severity: 'success', summary: 'ลบผู้ใช้สำเร็จ', life: 3000 })
      } catch (e: unknown) {
        const message = e instanceof Error ? e.message : 'เกิดข้อผิดพลาด'
        toast.add({ severity: 'error', summary: 'ลบไม่สำเร็จ', detail: message, life: 5000 })
      }
    },
  })
}

function roleSeverity(r: string): string {
  if (r === 'admin') return 'danger'
  if (r === 'editor') return 'info'
  return 'secondary'
}
</script>

<template>
  <div>
    <PageHeader title="จัดการผู้ใช้">
      <Button label="เพิ่มผู้ใช้" @click="openCreate">
        <template #icon><Plus aria-hidden="true" class="h-4 w-4 shrink-0" /></template>
      </Button>
    </PageHeader>

    <QueryErrorState v-if="isError" :error="error" />

    <div class="table-scroll" v-else>
    <DataTable
      :value="users"
      :loading="isLoading"
      lazy
      paginator
      :rows="perPage"
      :first="(page - 1) * perPage"
      :total-records="totalUsers"
      data-key="id"
      class="overflow-hidden rounded-lg border border-dark-border shadow"
      @page="onPage"
    >
      <template #empty>
        <ListEmptyState message="ยังไม่มีข้อมูลผู้ใช้" />
      </template>

      <Column field="email" header="อีเมล" sortable>
        <template #body="{ data }">
          <span class="text-sm">{{ data.email }}</span>
        </template>
      </Column>
      <Column field="name" header="ชื่อ" sortable>
        <template #body="{ data }">
          <span class="font-medium">{{ data.name }}</span>
        </template>
      </Column>
      <Column field="role" header="บทบาท" sortable>
        <template #body="{ data }">
          <Tag :value="data.role" :severity="roleSeverity(data.role)" />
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
            <Button
              label="สิทธิ์"
              size="small"
              text
              @click="router.push(`/users/${data.id}/access-grants`)"
            >
              <template #icon><Shield aria-hidden="true" class="h-4 w-4 shrink-0" /></template>
            </Button>
            <Button label="แก้ไข" size="small" text @click="openEdit(data)" />
            <Button label="ลบ" size="small" text severity="danger" @click="onDelete(data)" />
          </div>
        </template>
      </Column>
    </DataTable>
    </div>

    <Dialog v-model:visible="showDialog" :header="dialogTitle" modal class="w-full max-w-md">
      <form class="space-y-4" @submit.prevent="onSave">
        <FormField id="user-email" label="อีเมล" :error="errors.email">
          <InputText
            id="user-email"
            v-model.trim="email"
            type="email"
            :invalid="!!errors.email"
            :aria-describedby="errors.email ? 'user-email-error' : undefined"
            fluid
          />
        </FormField>

        <FormField
          id="user-password"
          :label="editingId ? 'รหัสผ่านใหม่ (เว้นว่างถ้าไม่เปลี่ยน)' : 'รหัสผ่าน'"
          :error="errors.password"
        >
          <Password
            v-model="password"
            input-id="user-password"
            :feedback="false"
            :invalid="!!errors.password"
            :aria-describedby="errors.password ? 'user-password-error' : undefined"
            toggle-mask
            fluid
          />
        </FormField>

        <FormField id="user-name" label="ชื่อ" :error="errors.name">
          <InputText
            id="user-name"
            v-model.trim="name"
            :invalid="!!errors.name"
            :aria-describedby="errors.name ? 'user-name-error' : undefined"
            fluid
          />
        </FormField>

        <FormField id="user-role" label="บทบาท" :error="errors.role">
          <Select
            v-model="role"
            label-id="user-role"
            :options="roleOptions"
            :invalid="!!errors.role"
            :aria-describedby="errors.role ? 'user-role-error' : undefined"
            fluid
          />
        </FormField>

        <FormField id="user-department" label="แผนก">
          <InputText id="user-department" v-model.trim="department" fluid />
        </FormField>

        <label class="flex items-center gap-2 text-sm">
          <Checkbox v-model="isActive" binary input-id="user-is-active" />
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
