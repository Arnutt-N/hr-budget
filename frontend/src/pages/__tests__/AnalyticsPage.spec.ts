// @vitest-environment happy-dom
import { describe, expect, test, vi } from 'vitest'
import { ref } from 'vue'
import { mount } from '@vue/test-utils'

const monthly = Array.from({ length: 12 }, () => 10)
const monthlyActual = Array.from({ length: 12 }, () => 5)
function cumulative(values: number[]): number[] {
  let sum = 0
  return values.map((value) => (sum += value))
}

vi.mock('@/queries/useFiscalYears', () => ({
  useSelectedFiscalYear: () => ({ current: ref(2569), selected: ref(2569) }),
  useSelectedFiscalYearReady: () => ({
    current: ref(2569),
    selected: ref(2569),
    ready: ref(true),
    year: ref(2569),
  }),
}))
vi.mock('@/queries/useBudgetExecution', () => ({
  useExecutionYears: () => ({ data: ref([]) }),
}))
vi.mock('@/queries/useAnalytics', () => ({
  useComparison: () => ({
    data: ref({ dimension: 'quarter', scope: 'all', rows: [], data_source: 'tracking', as_of_date: null }),
    isLoading: ref(false),
    isError: ref(false),
    error: ref(null),
    refetch: vi.fn(),
  }),
  useForecast: () => ({
    data: ref({
      scope: 'all',
      total_allocated: 1200,
      labels: Array.from({ length: 12 }, (_, index) => `เดือน ${index + 1}`),
      forecast_monthly: monthly,
      actual_monthly: monthlyActual,
      forecast_cumulative: cumulative(monthly),
      actual_cumulative: cumulative(monthlyActual),
      data_source: 'tracking',
      as_of_date: null,
    }),
    isLoading: ref(false),
    isError: ref(false),
    error: ref(null),
    refetch: vi.fn(),
  }),
  useRequestVsApproved: () => ({
    data: ref(null),
    isLoading: ref(false),
    isError: ref(false),
    error: ref(null),
    refetch: vi.fn(),
  }),
}))
vi.mock('@/queries/useBudgetDocuments', () => ({
  useQuarterlyVsActual: () => ({
    data: ref({
      fiscal_year: 2569,
      organization_id: null,
      data_source: 'snapshot',
      as_of_date: null,
      quarters: [
        { quarter: 1, label: 'ไตรมาส 1', plan_amount: 300, actual_disbursed: 0, budget: 0, execution_pct: 0, status: 'behind' },
        { quarter: 2, label: 'ไตรมาส 2', plan_amount: 600, actual_disbursed: 0, budget: 0, execution_pct: 0, status: 'behind' },
        { quarter: 3, label: 'ไตรมาส 3', plan_amount: 900, actual_disbursed: 0, budget: 0, execution_pct: 0, status: 'behind' },
        { quarter: 4, label: 'ไตรมาส 4', plan_amount: 1200, actual_disbursed: 0, budget: 0, execution_pct: 0, status: 'behind' },
      ],
      totals: { plan_amount: 3000, actual_disbursed: 0, execution_pct: 0, status: 'behind' },
    }),
    isLoading: ref(false),
    isError: ref(false),
    error: ref(null),
    refetch: vi.fn(),
  }),
}))

import AnalyticsPage from '../AnalyticsPage.vue'

const planMonthly = [100, 100, 100, 200, 200, 200, 300, 300, 300, 400, 400, 400]

const stubs = {
  Tabs: { template: '<div><slot /></div>' },
  TabList: { template: '<div><slot /></div>' },
  Tab: { template: '<div><slot /></div>' },
  TabPanels: { template: '<div><slot /></div>' },
  TabPanel: { template: '<div><slot /></div>' },
  QueryErrorState: true,
  ComparisonChart: true,
  RequestApprovalChart: true,
  Select: { template: '<div />' },
  SelectButton: {
    props: ['modelValue', 'options', 'optionLabel', 'optionValue'],
    emits: ['update:modelValue'],
    template:
      '<div class="select-button"><button v-for="o in options" :key="String(o.value)" type="button" @click="$emit(\'update:modelValue\', o.value)">{{ o.label }}</button></div>',
  },
  ForecastChart: {
    props: ['labels', 'forecastMonthly', 'actualMonthly', 'forecastCumulative', 'actualCumulative'],
    template:
      '<div class="forecast">{{ (forecastMonthly || []).join(",") }}|{{ (forecastCumulative || []).join(",") }}</div>',
  },
}

function mountPage() {
  return mount(AnalyticsPage, { global: { stubs } })
}

describe('AnalyticsPage forecast baseline', () => {
  test('keeps the equal-monthly backend forecast by default', () => {
    const wrapper = mountPage()
    expect(wrapper.find('.forecast').text()).toBe(
      `${monthly.join(',')}|${cumulative(monthly).join(',')}`,
    )
    expect(wrapper.text()).toContain('เกณฑ์เปรียบเทียบ: ค่าเฉลี่ยเท่ากัน 12 เดือน (Linear)')
  })

  test('switches to the quarterly plan split into 12 monthly values', async () => {
    const wrapper = mountPage()

    const planButton = wrapper
      .findAll('button')
      .find((button) => button.text() === 'แผนรายไตรมาส')
    expect(planButton).toBeDefined()
    await planButton!.trigger('click')

    expect(wrapper.find('.forecast').text()).toBe(
      `${planMonthly.join(',')}|${cumulative(planMonthly).join(',')}`,
    )
    expect(wrapper.text()).toContain('เกณฑ์เปรียบเทียบ: แผนรายไตรมาสจากแผนปฏิบัติการฯ')
  })
})
