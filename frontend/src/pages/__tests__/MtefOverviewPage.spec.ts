// @vitest-environment happy-dom
import { describe, expect, test, vi } from 'vitest'
import { ref } from 'vue'
import { mount } from '@vue/test-utils'

vi.mock('@/queries/useFiscalYears', () => ({
  useSelectedFiscalYear: () => ({ current: ref(2569), selected: ref(2569) }),
  useFiscalYearOptions: () => ref([{ label: '2569', value: 2569 }]),
}))
vi.mock('@/queries/useOrganizations', () => ({
  useOrganizationList: () => ({ data: ref([{ id: 7, name_th: 'กองทดสอบ' }]) }),
}))
vi.mock('@/queries/useBudgetDocuments', () => ({
  useMtefSummary: () => ({
    data: ref({
      base_fiscal_year: 2569,
      organization_id: null,
      rows: [
        { target_fiscal_year: 2571, projection_type: 'approved_act', budget_source: 'budgetary', row_count: 1, total_amount: 50 },
        { target_fiscal_year: 2571, projection_type: 'forward_estimate', budget_source: 'budgetary', row_count: 1, total_amount: 100 },
        { target_fiscal_year: 2572, projection_type: 'forward_estimate', budget_source: 'budgetary', row_count: 1, total_amount: 200 },
      ],
    }),
    isLoading: ref(false),
    isError: ref(false),
    error: ref(null),
    refetch: vi.fn(),
  }),
  useMtefByAgency: () => ({
    data: ref({
      base_fiscal_year: 2569,
      rows: [{ organization_id: 7, org_name: 'กองทดสอบ', target_fiscal_year: 2571, total_amount: 150 }],
    }),
    isLoading: ref(false),
    isError: ref(false),
    error: ref(null),
    refetch: vi.fn(),
  }),
  useNonBudgetaryFunds: () => ({
    data: ref({
      base_fiscal_year: 2569,
      organization_id: null,
      rows: [
        { id: 1, base_fiscal_year: 2569, target_fiscal_year: 2570, organization_id: 7, fund_name: 'กองทุนทดสอบ', metric_category: 'opening_balance', amount: 900, notes: null, org_name: 'กองทดสอบ' },
      ],
    }),
    isLoading: ref(false),
    isError: ref(false),
    error: ref(null),
    refetch: vi.fn(),
  }),
  useStrategicLinks: () => ({
    data: ref({ fiscal_year: 2569, organization_id: null, nodes: [], links: [] }),
    isLoading: ref(false),
    isError: ref(false),
    error: ref(null),
    refetch: vi.fn(),
  }),
}))

import MtefOverviewPage from '../MtefOverviewPage.vue'

const stubs = {
  PageHeader: { template: '<div><slot /></div>' },
  QueryErrorState: true,
  ListEmptyState: { props: ['message'], template: '<div>{{ message }}</div>' },
  Select: { template: '<div />' },
  Tabs: { template: '<div><slot /></div>' },
  TabList: { template: '<div><slot /></div>' },
  Tab: { template: '<div><slot /></div>' },
  TabPanels: { template: '<div><slot /></div>' },
  TabPanel: { template: '<div><slot /></div>' },
  DataTable: true,
  Column: true,
  Tag: { props: ['value'], template: '<span class="tag">{{ value }}</span>' },
  GroupedBarChart: {
    props: ['labels', 'series'],
    template:
      '<div class="grouped">{{ labels.join(",") }}|{{ series.map((s) => s.label + ":" + s.data.join("/")).join(";") }}</div>',
  },
}

function mountPage() {
  return mount(MtefOverviewPage, { global: { stubs } })
}

describe('MtefOverviewPage', () => {
  test('builds one grouped series per projection type across target years', () => {
    const wrapper = mountPage()
    const chart = wrapper.find('.grouped')
    expect(chart.text()).toContain('2571,2572')
    expect(chart.text()).toContain('งบที่อนุมัติ:50/0')
    expect(chart.text()).toContain('ประมาณการล่วงหน้า:100/200')
    // actual_prior has no rows, so the all-zero series is dropped.
    expect(chart.text()).not.toContain('ผลเบิกจ่ายจริงปีก่อน')
  })

  test('groups outside-budget rows by fund and metric category', () => {
    const wrapper = mountPage()
    const text = wrapper.text()
    expect(text).toContain('กองทุนทดสอบ · ยอดยกมา')
  })

  test('explains the empty strategic linkage data', () => {
    const wrapper = mountPage()
    expect(wrapper.text()).toContain('ยังไม่มีข้อมูลความเชื่อมโยงยุทธศาสตร์ในปีฐานนี้')
  })
})
