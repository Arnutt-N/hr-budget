// @vitest-environment happy-dom
import { mount } from '@vue/test-utils'
import { expect, it } from 'vitest'
import UsedBudgetBreakdown from '../UsedBudgetBreakdown.vue'

it('lists the spending columns of the monthly report and its two percentages', () => {
  const wrapper = mount(UsedBudgetBreakdown, {
    props: { disbursed: 1700, pending: 50, po: 250, totalUsed: 2000, totalBudget: 5000 },
  })

  expect(wrapper.findAll('dl > div').map((line) => [line.get('dt').text(), line.get('dd').text()])).toEqual([
    ['เบิกจ่าย', '1,700.00'],
    ['ขออนุมัติวงเงิน', '50.00'],
    ['ก่อหนี้ผูกพัน (PO)', '250.00'],
    ['ใช้ไปแล้ว', '2,000.00'],
    ['ไม่รวม PO', '34.00%'],
    ['รวม PO', '40.00%'],
  ])
})
