// @vitest-environment happy-dom
import { flushPromises, mount } from '@vue/test-utils'
import PrimeVue from 'primevue/config'
import { ref } from 'vue'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import type { CapitalItem, CapitalItemSettings } from '@/types/capital-item'

function item(key: string, amount: number, extra: Partial<CapitalItem> = {}): CapitalItem {
  return {
    key, group_key: null, organization_id: 1, organization_name: 'กองหนึ่ง', expense_type_id: 2,
    expense_type_name: 'งบดำเนินงาน', line_name: key, line_group: '', allocated_pba: amount,
    is_capital: false, is_missing: false, ...extra,
  }
}

const loaded: CapitalItemSettings = {
  fiscal_year: 2569, plan_capital: 900, act_budget: 2000, capital_types: 500,
  items: [
    item('ค่าใช้สอย', 700),
    item('ค่าบำรุงรักษา', 400, { group_key: 'ค่าใช้สอย', line_group: 'ค่าใช้สอย' }),
    item('ค่าเช่ารถ', 300, { group_key: 'ค่าใช้สอย', line_group: 'ค่าใช้สอย' }),
    item('ค่าวัสดุ', 200, { organization_id: 2, organization_name: 'กองสอง' }),
  ],
}

const data = ref<CapitalItemSettings | undefined>()
const save = vi.fn()
const toast = { add: vi.fn() }
vi.mock('@/queries/useCapitalItems', () => ({
  useCapitalItems: () => ({ data, isLoading: ref(false), isError: ref(false), error: ref(null), refetch: vi.fn() }),
  useSaveCapitalItems: () => ({ mutateAsync: save, isPending: ref(false) }),
}))
vi.mock('@/queries/useFiscalYears', () => ({
  useSelectedFiscalYearReady: () => ({ selected: ref(2569), year: ref(2569) }),
  useFiscalYearOptions: () => ref([{ label: '2569', value: 2569 }]),
}))
vi.mock('primevue/usetoast', () => ({ useToast: () => toast }))

import CapitalItemPage from '../CapitalItemPage.vue'

const render = () => mount(CapitalItemPage, { global: { plugins: [PrimeVue] } })
type Page = ReturnType<typeof render>
const box = (page: Page, name: string) => page.get<HTMLInputElement>(`input[aria-label="นับ ${name} เป็นรายจ่ายลงทุน"]`)
const result = (page: Page) => page.get('#plan-capital-result').text()
const saveButton = (page: Page) => page.findAll('button').find((button) => button.text() === 'บันทึก')!

describe('CapitalItemPage', () => {
  beforeEach(() => {
    data.value = loaded
    vi.clearAllMocks()
  })

  it('compares the chosen items with the plan book while choosing', async () => {
    const page = render()
    expect(result(page)).toBe('ยังขาด 400.00 บาท')
    expect(saveButton(page).attributes('disabled')).toBeDefined()

    await box(page, 'ค่าบำรุงรักษา').setValue(true)

    expect(result(page)).toBe('ตรงกับเล่มแผน')
    expect(page.text()).toContain('1,100.00')
    await box(page, 'ค่าวัสดุ').setValue(true)
    expect(result(page)).toBe('เกินมา 200.00 บาท')
  })

  it('saves only what was chosen', async () => {
    const page = render()
    await box(page, 'ค่าบำรุงรักษา').setValue(true)
    await saveButton(page).trigger('click')
    await flushPromises()

    expect(save).toHaveBeenCalledWith({
      fiscal_year: 2569, plan_capital: 900,
      items: [{ organization_id: 1, expense_type_id: 2, line_name: 'ค่าบำรุงรักษา' }],
    })
    expect(toast.add).toHaveBeenCalledWith(expect.objectContaining({ severity: 'success' }))
  })

  it('counts an item inside a chosen group once', async () => {
    const page = render()
    await box(page, 'ค่าเช่ารถ').setValue(true)
    await box(page, 'ค่าใช้สอย').setValue(true)

    expect(result(page)).toBe('เกินมา 300.00 บาท')
    expect(box(page, 'ค่าเช่ารถ').element.disabled).toBe(true)
    expect(page.text()).toContain('รวมอยู่ใน ค่าใช้สอย ที่เลือกแล้ว')
    await saveButton(page).trigger('click')
    expect(save.mock.calls[0][0].items.map((saved: { line_name: string }) => saved.line_name)).toEqual(['ค่าใช้สอย'])
  })

  it('finds items by unit and tells which earlier choice is gone', async () => {
    data.value = { ...loaded, items: [...loaded.items, item('ค่าจ้างเดิม', 0, { is_capital: true, is_missing: true })] }
    const page = render()
    expect(page.text()).toContain('มี 1 รายการที่เคยเลือก')

    await page.get('input[type="search"]').setValue('กองสอง วัสดุ')

    expect(page.findAll('tbody tr')).toHaveLength(1)
    expect(page.get('tbody').text()).toContain('ค่าวัสดุ')
  })

  it('keeps the choices when saving fails', async () => {
    save.mockRejectedValueOnce(new Error('ล้มเหลว'))
    const page = render()
    await box(page, 'ค่าวัสดุ').setValue(true)
    await saveButton(page).trigger('click')
    await flushPromises()

    expect(toast.add).toHaveBeenCalledWith(expect.objectContaining({ severity: 'error', detail: 'ล้มเหลว' }))
    expect(box(page, 'ค่าวัสดุ').element.checked).toBe(true)
  })

  it('asks for a new report file when the year has no item names', () => {
    data.value = { ...loaded, items: [] }
    expect(render().text()).toContain('ยังไม่มีชื่อรายการ')
  })
})
