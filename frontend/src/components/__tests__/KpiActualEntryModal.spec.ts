// @vitest-environment happy-dom
import { defineComponent } from 'vue'
import { mount } from '@vue/test-utils'
import PrimeVue from 'primevue/config'
import { beforeEach, describe, expect, test, vi } from 'vitest'
import KpiActualEntryModal from '../KpiActualEntryModal.vue'
import type { KpiDashboardRow } from '@/types/kpi'

const mutateAsync = vi.fn()

vi.mock('@/composables/useNotify', () => ({
  useNotify: () => ({ success: vi.fn(), error: vi.fn(), warn: vi.fn(), info: vi.fn() }),
}))

vi.mock('@/queries/useKpi', () => ({
  useRecordKpiActual: () => ({
    mutateAsync,
    isPending: { value: false },
  }),
}))

const DialogStub = defineComponent({
  name: 'Dialog',
  props: { visible: Boolean, header: String },
  template: '<div v-if="visible"><slot /></div>',
})

const targetRow = {
  id: 1,
  kpi_definition_id: 10,
  kpi_code: 'KPI-01',
  kpi_name_th: 'ตัวชี้วัดทดสอบ',
  unit: 'คน',
  fiscal_year: 2570,
  target_value: 100,
  latest_actual: null,
  achievement_rate: null,
  variance: null,
  status: 'pending',
  budget_execution_pct: null,
  owners: [],
} as unknown as KpiDashboardRow

describe('KpiActualEntryModal', () => {
  beforeEach(() => {
    mutateAsync.mockReset()
    mutateAsync.mockResolvedValue({})
  })

  test('renders today in BE, blocks an invalid click-to-save and submits the typed CE ISO date', async () => {
    const wrapper = mount(KpiActualEntryModal, {
      props: { visible: true, target: targetRow },
      global: {
        plugins: [PrimeVue],
        stubs: { Dialog: DialogStub },
      },
    })

    const dateInput = wrapper.find<HTMLInputElement>('input#kpi-actual-date')
    expect(dateInput.exists()).toBe(true)
    expect(dateInput.attributes('type')).toBe('text')
    expect(dateInput.element.value).toMatch(/^\d{2}\/\d{2}\/2[5-6]\d{2}$/)

    await wrapper.find('input#kpi-actual-value').setValue('42')
    await dateInput.setValue('31/02/2569')
    await dateInput.trigger('blur')
    await wrapper.find('form').trigger('submit')
    expect(mutateAsync).not.toHaveBeenCalled()
    expect(wrapper.get('[role="alert"]').text()).toContain('ไม่มีวันที่')

    await dateInput.setValue('14/12/2569')
    await wrapper.find('form').trigger('submit')

    expect(mutateAsync).toHaveBeenCalledTimes(1)
    expect(mutateAsync).toHaveBeenCalledWith({
      kpi_target_id: 1,
      actual_value: '42',
      recorded_date: '2026-12-14',
      remarks: null,
      source_reference: null,
    })
  })
})
