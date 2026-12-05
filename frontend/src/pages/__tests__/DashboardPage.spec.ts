// @vitest-environment happy-dom
import { mount } from '@vue/test-utils'
import { ref } from 'vue'
import { describe, expect, it, vi } from 'vitest'

vi.mock('@/queries/useDashboard', () => ({
  useDashboardSummary: () => ({ data: ref(null), isError: ref(false), isLoading: ref(false) }),
  useMonthlyChart: () => ({
    data: ref({ labels: [], data: [], unclassified_count: 2, unclassified_amount: 30 }),
    isError: ref(false),
    isLoading: ref(false),
  }),
}))

import DashboardPage from '../DashboardPage.vue'

describe('DashboardPage', () => {
  it('explains why unclassified expenditure does not appear in the monthly chart', () => {
    const wrapper = mount(DashboardPage, {
      global: { stubs: { PageHeader: true, StatCard: true, MonthlyExpenditureChart: true, QueryErrorState: true } },
    })
    expect(wrapper.text()).toContain('2 รายการที่ไม่ระบุเดือนหรือระบุเดือนไม่ถูกต้อง')
    expect(wrapper.text()).toContain('30.00 บาท จึงไม่แสดงในกราฟ')
  })
})
