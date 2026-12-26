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
      act_returned: 0,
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
      labels: [
        'ต.ค.', 'พ.ย.', 'ธ.ค.', 'ม.ค.', 'ก.พ.', 'มี.ค.',
        'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.',
      ],
      data: [1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12],
      cumulative_data: [1, 3, 6, 10, 15, 21, 28, 36, 45, 55, 66, 78],
      unclassified_count: 2,
      unclassified_amount: 30,
      data_source: 'snapshot',
      as_of_date: '2025-09-30',
    }),
    isError: ref(false),
    isLoading: ref(false),
  }),
}))

vi.mock('@/queries/useBudgetDocuments', () => ({
  useExpenditureNature: () => ({
    data: ref({
      fiscal_year: 2568,
      organization_id: null,
      rows: [
        { expenditure_nature: 'recurring', total_allocated: 700, manual_allocated: 700, computed_allocated: 0, line_count: 1 },
        { expenditure_nature: 'capital', total_allocated: 300, manual_allocated: 0, computed_allocated: 300, line_count: 1 },
      ],
      totals: { total_allocated: 1000, manual_allocated: 700, computed_allocated: 300, line_count: 2 },
    }),
  }),
  useQuarterlyVsActual: () => ({
    data: ref({
      fiscal_year: 2568,
      organization_id: null,
      data_source: 'snapshot',
      as_of_date: '2025-09-30',
      quarters: [
        { quarter: 1, label: 'ไตรมาส 1', plan_amount: 300, actual_disbursed: 0, budget: 0, execution_pct: 0, status: 'behind' },
        { quarter: 2, label: 'ไตรมาส 2', plan_amount: 600, actual_disbursed: 0, budget: 0, execution_pct: 0, status: 'behind' },
        { quarter: 3, label: 'ไตรมาส 3', plan_amount: 900, actual_disbursed: 0, budget: 0, execution_pct: 0, status: 'behind' },
        { quarter: 4, label: 'ไตรมาส 4', plan_amount: 1200, actual_disbursed: 0, budget: 0, execution_pct: 0, status: 'behind' },
      ],
      totals: { plan_amount: 3000, actual_disbursed: 0, execution_pct: 0, status: 'behind' },
    }),
  }),
}))

vi.mock('@/queries/useFiscalYears', () => ({
  useSelectedFiscalYear: () => ({ current: ref(2568), selected: ref(2568) }),
  useSelectedFiscalYearReady: () => ({
    current: ref(2568),
    selected: ref(2568),
    ready: ref(true),
    year: ref(2568),
  }),
}))
vi.mock('@/queries/useOrganizations', () => ({
  useOrganizationList: () => ({ data: ref([]) }),
}))
vi.mock('@/queries/usePermissions', () => ({
  useMyPermissions: () => ({
    data: ref({ is_super_admin: false, has_all_orgs: false, permissions: [] }),
  }),
}))

import DashboardPage from '../DashboardPage.vue'

function mountPage() {
  return mount(DashboardPage, {
    global: {
      stubs: {
        PageHeader: { template: '<div><slot /></div>' },
        StatCard: {
          props: ['label', 'value', 'sub'],
          template: '<div>{{ label }}:{{ value }}<span v-if="sub">{{ sub }}</span></div>',
        },
        MonthlyExpenditureChart: {
          props: ['labels', 'data', 'plan'],
          template: '<div class="chart">{{ (plan || []).join(",") }}</div>',
        },
        QueryErrorState: true,
        SelectButton: true,
        Select: true,
      },
    },
  })
}

describe('DashboardPage', () => {
  it('explains why unclassified expenditure does not appear in the monthly chart', () => {
    const wrapper = mountPage()
    expect(wrapper.text()).toContain('2 รายการที่ไม่ระบุเดือนหรือระบุเดือนไม่ถูกต้อง')
    expect(wrapper.text()).toContain('30.00 จึงไม่แสดงในกราฟ')
  })

  it('shows the snapshot badge and source label', () => {
    const wrapper = mountPage()
    expect(wrapper.text()).toContain('ข้อมูลสะสม ณ วันที่ 30 ก.ย. 2568')
    expect(wrapper.text()).toContain('รายงานสะสม')
  })

  it('renders the recurring vs capital nature card with percentages', () => {
    const wrapper = mountPage()
    const text = wrapper.text()
    expect(text).toContain('รายจ่ายประจำ vs รายจ่ายลงทุน')
    expect(text).toContain('700.00')
    expect(text).toContain('70%')
    expect(text).toContain('300.00')
    expect(text).toContain('30%')
  })

  it('builds a 12-value monthly plan overlay from the quarterly plans', () => {
    const wrapper = mountPage()
    expect(wrapper.find('.chart').text()).toBe(
      '100,100,100,200,200,200,300,300,300,400,400,400',
    )
  })
})
