// @vitest-environment happy-dom
import { mount } from '@vue/test-utils'
import { ref } from 'vue'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import type { ExpenseTypeBreakdown, ExpenseTypeRow } from '@/types/dashboard'

function type(id: number, name: string, nature: ExpenseTypeRow['nature'], money: [number, number, number]): ExpenseTypeRow {
  const [allocated_pba, total_budget, total_used] = money
  return {
    id, name, nature, is_by_item: false, allocated_pba, total_budget, total_used,
    remaining: total_budget - total_used,
    used_percent: total_budget > 0 ? (total_used * 100) / total_budget : 0,
  }
}

const breakdown: ExpenseTypeBreakdown = {
  fiscal_year: 2569,
  data_source: 'snapshot',
  as_of_date: '2026-09-30',
  types: [
    type(1, 'งบบุคลากร', 'recurring', [300, 400, 440]),
    type(2, 'งบดำเนินงาน', 'recurring', [300, 200, 100]),
    type(3, 'งบลงทุน', 'capital', [400, 200, 60]),
  ],
  unspecified: null,
  integrated: null,
  capital_items: { is_configured: false, missing: 0 },
}

const data = ref<ExpenseTypeBreakdown | undefined>()
vi.mock('@/queries/useDashboard', () => ({
  useExpenseTypes: () => ({ data, isLoading: ref(false), isError: ref(false), error: ref(null), refetch: vi.fn() }),
}))

import BudgetExpenseTypeSection from '../BudgetExpenseTypeSection.vue'

function render() {
  return mount(BudgetExpenseTypeSection, { props: { year: 2569, orgId: null }, global: { stubs: { QueryErrorState: true } } })
}

describe('BudgetExpenseTypeSection', () => {
  beforeEach(() => {
    data.value = breakdown
  })

  it('compares the shares of recurring and capital spending for each measure', () => {
    const shares = render().findAll('li').map((stack) => stack.findAll('p > span').map((part) => part.text()))

    expect(shares).toEqual([
      ['รายจ่ายประจำ 600.00 (60.0%)', 'รายจ่ายลงทุน 400.00 (40.0%)'],
      ['รายจ่ายประจำ 600.00 (75.0%)', 'รายจ่ายลงทุน 200.00 (25.0%)'],
      ['รายจ่ายประจำ 540.00 (90.0%)', 'รายจ่ายลงทุน 60.00 (10.0%)'],
    ])
  })

  it('lists every type with a subtotal and a total', () => {
    const rows = render().findAll('tbody tr, tfoot tr').map((row) => [
      row.get('th').text(), ...row.findAll('td').slice(1).map((cell) => cell.text()),
    ])

    expect(rows).toEqual([
      ['งบบุคลากร', '300.00', '400.00', '440.00', '-40.00', '110.0%'],
      ['งบดำเนินงาน', '300.00', '200.00', '100.00', '100.00', '50.0%'],
      ['รวมรายจ่ายประจำ', '600.00', '600.00', '540.00', '60.00', '90.0%'],
      ['งบลงทุน', '400.00', '200.00', '60.00', '140.00', '30.0%'],
      ['รวมทั้งหมด', '1,000.00', '800.00', '600.00', '200.00', '75.0%'],
    ])
  })

  it('draws all bars on the scale of the largest amount', () => {
    const bars = render().findAll('tbody tr')[3].findAll('td')[0].findAll('div > div')

    expect(bars.slice(0, 2).map((bar) => (bar.element as HTMLElement).style.width)).toEqual([
      `${(200 / 440) * 100}%`, `${(60 / 440) * 100}%`,
    ])
  })

  it('shows money without a type apart instead of spreading it', () => {
    data.value = {
      ...breakdown,
      unspecified: { allocated_pba: 0, total_budget: 200, total_used: 0, remaining: 200, used_percent: 0 },
    }
    const wrapper = render()

    expect(wrapper.findAll('li')[1].text()).toContain('ไม่ระบุประเภท 200.00 (20.0%)')
    expect(wrapper.findAll('li')[0].text()).not.toContain('ไม่ระบุประเภท')
    expect(wrapper.get('tfoot').text()).toContain('1,000.00')
    expect(wrapper.text()).toContain('เอกสารผลเบิกจ่ายไม่ได้บอกว่าอยู่ในงบใด')
  })

  it('lists the capital items of another type under capital spending', () => {
    data.value = {
      ...breakdown,
      types: [
        type(2, 'งบดำเนินงาน', 'recurring', [200, 150, 80]),
        { ...type(2, 'งบดำเนินงาน', 'capital', [100, 50, 20]), is_by_item: true },
        type(3, 'งบลงทุน', 'capital', [400, 200, 60]),
      ],
      capital_items: { is_configured: true, missing: 0 },
    }
    const wrapper = render()
    const rows = wrapper.findAll('tbody tr').map((row) => [row.get('th').text(), row.findAll('td')[1].text()])

    expect(rows).toEqual([
      ['งบดำเนินงาน', '200.00'], ['รวมรายจ่ายประจำ', '200.00'],
      ['งบดำเนินงาน (ส่วนที่เป็นรายจ่ายลงทุน)', '100.00'], ['งบลงทุน', '400.00'], ['รวมรายจ่ายลงทุน', '500.00'],
    ])
    expect(wrapper.text()).toContain('ผู้ดูแลระบบตั้งไว้ตามเล่มแผนของปี 2569')
    expect(wrapper.text()).not.toContain('ยังไม่ได้ตั้งค่า')
  })

  it('warns when the year has no setting or a chosen item is gone', () => {
    expect(render().text()).toContain('ยังไม่ได้ตั้งค่ารายการรายจ่ายลงทุน')
    data.value = { ...breakdown, capital_items: { is_configured: true, missing: 2 } }
    expect(render().get('[role="status"]').text()).toContain('มี 2 รายการ')
  })

  it('shows integrated plans under the total without adding them', () => {
    const money = { allocated_pba: 50, total_budget: 40, total_used: 30, remaining: 10, used_percent: 75 }
    data.value = { ...breakdown, integrated: { ...money, plans: [{ ...money, name: 'แผนงานบูรณาการตัวอย่าง' }] } }
    const rows = render().findAll('tfoot tr').map((row) => [
      row.get('th').text(), ...row.findAll('td').map((cell) => cell.text()).filter(Boolean),
    ])

    expect(rows).toEqual([
      ['รวมทั้งหมด', '1,000.00', '800.00', '600.00', '200.00', '75.0%'],
      ['ในจำนวนนี้เป็นงบบูรณาการ', '50.00', '40.00', '30.00', '10.00', '75.0%'],
      ['แผนงานบูรณาการตัวอย่าง', '50.00', '40.00', '30.00', '10.00', '75.0%'],
    ])
  })

  it('says so when the reports of the year have no split', () => {
    data.value = { ...breakdown, types: [] }

    expect(render().text()).toContain('ยังไม่มีข้อมูลแยกประเภทงบ')
    expect(render().find('table').exists()).toBe(false)
  })
})
