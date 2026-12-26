// @vitest-environment happy-dom
import { mount, RouterLinkStub } from '@vue/test-utils'
import { ref } from 'vue'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import type { DisbursementKpiResult, DisbursementKpiScore } from '@/types/disbursement-kpi'

const score = (key: DisbursementKpiScore['key'], extra: Partial<DisbursementKpiScore>): DisbursementKpiScore => ({
  key, amount: 0, percent: 0, level: 0, targets: [33, 38.5, 44, 49.5, 55], to_level_1: 0, to_level_5: 0, ...extra,
})

const loaded: DisbursementKpiResult = {
  fiscal_year: 2569, is_configured: true, deduct_act_returned: false,
  rounds: [
    {
      round: 1, as_of_date: '2026-03-23', base: 1000, act_returned: 0,
      indicators: [score('spending', { percent: 61, level: 5 }), score('disbursement', { percent: 44, level: 3, to_level_5: 110 })],
    },
    {
      round: 2, as_of_date: '2026-07-31', base: 1000, act_returned: -100,
      indicators: [score('spending', { percent: 101.5, level: 5 }), score('disbursement', { percent: 70, to_level_1: 60, to_level_5: 230 })],
    },
  ],
}

const data = ref<DisbursementKpiResult | undefined>()
const isPending = ref(false)
vi.mock('@/queries/useDisbursementKpi', () => ({
  useDisbursementKpi: () => ({ data, isPending, isError: ref(false), error: ref(null), refetch: vi.fn() }),
}))

import DisbursementKpiSection from '../DisbursementKpiSection.vue'

const render = (props = {}) =>
  mount(DisbursementKpiSection, {
    props: { year: 2569, orgId: null, ...props },
    global: { stubs: { RouterLink: RouterLinkStub } },
  })

describe('DisbursementKpiSection', () => {
  beforeEach(() => {
    data.value = loaded
    isPending.value = false
  })

  it('does not claim that targets are missing while the fiscal year is still loading', () => {
    data.value = undefined
    isPending.value = true

    expect(render({ year: undefined }).text()).not.toContain('ยังไม่ได้ตั้งเป้าหมาย')
  })

  it('shows the running round first, with the level and the missing baht of each indicator', () => {
    const text = render().text()

    expect(text.indexOf('รอบที่ 2')).toBeLessThan(text.indexOf('รอบที่ 1'))
    expect(text).toContain('ไม่ถึงระดับ 1 (ไม่ได้คะแนน)')
    expect(text).toContain('ขาด 60.00 บาท จะถึงระดับ 1')
    expect(text).toContain('ขาด 230.00 บาท จะถึงระดับ 5')
    expect(text).toContain('ระดับ 3.00 จาก 5')
    expect(text).toContain('ถึงเป้าหมายสูงสุดแล้ว')
  })

  it('keeps a rate above 100% inside the bar', () => {
    const bar = render().find('[aria-hidden="true"] > .h-3')

    expect(bar.attributes('style')).toContain('width: 100%')
  })

  it('says which budget the rate is measured against', () => {
    expect(render().text()).toContain('(ไม่ได้หักเงินคืนตาม พ.ร.บ. 100.00 บาท)')

    data.value = { ...loaded, deduct_act_returned: true, rounds: [loaded.rounds[0], { ...loaded.rounds[1], base: 900 }] }
    const page = render()
    expect(page.text()).toContain('(หักเงินคืนตาม พ.ร.บ. 100.00 บาท)')
    // Money returned after March does not change the budget of the first round.
    expect(page.findAll('h3').map((heading) => heading.text().split('คิดจากงบ ')[1])).toEqual(['900.00 บาท', '1,000.00 บาท'])
  })

  it('warns when the figures cover only some units', () => {
    expect(render().text()).not.toContain('เฉพาะหน่วยงานที่แสดง')
    expect(render({ isPartial: true }).text()).toContain('เฉพาะหน่วยงานที่แสดง')
  })

  it('tells a year without targets from a year without a report', () => {
    data.value = { ...loaded, fiscal_year: 2571, is_configured: false, rounds: [] }
    expect(render().text()).toContain('ยังไม่ได้ตั้งเป้าหมายการเบิกจ่ายของปี 2571')

    data.value = { ...loaded, rounds: [] }
    expect(render().text()).toContain('ยังไม่มีรายงานผลเบิกจ่าย')
  })

  it('links to the settings only for those who can open them', () => {
    expect(render().findComponent(RouterLinkStub).exists()).toBe(false)
    expect(render({ canConfigure: true }).findComponent(RouterLinkStub).props('to')).toBe('/disbursement-kpi')
  })
})
