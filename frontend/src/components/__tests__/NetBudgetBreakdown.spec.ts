// @vitest-environment happy-dom
import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import NetBudgetBreakdown from '../NetBudgetBreakdown.vue'

const budget = { allocatedPba: 1000, allocatedReceived: 900, actReturned: -50, transfer: 0, totalBudget: 850 }

function lines(props: Partial<InstanceType<typeof NetBudgetBreakdown>['$props']> = {}): string[][] {
  const wrapper = mount(NetBudgetBreakdown, { props: { ...budget, ...props } })
  return wrapper.findAll('dl > div').map((line) => [line.get('dt').text(), line.get('dd').text()])
}

describe('NetBudgetBreakdown', () => {
  it('sums the allocation received and its transfers to the net budget', () => {
    expect(lines()).toEqual([
      ['งบตาม พ.ร.บ.', '1,000.00'],
      ['งบที่ได้รับจัดสรร', '900.00'],
      ['พ.ร.บ. โอนกลับงบประมาณ', '-50.00'],
      ['โอนเปลี่ยนแปลง (สุทธิ)', '0.00'],
      ['งบสุทธิ', '850.00'],
    ])
  })

  it('shows the allocation received even when it equals the budget under the act', () => {
    expect(lines({ allocatedReceived: 1000 }).slice(0, 2)).toEqual([
      ['งบตาม พ.ร.บ.', '1,000.00'],
      ['งบที่ได้รับจัดสรร', '1,000.00'],
    ])
  })

  it('adds what other units spend of the net budget', () => {
    expect(lines({ allocatedReceived: 1000, movedAllocate: 200, movedOnBehalf: 50 }).slice(-4)).toEqual([
      ['งบสุทธิ', '850.00'],
      ['โอนจัดสรร', '200.00'],
      ['โอนเบิกแทน', '50.00'],
      ['หน่วยเจ้าของงบใช้เอง', '600.00'],
    ])
  })

  it('starts from the allocation when the year has no figure under the act', () => {
    expect(lines({ allocatedPba: null, transfer: 25 })).toEqual([
      ['งบที่ได้รับจัดสรร', '900.00'],
      ['พ.ร.บ. โอนกลับงบประมาณ', '-50.00'],
      ['โอนเปลี่ยนแปลง (สุทธิ)', '+25.00'],
      ['งบสุทธิ', '850.00'],
    ])
  })
})
