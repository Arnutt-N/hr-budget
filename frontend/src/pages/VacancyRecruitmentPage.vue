<script setup lang="ts">
import { Plus } from '@lucide/vue'
import { ref, computed, useTemplateRef } from 'vue'
import DataTable from 'primevue/datatable'
import Column from 'primevue/column'
import Dialog from 'primevue/dialog'
import Button from 'primevue/button'
import InputText from 'primevue/inputtext'
import Select from 'primevue/select'
import Tag from 'primevue/tag'
import PageHeader from '@/components/PageHeader.vue'
import FormField from '@/components/FormField.vue'
import ThaiDateInput from '@/components/ThaiDateInput.vue'
import QueryErrorState from '@/components/QueryErrorState.vue'
import ListEmptyState from '@/components/ListEmptyState.vue'
import RowActions from '@/components/RowActions.vue'
import { useDeleteAction } from '@/composables/useDeleteAction'
import { useNotify } from '@/composables/useNotify'
import { formatThaiDate } from '@/lib/date'
import { vacancyTypeLabel, VACANCY_TYPE_OPTIONS } from '@/lib/personnel'
import {
  useVacancyRecruitmentList,
  useCreateVacancyRecruitment,
  useDeleteVacancyRecruitment,
} from '@/queries/usePersonnel'
import { usePositionList } from '@/queries/usePositions'
import { useFiscalYearList } from '@/queries/useFiscalYears'

const documentDateInput = useTemplateRef<InstanceType<typeof ThaiDateInput>>('documentDateInput')

const notify = useNotify()

const page = ref(1)
const perPage = 20
const { data: listData, isLoading, isError, error, refetch } = useVacancyRecruitmentList(page, perPage)
const items = computed(() => listData.value?.rows ?? [])
const totalItems = computed(() => listData.value?.total ?? 0)
const onPage = (e: { page: number }) => { page.value = e.page + 1 }
const createMutation = useCreateVacancyRecruitment()
const confirmVacancyRecruitmentDelete = useDeleteAction(useDeleteVacancyRecruitment(), { success: 'ลบหลักฐานสำเร็จ' })
const { data: positions } = usePositionList(ref({}))
const { data: fiscalYears } = useFiscalYearList()

const showDialog = ref(false)
const form = ref({
  position_id: 0,
  fiscal_year_id: 0,
  type: 'ready_to_fill' as string,
  doc_no: '',
  doc_date: '',
})
const saving = computed(() => createMutation.isPending.value)

function openCreate(): void {
  form.value = { position_id: 0, fiscal_year_id: 0, type: 'ready_to_fill', doc_no: '', doc_date: '' }
  showDialog.value = true
}

async function onSave(): Promise<void> {
  if (!documentDateInput.value?.commitDraft()) return
  if (!form.value.position_id || !form.value.fiscal_year_id) return
  const done = await notify.run(
    createMutation.mutateAsync({
      position_id: form.value.position_id,
      fiscal_year_id: form.value.fiscal_year_id,
      type: form.value.type as 'ready_to_fill',
      doc_no: form.value.doc_no || null,
      doc_date: form.value.doc_date || null,
    }),
    { success: 'บันทึกหลักฐานสรรหาสำเร็จ', error: 'บันทึกไม่สำเร็จ' },
  )
  if (done) showDialog.value = false
}

function confirmDelete(item: { id: number; pay_no: string | null }): void {
  confirmVacancyRecruitmentDelete(`ลบหลักฐานของอัตรา ${item.pay_no ?? item.id}?`, item.id)
}
</script>

<template>
  <div>
    <PageHeader title="อัตราว่างพร้อมบรรจุ (หลักฐานสรรหา)">
      <Button label="เพิ่มหลักฐาน" @click="openCreate" ><template #icon><Plus aria-hidden="true" class="h-4 w-4 shrink-0" /></template></Button>
    </PageHeader>

    <QueryErrorState v-if="isError" :error="error" :retry="() => refetch()" />

    <div class="table-scroll" v-else>
    <DataTable
      :value="items"
      :loading="isLoading"
      lazy
      paginator
      :rows="perPage"
      :first="(page - 1) * perPage"
      :total-records="totalItems"
      @page="onPage"
      data-key="id"
      class="overflow-hidden rounded-lg border border-dark-border shadow"
    >
      <template #empty>
        <ListEmptyState message="ยังไม่มีหลักฐานสรรหา" />
      </template>
      <Column field="pay_no" header="เลขถือจ่าย" />
      <Column field="pos_no" header="เลขที่ตำแหน่ง">
        <template #body="{ data }">{{ data.pos_no ?? '—' }}</template>
      </Column>
      <Column field="organization_name" header="หน่วยงาน" />
      <Column header="ปีงบ">
        <template #body="{ data }">
          {{ fiscalYears?.find((fy) => fy.id === data.fiscal_year_id)?.year ?? data.fiscal_year_id }}
        </template>
      </Column>
      <Column header="ประเภท">
        <template #body="{ data }">
          <Tag :value="vacancyTypeLabel(data.type)" />
        </template>
      </Column>
      <Column header="เอกสาร">
        <template #body="{ data }">
          <span>{{ data.doc_no ?? '—' }}</span>
          <span v-if="data.doc_date" class="ml-2 text-dark-muted">{{ formatThaiDate(data.doc_date) }}</span>
        </template>
      </Column>
      <Column header="จัดการ" class="text-right">
        <template #body="{ data }">
          <RowActions :show-edit="false" @delete="confirmDelete(data)" />
        </template>
      </Column>
    </DataTable>
    </div>

    <Dialog v-model:visible="showDialog" header="เพิ่มหลักฐานสรรหา" modal class="w-full max-w-md">
      <div class="space-y-4">
        <FormField id="vr-position" labelled-by label="อัตรากำลัง">
          <Select
            aria-labelledby="vr-position-label"
            v-model="form.position_id"
            :options="positions ?? []"
            option-label="pay_no"
            option-value="id"
            placeholder="เลือกอัตรา (เลขถือจ่าย)"
            filter
            fluid
          />
        </FormField>
        <div class="grid grid-cols-2 gap-3">
          <FormField id="vr-year" labelled-by label="ปีงบ">
            <Select
              aria-labelledby="vr-year-label"
              v-model="form.fiscal_year_id"
              :options="fiscalYears ?? []"
              option-label="year"
              option-value="id"
              placeholder="เลือกปี"
              fluid
            />
          </FormField>
          <FormField id="vr-type" labelled-by label="ประเภทหลักฐาน">
            <Select
              aria-labelledby="vr-type-label"
              v-model="form.type"
              :options="VACANCY_TYPE_OPTIONS"
              option-label="label"
              option-value="value"
              fluid
            />
          </FormField>
        </div>
        <FormField id="vr-doc" label="เลขที่เอกสาร">
          <InputText id="vr-doc" v-model="form.doc_no" fluid />
        </FormField>
        <FormField id="vr-docdate" label="วันที่เอกสาร">
          <ThaiDateInput ref="documentDateInput" input-id="vr-docdate" v-model="form.doc_date" />
        </FormField>
        <div class="flex justify-end gap-2 pt-2">
          <Button label="ยกเลิก" severity="secondary" text :disabled="saving" @click="showDialog = false" />
          <Button label="บันทึก" :loading="saving" :disabled="!form.position_id || !form.fiscal_year_id" @click="onSave" />
        </div>
      </div>
    </Dialog>
  </div>
</template>
