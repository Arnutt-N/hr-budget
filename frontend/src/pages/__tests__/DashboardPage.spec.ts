// @vitest-environment happy-dom
import { mount } from '@vue/test-utils'
import { ref } from 'vue'
import { describe, expect, it, vi } from 'vitest'

vi.mock('@/queries/useDashboard', () => ({
  useDashboardSummary: () => ({
    data: ref({
      fiscal_year: 2568,
      allocated: 246684200,
      allocated_pba: 246684200,
      allocated_received: 246684200,
      transfer: -2905649.94,
      total_budget: 243778550.06,
      disbursed: 247771011.08,
      pending: 0,
      po: 0,
      total_used: 247771011.08,
      remaining: -3992461.02,
      used_percent: 101.6,
      as_of_date: '2025-09-30',
      data_source: 'snapshot',
    }),
    isError: ref(false),
    isLoading: ref(false),
  }),
  useMonthlyChart: () => ({
    data: ref({
      labels: [],
      data: [],
      cumulative_data: [],
      unclassified_count: 2,
      unclassified_amount: 30,
      data_source: 'snapshot',
      as_of_date: '2025-09-30',
    }),
    isError: ref(false),
    isLoading: ref(false),
  }),
}))

import DashboardPage from '../DashboardPage.vue'

function mountPage() {
  return mount(DashboardPage, {
    global: {
      stubs: {
        PageHeader: true,
        StatCard: true,
        MonthlyExpenditureChart: true,
        QueryErrorState: true,
        SelectButton: true,
      },
    },
  })
}

describe('DashboardPage', () => {
  it('explains why unclassified expenditure does not appear in the monthly chart', () => {
    const wrapper = mountPage()
    expect(wrapper.text()).toContain('2 รายการที่ไม่ระบุเดือนหรือระบุเดือนไม่ถูกต้อง')
    expect(wrapper.text()).toContain('30.00 บาท จึงไม่แสดงในกราฟ')
  })

  it('shows the snapshot badge and source label', () => {
    const wrapper = mountPage()
    expect(wrapper.text()).toContain('ข้อมูลสะสม ณ วันที่ 2025-09-30')
    expect(wrapper.text()).toContain('รายงานสะสม')
  })
})
