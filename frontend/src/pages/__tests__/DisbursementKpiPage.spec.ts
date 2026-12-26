// @vitest-environment happy-dom
import { flushPromises, mount } from '@vue/test-utils'
import InputNumber from 'primevue/inputnumber'
import PrimeVue from 'primevue/config'
import SelectButton from 'primevue/selectbutton'
import { ref } from 'vue'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import type { DisbursementKpiSettings } from '@/types/disbursement-kpi'

const loaded: DisbursementKpiSettings = {
  fiscal_year: 2569, spending: [38, 61, 81, 100], disbursement: [33, 55, 76, 93],
  deduct_act_returned: false, is_saved: false, source: 'หนังสือตัวอย่าง',
  act_budget: 1000, act_returned: -100, as_of_date: '2026-07-31',
}

const data = ref<DisbursementKpiSettings | undefined>()
const save = vi.fn()
const toast = { add: vi.fn() }
vi.mock('@/queries/useDisbursementKpi', () => ({
  useDisbursementKpiSettings: () => ({ data, isLoading: ref(false), isError: ref(false), error: ref(null), refetch: vi.fn() }),
  useSaveDisbursementKpiSettings: () => ({ mutateAsync: save, isPending: ref(false) }),
}))
vi.mock('@/queries/useFiscalYears', () => ({
  useSelectedFiscalYearReady: () => ({ selected: ref(2569), year: ref(2569) }),
  useFiscalYearOptions: () => ref([{ label: '2569', value: 2569 }]),
}))
vi.mock('primevue/usetoast', () => ({ useToast: () => toast }))

import DisbursementKpiPage from '../DisbursementKpiPage.vue'

const render = () => mount(DisbursementKpiPage, { global: { plugins: [PrimeVue] } })
type Page = ReturnType<typeof render>
const saveButton = (page: Page) => page.findAll('button').find((button) => button.text() === 'บันทึก')!
/** 0-3 are the spending quarters, 4-7 the disbursement quarters. */
async function enter(page: Page, index: number, value: number | null): Promise<void> {
  page.findAllComponents(InputNumber)[index].vm.$emit('update:modelValue', value)
  await flushPromises()
}

describe('DisbursementKpiPage', () => {
  beforeEach(() => {
    data.value = loaded
    vi.clearAllMocks()
  })

  it('shows the five levels of the letter for both rounds', () => {
    const rows = render().findAll('tbody tr').map((row) => row.findAll('td').slice(1).map((cell) => cell.text()))

    expect(rows).toEqual([
      ['38.00', '43.75', '49.50', '55.25', '61.00'],
      ['81.00', '85.75', '90.50', '95.25', '100.00'],
      ['33.00', '38.50', '44.00', '49.50', '55.00'],
      ['76.00', '80.25', '84.50', '88.75', '93.00'],
    ])
  })

  it('names the letter until an admin has saved', () => {
    expect(render().get('#kpi-targets-source').text()).toContain('หนังสือตัวอย่าง')
    data.value = { ...loaded, is_saved: true }
    expect(render().get('#kpi-targets-source').text()).toBe('ใช้ค่าที่ผู้ดูแลระบบบันทึกไว้')
  })

  it('shows the budget that is left and saves the choice for the year', async () => {
    const page = render()
    expect(saveButton(page).attributes('disabled')).toBeDefined()
    expect(page.findAll('dd').map((item) => item.text())).toEqual(['1,000.00', '-100.00', '1,000.00'])

    page.getComponent(SelectButton).vm.$emit('update:modelValue', true)
    await flushPromises()
    expect(page.findAll('dd')[2].text()).toBe('900.00')
    await saveButton(page).trigger('click')

    expect(save).toHaveBeenCalledWith({
      fiscal_year: 2569, spending: [38, 61, 81, 100], disbursement: [33, 55, 76, 93], deduct_act_returned: true,
    })
  })

  it('does not save targets that fall or are missing', async () => {
    const page = render()
    await enter(page, 5, 30)
    expect(page.get('#disbursement-error').text()).toContain('ไตรมาสหลังต้องสูงกว่า')
    expect(saveButton(page).attributes('disabled')).toBeDefined()

    await enter(page, 5, null)
    expect(page.get('#disbursement-error').text()).toBe('กรอกให้ครบ 4 ไตรมาส')

    await enter(page, 5, 56.5)
    expect(page.find('#disbursement-error').exists()).toBe(false)
    expect(saveButton(page).attributes('disabled')).toBeUndefined()
  })

  it('starts empty for a year without targets', () => {
    data.value = { ...loaded, spending: null, disbursement: null, source: null }
    const page = render()

    expect(page.get('#kpi-targets-source').text()).toContain('ปีนี้ยังไม่มีเป้าหมาย')
    expect(page.find('[role="alert"]').exists()).toBe(false)
    expect(saveButton(page).attributes('disabled')).toBeDefined()
  })
})
