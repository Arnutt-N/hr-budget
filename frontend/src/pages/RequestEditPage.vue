<script setup lang="ts">
import { ref, computed, watch } from 'vue'
const notify = useNotify()
import Select from 'primevue/select'
import { useRoute, useRouter } from 'vue-router'
import { useAppConfirm } from '@/composables/useAppConfirm'
import { useNotify } from '@/composables/useNotify'
import { errorMessage } from '@/lib/errorMessage'
import { useBudgetRequest, useUpdateBudgetRequest } from '@/queries/useBudgetRequests'
import { useFiscalYearList, useFiscalYearOptions } from '@/queries/useFiscalYears'
import { useOrganizationList } from '@/queries/useOrganizations'
import { useAuthStore } from '@/stores/auth'
import { canEditRequest, isEditableStatus } from '@/lib/requestAccess'
import PageHeader from '@/components/PageHeader.vue'
import QueryErrorState from '@/components/QueryErrorState.vue'
import FormField from '@/components/FormField.vue'
import ItemEditor from '@/components/ItemEditor.vue'
import FileUploader from '@/components/FileUploader.vue'
import type { ItemRow } from '@/components/ItemEditor.vue'
import type { UpdateBudgetRequest } from '@/types/budget-request'

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const requestId = computed(() => Number(route.params.id))
const requestQuery = useBudgetRequest(requestId)
const updateMut = useUpdateBudgetRequest()
const { data: fiscalYears } = useFiscalYearList()
const fiscalYearOptions = useFiscalYearOptions()
const { data: organizations } = useOrganizationList()

const requestTitle = ref('')
const fiscalYear = ref(0)
const orgId = ref<number | null>(null)
const items = ref<ItemRow[]>([])
const errorMsg = ref('')
const revision = ref(0)
const loadedItems = ref('')

// Template scope can't reference the `window` global — expose reload as a binding.
function reloadPage(): void {
  window.location.reload()
}
const loaded = ref(false)
const blocked = ref(false)
const confirmAction = useAppConfirm()
const snapshot = ref('')
const saving = computed(() => updateMut.isPending.value)

const isDirty = computed(
  () =>
    loaded.value &&
    snapshot.value !==
      JSON.stringify({
        t: requestTitle.value,
        y: fiscalYear.value,
        o: orgId.value,
        items: items.value,
      }),
)

// One-shot populate when the request arrives (don't clobber edits on refetch).
watch(
  requestQuery.data,
  (req) => {
    if (!req || loaded.value) return

    // Same rule the API enforces on update, so the form never opens for a
    // caller whose save would be refused.
    if (!canEditRequest(req, auth.user)) {
      blocked.value = true
      notify.warn(
        isEditableStatus(req.request_status) ? 'คุณไม่มีสิทธิ์แก้ไขคำขอนี้' : 'คำขอนี้ไม่อยู่ในสถานะที่แก้ไขได้',
      )
      router.replace(`/requests/${requestId.value}`)
      return
    }

    requestTitle.value = req.request_title
    fiscalYear.value = req.fiscal_year
    orgId.value = req.org_id
    revision.value = req.revision
    items.value = (req.items || []).map((item) => ({
      item_name: item.item_name,
      quantity: item.quantity,
      unit_price: item.unit_price,
      remark: item.remark,
      category_item_id: item.category_item_id,
    }))
    loadedItems.value = JSON.stringify(items.value)

    snapshot.value = JSON.stringify({
      t: requestTitle.value,
      y: fiscalYear.value,
      o: orgId.value,
      items: items.value,
    })
    loaded.value = true
  },
  { immediate: true },
)

function cancelEdit(): void {
  const back = (): void => {
    router.push(`/requests/${route.params.id}`)
  }
  if (!isDirty.value) {
    back()
    return
  }
  confirmAction({
    tone: 'danger',
    header: 'ยกเลิกการแก้ไข?',
    message: 'การเปลี่ยนแปลงที่ยังไม่บันทึกจะหายไป ยืนยันการยกเลิกหรือไม่',
    acceptLabel: 'ยกเลิกการแก้ไข',
    rejectLabel: 'ทำต่อ',
    accept: back,
  })
}

async function handleSave() {
  errorMsg.value = ''
  const data: UpdateBudgetRequest = {
    revision: revision.value,
    request_title: requestTitle.value.trim(),
    fiscal_year: fiscalYear.value,
    org_id: orgId.value,
  }

  // Items go out only when edited: the server recomputes the total from
  // them, which would rewrite a legacy total that its items do not add up to.
  if (JSON.stringify(items.value) !== loadedItems.value) {
    const validItems = items.value.filter((i) => i.item_name.trim() !== '')
    if (validItems.length === 0) {
      errorMsg.value = 'ต้องมีรายการอย่างน้อย 1 รายการ'
      return
    }
    data.items = validItems
  }

  try {
    await updateMut.mutateAsync({ id: requestId.value, data })
    router.push(`/requests/${requestId.value}`)
  } catch (e) {
    errorMsg.value = errorMessage(e, 'ไม่สามารถบันทึกได้')
  }
}
</script>

<template>
  <div>
    <PageHeader title="แก้ไขคำของบประมาณ">
      <router-link :to="`/requests/${route.params.id}`" class="text-sm text-dark-muted hover:text-dark-text">
        &larr; กลับ
      </router-link>
    </PageHeader>

    <QueryErrorState
      v-if="!loaded && requestQuery.isError.value"
      :error="requestQuery.error.value"
      :retry="() => requestQuery.refetch()"
    />

    <div v-else-if="!loaded && blocked" class="py-16 text-center text-dark-muted">
      <p>ไม่สามารถแก้ไขคำขอนี้ได้</p>
      <router-link :to="`/requests/${route.params.id}`" class="text-sm hover:underline">
        กลับไปรายละเอียดคำขอ
      </router-link>
    </div>

    <div v-else-if="!loaded" class="py-16 text-center text-dark-muted">กำลังโหลด...</div>

    <template v-else>
      <QueryErrorState v-if="errorMsg" :error="errorMsg" :retry="reloadPage" />

      <div class="space-y-6 rounded-lg bg-dark-card border border-dark-border p-6 shadow">
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
          <FormField id="req-title" label="ชื่อคำขอ *">
            <input
              id="req-title"
              v-model="requestTitle"
              type="text"
              class="w-full rounded bg-dark-card border border-dark-border text-dark-text px-3 py-2 text-sm focus:border-primary-500 focus:outline-none"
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

        <FileUploader :request-id="requestId" />

        <div class="flex gap-3 border-t border-dark-border pt-4">
          <button
            @click="handleSave"
            :disabled="saving"
            class="rounded-lg bg-primary-600 px-4 py-2 text-sm font-medium text-white hover:bg-primary-700 disabled:opacity-50"
          >
            {{ saving ? 'กำลังบันทึก...' : 'บันทึก' }}
          </button>
          <button
            type="button"
            class="rounded-lg border border-dark-border bg-dark-card px-4 py-2 text-sm font-medium text-dark-muted hover:bg-slate-800/50"
            @click="cancelEdit"
          >
            ยกเลิก
          </button>
        </div>
      </div>
    </template>
  </div>
</template>
