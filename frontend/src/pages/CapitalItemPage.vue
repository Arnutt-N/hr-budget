<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { CircleCheck, Search, TriangleAlert } from '@lucide/vue'
import Button from 'primevue/button'
import Checkbox from 'primevue/checkbox'
import Column from 'primevue/column'
import DataTable from 'primevue/datatable'
import InputNumber from 'primevue/inputnumber'
import InputText from 'primevue/inputtext'
import Select from 'primevue/select'
import SelectButton from 'primevue/selectbutton'
import FormField from '@/components/FormField.vue'
import ListEmptyState from '@/components/ListEmptyState.vue'
import PageHeader from '@/components/PageHeader.vue'
import QueryErrorState from '@/components/QueryErrorState.vue'
import { useNotify } from '@/composables/useNotify'
import { bahtPlain } from '@/lib/format'
import { useCapitalItems, useSaveCapitalItems } from '@/queries/useCapitalItems'
import { useFiscalYearOptions, useSelectedFiscalYearReady } from '@/queries/useFiscalYears'
import type { CapitalItem } from '@/types/capital-item'

const VIEW_OPTIONS = [
  { label: 'ทุกรายการ', value: 'all' },
  { label: 'ที่เลือกไว้', value: 'chosen' },
]
/** Half a satang: amounts come as floats. */
const EQUAL_WITHIN = 0.005

const notify = useNotify()
const { selected: selectedYear, year } = useSelectedFiscalYearReady()
const yearOptions = useFiscalYearOptions()
const query = useCapitalItems(year)
const saveMutation = useSaveCapitalItems()

const chosen = ref<ReadonlySet<string>>(new Set())
const planCapital = ref<number | null>(null)
const search = ref('')
const view = ref<'all' | 'chosen'>('all')

const settings = computed(() => query.data.value)
const items = computed(() => settings.value?.items ?? [])
const savedKeys = computed(() => new Set(items.value.filter((item) => item.is_capital).map((item) => item.key)))

watch(settings, (loaded) => {
  chosen.value = new Set(savedKeys.value)
  planCapital.value = loaded?.plan_capital ?? null
}, { immediate: true })

const byKey = computed(() => new Map(items.value.map((item) => [item.key, item])))

/** The groups an item is printed under, innermost first. */
function groupsOf(item: CapitalItem): CapitalItem[] {
  const groups: CapitalItem[] = []
  let group = item.group_key ? byKey.value.get(item.group_key) : undefined
  while (group && group.key !== item.key && !groups.includes(group)) {
    groups.push(group)
    group = group.group_key ? byKey.value.get(group.group_key) : undefined
  }
  return groups
}

const chosenGroup = (item: CapitalItem) => groupsOf(item).find((group) => chosen.value.has(group.key))

function toggle(item: CapitalItem, isCapital: boolean): void {
  // A group already holds the items inside it, so they stop being choices of their own.
  const kept = [...chosen.value].filter((key) => {
    const other = byKey.value.get(key)
    return key !== item.key && !(isCapital && other && groupsOf(other).includes(item))
  })
  chosen.value = new Set(isCapital ? [...kept, item.key] : kept)
}

const shown = computed(() => {
  const words = search.value.trim().toLowerCase().split(/\s+/).filter(Boolean)
  return items.value.filter((item) => {
    if (view.value === 'chosen' && !chosen.value.has(item.key)) return false
    const text = [item.line_name, item.line_group, item.organization_name, item.expense_type_name].join(' ').toLowerCase()
    return words.every((word) => text.includes(word))
  })
})

const chosenItems = computed(() => items.value.filter((item) => chosen.value.has(item.key)))
const missingCount = computed(() => chosenItems.value.filter((item) => item.is_missing).length)
const chosenAmount = computed(() => chosenItems.value.reduce((sum, item) => sum + item.allocated_pba, 0))
const capital = computed(() => (settings.value?.capital_types ?? 0) + chosenAmount.value)
const recurring = computed(() => (settings.value?.act_budget ?? 0) - capital.value)
const difference = computed(() => (planCapital.value === null ? null : capital.value - planCapital.value))
const matches = computed(() => difference.value !== null && Math.abs(difference.value) < EQUAL_WITHIN)

const totals = computed(() => [
  { label: 'รายจ่ายประจำ', amount: recurring.value, hint: 'งบตาม พ.ร.บ. ส่วนที่เหลือ' },
  { label: 'รายจ่ายลงทุน', amount: capital.value, hint: `งบลงทุน + ${chosenItems.value.length} รายการที่เลือก` },
])

const isChanged = computed(() =>
  planCapital.value !== (settings.value?.plan_capital ?? null)
  || chosen.value.size !== savedKeys.value.size
  || [...chosen.value].some((key) => !savedKeys.value.has(key)),
)

async function save(): Promise<void> {
  if (!settings.value) return
  const task = saveMutation.mutateAsync({
    fiscal_year: settings.value.fiscal_year,
    plan_capital: planCapital.value,
    items: chosenItems.value.map(({ organization_id, expense_type_id, line_name }) => ({
      organization_id, expense_type_id, line_name,
    })),
  })
  await notify.run(task, { success: 'บันทึกการตั้งค่าแล้ว', error: 'บันทึกไม่สำเร็จ' })
}
</script>

<template>
  <div class="space-y-6">
    <PageHeader
      title="รายจ่ายประจำ/ลงทุนรายปี"
      subtitle="เลือกรายการที่เล่มแผนของปีนั้นนับเป็นรายจ่ายลงทุน แม้จะอยู่ในงบดำเนินงาน งบเงินอุดหนุน หรืองบรายจ่ายอื่น"
    >
      <div class="flex flex-wrap items-center gap-3">
        <Select
          v-model="selectedYear"
          :options="yearOptions"
          option-label="label"
          option-value="value"
          aria-label="เลือกปีงบประมาณ"
          class="w-48"
        />
        <Button label="บันทึก" :loading="saveMutation.isPending.value" :disabled="!isChanged" @click="save" />
      </div>
    </PageHeader>

    <QueryErrorState v-if="query.isError.value" :error="query.error.value" :retry="() => query.refetch()" />
    <template v-else>
      <section class="rounded-xl border border-dark-border bg-dark-card p-5" aria-labelledby="capital-check-heading">
        <h2 id="capital-check-heading" class="text-base font-semibold text-white">ตรวจกับเล่มแผน</h2>
        <div class="mt-4 grid gap-5 sm:grid-cols-2 xl:grid-cols-[1fr_1fr_1.2fr]">
          <div v-for="total in totals" :key="total.label">
            <p class="text-sm text-dark-muted">{{ total.label }}</p>
            <p class="mt-1 text-xl font-semibold tabular-nums text-white">{{ bahtPlain.format(total.amount) }}</p>
            <p class="mt-1 text-xs text-dark-muted">{{ total.hint }}</p>
          </div>
          <div class="sm:col-span-2 xl:col-span-1">
            <FormField id="plan-capital" label="รายจ่ายลงทุนตามเล่มแผน (บาท)">
              <InputNumber
                v-model="planCapital"
                input-id="plan-capital"
                :min="0"
                :max-fraction-digits="2"
                placeholder="กรอกยอดจากตารางรายจ่ายประจำ/ลงทุน"
                aria-describedby="plan-capital-result"
                fluid
              />
            </FormField>
            <p id="plan-capital-result" class="mt-2 flex items-center gap-1.5 text-sm" role="status">
              <template v-if="difference === null">
                <span class="text-dark-muted">กรอกยอดแล้วระบบจะบอกว่าเลือกรายการครบหรือยัง</span>
              </template>
              <template v-else-if="matches">
                <CircleCheck aria-hidden="true" class="h-4 w-4 shrink-0 text-emerald-400" />
                <span class="text-emerald-300">ตรงกับเล่มแผน</span>
              </template>
              <template v-else>
                <TriangleAlert aria-hidden="true" class="h-4 w-4 shrink-0 text-amber-400" />
                <span class="text-amber-300">
                  {{ difference < 0 ? 'ยังขาด' : 'เกินมา' }} {{ bahtPlain.format(Math.abs(difference)) }} บาท
                </span>
              </template>
            </p>
          </div>
        </div>
        <p v-if="missingCount > 0" class="mt-4 text-sm text-amber-300" role="status">
          มี {{ missingCount }} รายการที่เคยเลือก แต่รายงานล่าสุดไม่มีชื่อนี้แล้ว ให้เลือกรายการชื่อใหม่แทน แล้วเอารายการเดิมออก
        </p>
      </section>

      <div class="flex flex-wrap items-center gap-3">
        <div class="relative w-full sm:w-96">
          <Search aria-hidden="true" class="absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-dark-muted" />
          <InputText v-model="search" type="search" placeholder="ค้นหาชื่อรายการ หรือหน่วยงาน" aria-label="ค้นหารายการ" class="w-full !pl-9" />
        </div>
        <SelectButton
          v-model="view"
          :options="VIEW_OPTIONS"
          option-label="label"
          option-value="value"
          :allow-empty="false"
          aria-label="รายการที่แสดง"
        />
        <span class="text-sm tabular-nums text-dark-muted">{{ shown.length }} รายการ</span>
      </div>

      <div class="table-scroll">
        <DataTable
          :value="shown"
          :loading="query.isLoading.value"
          paginator
          :rows="25"
          data-key="key"
          class="overflow-hidden rounded-lg border border-dark-border shadow"
        >
          <template #empty>
            <ListEmptyState
              :message="items.length > 0 ? 'ไม่พบรายการที่ค้นหา' : 'ผลเบิกจ่ายที่นำเข้าของปีนี้ยังไม่มีชื่อรายการ ให้นำเข้าไฟล์ผลเบิกจ่ายชุดใหม่ก่อน'"
            />
          </template>
          <Column header="ลงทุน" class="w-20">
            <template #body="{ data }">
              <Checkbox
                :model-value="chosen.has(data.key) || chosenGroup(data) !== undefined"
                binary
                :disabled="chosenGroup(data) !== undefined"
                :aria-label="`นับ ${data.line_name} เป็นรายจ่ายลงทุน`"
                @update:model-value="toggle(data, $event)"
              />
            </template>
          </Column>
          <Column field="line_name" header="รายการ" sortable>
            <template #body="{ data }">
              <span class="font-medium text-white">{{ data.line_name }}</span>
              <span v-if="data.is_missing" class="mt-0.5 block text-xs text-amber-300">ไม่มีในรายงานล่าสุด</span>
              <span v-else-if="chosenGroup(data)" class="mt-0.5 block text-xs text-dark-muted">รวมอยู่ใน {{ chosenGroup(data)?.line_name }} ที่เลือกแล้ว</span>
              <span v-else-if="data.line_group" class="mt-0.5 block text-xs text-dark-muted">อยู่ใน {{ data.line_group }}</span>
            </template>
          </Column>
          <Column field="organization_name" header="หน่วยงาน" sortable />
          <Column field="expense_type_name" header="ประเภทงบ" sortable class="whitespace-nowrap" />
          <Column
            field="allocated_pba"
            header="งบตาม พ.ร.บ."
            sortable
            class="whitespace-nowrap !text-right"
            :pt="{ columnHeaderContent: { class: 'justify-end' } }"
          >
            <template #body="{ data }"><span class="tabular-nums">{{ bahtPlain.format(data.allocated_pba) }}</span></template>
          </Column>
        </DataTable>
      </div>
    </template>
  </div>
</template>
