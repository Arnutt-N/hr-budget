<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import Button from 'primevue/button'
import InputNumber from 'primevue/inputnumber'
import Select from 'primevue/select'
import SelectButton from 'primevue/selectbutton'
import PageHeader from '@/components/PageHeader.vue'
import QueryErrorState from '@/components/QueryErrorState.vue'
import { useNotify } from '@/composables/useNotify'
import { formatThaiDate } from '@/lib/date'
import { bahtPlain } from '@/lib/format'
import { useDisbursementKpiSettings, useSaveDisbursementKpiSettings } from '@/queries/useDisbursementKpi'
import { useFiscalYearOptions, useSelectedFiscalYearReady } from '@/queries/useFiscalYears'

type Targets = (number | null)[]
type Indicator = 'spending' | 'disbursement'

const QUARTERS = [1, 2, 3, 4]
const LEVELS = [1, 2, 3, 4, 5]
const ROUNDS = [
  { round: 1, period: '1 ต.ค. – 31 มี.ค.', from: 0 },
  { round: 2, period: '1 เม.ย. – 30 ก.ย.', from: 2 },
]
const INDICATORS: { key: Indicator; label: string }[] = [
  { key: 'spending', label: 'การใช้จ่าย (เบิกจ่าย + ก่อหนี้)' },
  { key: 'disbursement', label: 'การเบิกจ่าย' },
]
const DEDUCT_OPTIONS = [
  { label: 'ไม่หัก', value: false },
  { label: 'หักออก', value: true },
]
const EMPTY: Targets = [null, null, null, null]

const notify = useNotify()
const { selected: selectedYear, year } = useSelectedFiscalYearReady()
const yearOptions = useFiscalYearOptions()
const query = useDisbursementKpiSettings(year)
const saveMutation = useSaveDisbursementKpiSettings()

const settings = computed(() => query.data.value)
const targets = ref<Record<Indicator, Targets>>({ spending: EMPTY, disbursement: EMPTY })
const deduct = ref(false)

watch(settings, (loaded) => {
  targets.value = { spending: loaded?.spending ?? EMPTY, disbursement: loaded?.disbursement ?? EMPTY }
  deduct.value = loaded?.deduct_act_returned ?? false
}, { immediate: true })

function setTarget(key: Indicator, index: number, value: number | null): void {
  targets.value = { ...targets.value, [key]: targets.value[key].map((old, i) => (i === index ? value : old)) }
}

const isFull = (values: Targets): values is number[] => values.every((value) => value !== null)

/** The same rule as the server: cumulative targets rise from quarter to quarter. */
function problem(values: Targets): string | undefined {
  if (!isFull(values)) return values.some((value) => value !== null) ? 'กรอกให้ครบ 4 ไตรมาส' : undefined
  return values.some((value, i) => value <= (values[i - 1] ?? 0))
    ? 'เป็นยอดสะสม ไตรมาสหลังต้องสูงกว่าไตรมาสก่อน'
    : undefined
}

const scales = computed(() =>
  INDICATORS.map(({ key, label }) => {
    const values = targets.value[key]
    const error = problem(values)
    return {
      key,
      label,
      values,
      error,
      rounds: isFull(values) && !error
        ? ROUNDS.map((round) => {
            const [lowest, highest] = [values[round.from], values[round.from + 1]]
            return { ...round, levels: LEVELS.map((level) => lowest + ((highest - lowest) * (level - 1)) / (LEVELS.length - 1)) }
          })
        : [],
    }
  }),
)

const isValid = computed(() => scales.value.every(({ rounds }) => rounds.length > 0))
const isChanged = computed(() =>
  deduct.value !== (settings.value?.deduct_act_returned ?? false)
  || INDICATORS.some(({ key }) => targets.value[key].some((value, i) => value !== (settings.value?.[key]?.[i] ?? null))),
)

const base = computed(() => (settings.value?.act_budget ?? 0) + (deduct.value ? (settings.value?.act_returned ?? 0) : 0))
const budget = computed(() => [
  { label: 'งบตาม พ.ร.บ.', amount: settings.value?.act_budget ?? 0 },
  { label: 'เงินคืนตาม พ.ร.บ.', amount: settings.value?.act_returned ?? 0 },
  { label: 'งบที่ใช้คิดคะแนน', amount: base.value },
])

async function save(): Promise<void> {
  const { spending, disbursement } = targets.value
  if (!settings.value || !isFull(spending) || !isFull(disbursement)) return
  const task = saveMutation.mutateAsync({
    fiscal_year: settings.value.fiscal_year, spending, disbursement, deduct_act_returned: deduct.value,
  })
  await notify.run(task, { success: 'บันทึกการตั้งค่าแล้ว', error: 'บันทึกไม่สำเร็จ' })
}
</script>

<template>
  <div class="space-y-6">
    <PageHeader
      title="เป้าหมายการเบิกจ่ายรายปี"
      subtitle="เป้าหมายตามหนังสือสำนักงาน ก.พ. ที่ใช้คิดคะแนนตัวชี้วัดการเบิกจ่ายงบประมาณบนหน้าภาพรวม"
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
        <Button label="บันทึก" :loading="saveMutation.isPending.value" :disabled="!isChanged || !isValid" @click="save" />
      </div>
    </PageHeader>

    <QueryErrorState v-if="query.isError.value" :error="query.error.value" :retry="() => query.refetch()" />
    <div v-else-if="query.isLoading.value" class="h-72 animate-pulse rounded-xl border border-dark-border bg-dark-card" />
    <template v-else-if="settings">
      <section class="rounded-xl border border-dark-border bg-dark-card p-5" aria-labelledby="kpi-targets-heading">
        <h2 id="kpi-targets-heading" class="text-base font-semibold text-white">เป้าหมายสะสมแต่ละไตรมาส (ร้อยละ)</h2>
        <p id="kpi-targets-source" class="mt-1 text-sm text-dark-muted">
          <template v-if="settings.is_saved">ใช้ค่าที่ผู้ดูแลระบบบันทึกไว้</template>
          <template v-else-if="settings.source">ค่าเริ่มต้นจาก{{ settings.source }} แก้ได้ถ้ามีหนังสือฉบับใหม่</template>
          <template v-else>ปีนี้ยังไม่มีเป้าหมาย กรอกครบทั้ง 8 ช่องแล้วกดบันทึก</template>
        </p>
        <div class="mt-5 space-y-6">
          <fieldset v-for="scale in scales" :key="scale.key">
            <legend class="text-sm font-medium text-white">{{ scale.label }}</legend>
            <div class="mt-2 grid grid-cols-2 gap-3 sm:max-w-2xl sm:grid-cols-4">
              <div v-for="(quarter, index) in QUARTERS" :key="quarter" class="flex flex-col gap-1">
                <label :for="`${scale.key}-q${quarter}`" class="text-xs text-dark-muted">ไตรมาส {{ quarter }}</label>
                <InputNumber
                  :model-value="scale.values[index]"
                  :input-id="`${scale.key}-q${quarter}`"
                  :min="0"
                  :max="100"
                  :max-fraction-digits="2"
                  suffix="%"
                  :invalid="scale.error !== undefined"
                  :aria-describedby="scale.error ? `${scale.key}-error` : undefined"
                  fluid
                  @update:model-value="setTarget(scale.key, index, $event)"
                />
              </div>
            </div>
            <p v-if="scale.error" :id="`${scale.key}-error`" class="mt-2 text-sm text-red-400" role="alert">{{ scale.error }}</p>
          </fieldset>
        </div>
      </section>

      <section class="rounded-xl border border-dark-border bg-dark-card p-5" aria-labelledby="kpi-base-heading">
        <h2 id="kpi-base-heading" class="text-base font-semibold text-white">เงินคืนตาม พ.ร.บ. ปี {{ settings.fiscal_year }}</h2>
        <p class="mt-1 max-w-3xl text-sm text-dark-muted">
          หนังสือสำนักงาน ก.พ. ไม่ได้บอกว่าต้องหักเงินที่ส่งคืนตาม พ.ร.บ. โอนงบประมาณออกจากงบที่ใช้คิดคะแนนหรือไม่ เลือกตามที่ผู้รับผิดชอบตัวชี้วัดยืนยัน
        </p>
        <SelectButton
          v-model="deduct"
          :options="DEDUCT_OPTIONS"
          option-label="label"
          option-value="value"
          :allow-empty="false"
          aria-label="หักเงินคืนตาม พ.ร.บ. ออกจากงบที่ใช้คิดคะแนน"
          class="mt-4"
        />
        <dl class="mt-5 grid gap-5 sm:grid-cols-3">
          <div v-for="item in budget" :key="item.label">
            <dt class="text-sm text-dark-muted">{{ item.label }}</dt>
            <dd class="mt-1 text-xl font-semibold tabular-nums text-white">{{ bahtPlain.format(item.amount) }}</dd>
          </div>
        </dl>
        <p class="mt-4 text-xs text-dark-muted">
          {{ settings.as_of_date ? `ยอดจากรายงาน ณ ${formatThaiDate(settings.as_of_date)}` : 'ปีนี้ยังไม่มีรายงานผลเบิกจ่ายที่นำเข้า' }}
          · รอบที่ 1 ใช้เงินคืนเท่าที่มีในรายงานสิ้นเดือนมีนาคม
        </p>
      </section>

      <section class="rounded-xl border border-dark-border bg-dark-card p-5" aria-labelledby="kpi-levels-heading">
        <h2 id="kpi-levels-heading" class="text-base font-semibold text-white">เกณฑ์ 5 ระดับที่ได้จากเป้าหมาย</h2>
        <p class="mt-1 text-sm text-dark-muted">ใช้ตรวจกับตารางในหนังสือ ต่ำกว่าระดับ 1 จะไม่ได้คะแนน ระหว่างระดับคิดตามสัดส่วน</p>
        <div class="table-scroll mt-4" role="region" aria-label="เกณฑ์ 5 ระดับ" tabindex="0">
          <table class="w-full min-w-[40rem] text-sm tabular-nums">
            <thead class="text-xs text-dark-muted">
              <tr class="border-b border-dark-border">
                <th scope="col" class="py-2 text-left font-medium">ตัวชี้วัด</th>
                <th scope="col" class="py-2 text-left font-medium">รอบ</th>
                <th v-for="level in LEVELS" :key="level" scope="col" class="w-24 py-2 text-right font-medium">ระดับ {{ level }}</th>
              </tr>
            </thead>
            <tbody>
              <template v-for="scale in scales" :key="scale.key">
                <tr v-for="round in scale.rounds" :key="round.round" class="border-b border-dark-border/60 text-slate-200">
                  <th scope="row" class="py-2 text-left font-medium text-white">{{ scale.label }}</th>
                  <td class="py-2">รอบที่ {{ round.round }} <span class="text-xs text-dark-muted">({{ round.period }})</span></td>
                  <td v-for="(value, index) in round.levels" :key="index" class="py-2 text-right">{{ value.toFixed(2) }}</td>
                </tr>
                <tr v-if="scale.rounds.length === 0" class="border-b border-dark-border/60">
                  <th scope="row" class="py-2 text-left font-medium text-white">{{ scale.label }}</th>
                  <td :colspan="LEVELS.length + 1" class="py-2 text-dark-muted">กรอกเป้าหมายให้ครบก่อน</td>
                </tr>
              </template>
            </tbody>
          </table>
        </div>
      </section>
    </template>
  </div>
</template>
