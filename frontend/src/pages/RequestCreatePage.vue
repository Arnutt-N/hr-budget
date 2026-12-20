<script setup lang="ts">
import { ref, computed, watch } from 'vue'
import { useRouter } from 'vue-router'
import Select from 'primevue/select'
import { useCreateBudgetRequest, useSubmitBudgetRequest } from '@/queries/useBudgetRequests'
import { useFiscalYearList, useFiscalYearOptions } from '@/queries/useFiscalYears'
import { useOrganizationList } from '@/queries/useOrganizations'
import PageHeader from '@/components/PageHeader.vue'
import QueryErrorState from '@/components/QueryErrorState.vue'
import FormField from '@/components/FormField.vue'
import ItemEditor from '@/components/ItemEditor.vue'
import type { ItemRow } from '@/components/ItemEditor.vue'
import { useNotify } from '@/composables/useNotify'
import { createIdempotencyKeyIssuer } from '@/lib/idempotencyKey'
import { errorMessage } from '@/lib/errorMessage'

const router = useRouter()
const notify = useNotify()
const createMut = useCreateBudgetRequest()
const submitMut = useSubmitBudgetRequest()
const fiscalYearsQuery = useFiscalYearList()
const { data: fiscalYears } = fiscalYearsQuery
const fiscalYearOptions = useFiscalYearOptions()
const { data: organizations } = useOrganizationList()

const requestTitle = ref('')
const fiscalYear = ref<number>(0)
const orgId = ref<number | null>(null)
const items = ref<ItemRow[]>([
  { item_name: '', quantity: '0', unit_price: '0', remark: null, category_item_id: null },
])
const errorMsg = ref('')
const keyFor = createIdempotencyKeyIssuer()

// Template scope can't reference the `window` global — expose reload as a binding.
function reloadPage(): void {
  window.location.reload()
}
const loading = computed(() => createMut.isPending.value || submitMut.isPending.value)

// Default the fiscal year once the list arrives (TanStack data is async/reactive)
watch(
  fiscalYears,
  (list) => {
    if (!list || fiscalYear.value !== 0) return
    const current = list.find((fy) => fy.is_current)
    if (current) fiscalYear.value = current.year
    else if (list.length > 0) fiscalYear.value = list[0].year
  },
  { immediate: true },
)

const canSave = computed(
  () =>
    fiscalYear.value !== 0 &&
    requestTitle.value.trim() !== '' &&
    items.value.some((i) => i.item_name.trim() !== ''),
)

async function saveDraft() {
  const id = await doCreate()
  if (id) router.push(`/requests/${id}`)
}

async function saveAndSubmit() {
  const id = await doCreate()
  if (!id) return // create failed → errorMsg shown, stay on the form
  try {
    await submitMut.mutateAsync(id)
  } catch (e) {
    // Created as a draft but submit failed. A Toast survives the route change
    // (rendered app-level in AppLayout) so the user knows to retry on detail.
    notify.warn('ส่งอนุมัติไม่สำเร็จ', errorMessage(e, 'บันทึกร่างแล้ว – ลองส่งอนุมัติอีกครั้งในหน้ารายละเอียด'))
  }
  router.push(`/requests/${id}`)
}

async function doCreate(): Promise<number | null> {
  errorMsg.value = ''

  // The payload must never carry the 0 placeholder: the API rejects it with 422.
  if (fiscalYear.value === 0) {
    errorMsg.value = 'ยังไม่มีปีงบประมาณให้เลือก กรุณาลองอีกครั้ง'
    return null
  }

  const validItems = items.value.filter((i) => i.item_name.trim() !== '')
  if (validItems.length === 0) {
    errorMsg.value = 'ต้องมีรายการอย่างน้อย 1 รายการ'
    return null
  }

  const payload = {
    request_title: requestTitle.value.trim(),
    fiscal_year: fiscalYear.value,
    org_id: orgId.value,
    items: validItems,
  }

  try {
    const created = await createMut.mutateAsync({
      ...payload,
      idempotency_key: keyFor(payload),
    })
    return created.id
  } catch (e) {
    errorMsg.value = errorMessage(e, 'เกิดข้อผิดพลาด')
    return null
  }
}
</script>

<template>
  <div>
    <PageHeader title="สร้างคำของบประมาณ">
      <router-link to="/requests" class="text-sm text-dark-muted hover:text-dark-text">
        &larr; กลับ
      </router-link>
    </PageHeader>

    <QueryErrorState
      v-if="fiscalYear === 0 && (fiscalYearsQuery.isError.value || fiscalYears?.length === 0)"
      :error="
        fiscalYearsQuery.isError.value
          ? fiscalYearsQuery.error.value
          : 'ยังไม่มีปีงบประมาณในระบบ กรุณาเพิ่มปีงบประมาณก่อนสร้างคำขอ'
      "
      :retry="() => fiscalYearsQuery.refetch()"
    />

    <QueryErrorState v-if="errorMsg" :error="errorMsg" :retry="reloadPage" />

    <form class="space-y-6 rounded-lg bg-dark-card border border-dark-border p-6 shadow" @submit.prevent="saveAndSubmit">
      <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <FormField id="req-title" label="ชื่อคำขอ *">
          <input
            id="req-title"
            v-model="requestTitle"
            type="text"
            class="w-full rounded bg-dark-card border border-dark-border text-dark-text px-3 py-2 text-sm focus:border-primary-500 focus:outline-none"
            placeholder="เช่น คำของบประมาณเดือนตุลาคม 2569"
          />
        </FormField>
        <FormField id="req-fiscal-year" labelled-by label="ปีงบประมาณ">
          <Select
            aria-labelledby="req-fiscal-year-label"
            v-model="fiscalYear"
            :options="fiscalYearOptions"
            optionLabel="label"
            optionValue="value"
            class="w-full"
          />
        </FormField>
        <FormField id="req-org" labelled-by label="หน่วยงาน">
          <Select
            aria-labelledby="req-org-label"
            v-model="orgId"
            :options="[{ id: null, name_th: '-- เลือกหน่วยงาน --' }, ...(organizations ?? [])]"
            optionLabel="name_th"
            optionValue="id"
            class="w-full"
          />
        </FormField>
      </div>

      <div>
        <label class="mb-2 block text-sm font-medium text-dark-muted">รายการงบประมาณ</label>
        <ItemEditor v-model="items" />
      </div>

      <div class="flex gap-3 border-t border-dark-border pt-4">
        <button
          type="button"
          @click="saveDraft"
          :disabled="loading || !canSave"
          class="rounded-lg border border-dark-border bg-dark-card px-4 py-2 text-sm font-medium text-dark-muted hover:bg-slate-800/50 disabled:opacity-50"
        >
          {{ loading ? 'กำลังบันทึก...' : 'บันทึกร่าง' }}
        </button>
        <button
          type="submit"
          :disabled="loading || !canSave"
          class="rounded-lg bg-primary-600 px-4 py-2 text-sm font-medium text-white hover:bg-primary-700 disabled:opacity-50"
        >
          {{ loading ? 'กำลังส่ง...' : 'ส่งอนุมัติ' }}
        </button>
      </div>
    </form>
  </div>
</template>
