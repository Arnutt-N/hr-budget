// @vitest-environment happy-dom
import { describe, expect, test, vi } from 'vitest'
import { ref } from 'vue'
import { mount } from '@vue/test-utils'

const permissions = ref<string[]>([])

const dashboardData = ref({
  fiscal_year: 2569,
  scope: 'all',
  kpi_level: 'agency_goal',
  quarter: null,
  org_id: null,
  data_source: 'snapshot',
  as_of_date: '2026-09-30',
  summary: { on_track: 0, warning: 1, critical: 0, pending: 0, exceeded: 0 },
  rows: [
    {
      id: 9,
      kpi_definition_id: 4,
      kpi_code: 'KPI_01',
      kpi_name_th: 'อัตราความสำเร็จการดำเนินงาน',
      kpi_name_en: null,
      metric_type: 'percentage',
      unit: '%',
      kpi_level: 'agency_goal',
      indicator_category: 'quantity',
      service_goal_text: null,
      fiscal_year: 2569,
      period_type: 'yearly',
      period_value: null,
      target_value: 100,
      threshold_warning: 60,
      threshold_critical: 40,
      target: 100,
      plan_id: null,
      project_id: null,
      activity_id: null,
      budget_line_item_id: null,
      budget_type_id: null,
      organization_id: null,
      notes: null,
      is_active: 1,
      period_start_date: null,
      period_end_date: null,
      owners: [
        {
          kpi_target_id: 9,
          organization_id: 3,
          org_name: 'กอง ก.',
          ownership_role: 'lead',
          sub_target_value: null,
          sub_target_note: null,
        },
      ],
      latest_actual: {
        id: 31,
        kpi_target_id: 9,
        actual_value: 75.5,
        recorded_date: '2026-12-31',
        achievement_rate: 75.5,
        variance: -24.5,
        status: 'warning',
      },
      achievement_rate: 75.5,
      variance: -24.5,
      status: 'warning',
      budget_execution_pct: 80,
    },
  ],
})

vi.mock('@/queries/useFiscalYears', () => ({
  useSelectedFiscalYearReady: () => ({
    current: ref(2569),
    selected: ref(2569),
    ready: ref(true),
    year: ref(2569),
  }),
  useFiscalYearOptions: () => ref([{ label: '2569', value: 2569 }]),
}))
vi.mock('@/queries/usePermissions', () => ({
  useMyPermissions: () => ({ data: ref({ is_super_admin: false, permissions: permissions.value }) }),
}))
vi.mock('@/queries/useKpi', () => ({
  useKpiDashboard: () => ({
    data: dashboardData,
    isLoading: ref(false),
    isError: ref(false),
    error: ref(null),
    refetch: vi.fn(),
  }),
}))
vi.mock('@/components/KpiActualEntryModal.vue', () => ({
  default: { props: ['visible', 'target'], template: '<div data-test="entry-modal" />' },
}))

import KpiDashboardPage from '../KpiDashboardPage.vue'

function mountPage() {
  return mount(KpiDashboardPage, {
    global: {
      stubs: {
        Select: true,
        Tabs: { props: ['value'], template: '<div><slot /></div>' },
        TabList: true,
        Tab: true,
      },
    },
  })
}

describe('KpiDashboardPage', () => {
  test('renders the status chip and hides the record button without kpi.record_actual', () => {
    permissions.value = ['kpi.view']
    const wrapper = mountPage()
    expect(wrapper.text()).toContain('อัตราความสำเร็จการดำเนินงาน')
    expect(wrapper.text()).toContain('เฝ้าระวัง')
    expect(wrapper.text()).not.toContain('บันทึกผลจริง')
  })

  test('shows the record button when the user holds kpi.record_actual', () => {
    permissions.value = ['kpi.view', 'kpi.record_actual']
    const wrapper = mountPage()
    expect(wrapper.text()).toContain('บันทึกผลจริง')
  })
})
