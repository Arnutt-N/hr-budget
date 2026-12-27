// @vitest-environment happy-dom
import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import BudgetStatCards from '../BudgetStatCards.vue'

const money = {
  allocated_pba: 10000, allocated: 5200, act_returned: -200, transfer: 0, total_budget: 5000,
  disbursed: 1700, pending: 50, po: 250, total_used: 2000, remaining: 3000,
}

function cards(overrides: Partial<typeof money> | { allocated_pba: null } = {}) {
  const wrapper = mount(BudgetStatCards, { props: { money: { ...money, ...overrides }, loading: false } })
  return wrapper.findAll('.stat-card-container')
}
const labels = (list: ReturnType<typeof cards>) => list.map((card) => card.get('p').text())

describe('BudgetStatCards', () => {
  it('reads from the budget under the act to what is left', () => {
    const list = cards()
    expect(labels(list)).toEqual(['งบตาม พ.ร.บ.', 'งบที่ได้รับจัดสรร', 'งบสุทธิ', 'ใช้ไปแล้ว', 'คงเหลือ'])
    expect(list[1].text()).toContain('52.00% ของ พ.ร.บ.')
    expect(list[3].text()).toContain('40.00%')
  })

  it('leaves out the act for a year without monthly reports, and its share for a unit without a budget of its own', () => {
    const list = cards({ allocated_pba: null })
    expect(labels(list)).toEqual(['งบที่ได้รับจัดสรร', 'งบสุทธิ', 'ใช้ไปแล้ว', 'คงเหลือ'])
    expect(list[0].text()).not.toContain('ของ พ.ร.บ.')
    expect(cards({ allocated_pba: 0 })[1].text()).not.toContain('ของ พ.ร.บ.')
  })

  it('explains the net budget and the spending on their own cards', async () => {
    const [, , net, used] = cards()
    await net.trigger('mouseenter')
    expect(net.get('[role="tooltip"]').text()).toContain('พ.ร.บ. โอนกลับงบประมาณ')
    await used.trigger('mouseenter')
    expect(used.get('[role="tooltip"]').text()).toContain('ไม่รวม PO')
  })

  it('warns when more than the net budget is used', () => {
    const [, , , used, remaining] = cards({ total_used: 6000, remaining: -1000 })
    expect(used.get('[data-test="progress"]').classes()).toContain('text-red-400')
    expect(remaining.text()).toContain('คงเหลือติดลบ')
  })

  it('holds the place of the cards while they load', () => {
    const wrapper = mount(BudgetStatCards, { props: { money: undefined, loading: true } })
    expect(wrapper.findAll('.animate-pulse')).toHaveLength(5)
    expect(wrapper.find('.stat-card-container').exists()).toBe(false)
  })
})
