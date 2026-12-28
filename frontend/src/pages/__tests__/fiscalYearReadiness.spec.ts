// @vitest-environment happy-dom
import { beforeEach, describe, expect, test, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { QueryClient, VueQueryPlugin } from '@tanstack/vue-query'
import fs from 'node:fs'
import path from 'node:path'
import { fileURLToPath } from 'node:url'

const api = vi.hoisted(() => ({
  fetchFiscalYears: vi.fn(),
  fetchOrganizations: vi.fn(),
  fetchMtefSummary: vi.fn(),
  fetchMtefByAgency: vi.fn(),
  fetchNonBudgetaryFunds: vi.fn(),
  fetchStrategicLinks: vi.fn(),
  fetchQuarterlyVsActual: vi.fn(),
  fetchDashboardSummary: vi.fn(),
  fetchMonthlyChart: vi.fn(),
  fetchExpenseTypes: vi.fn(),
  fetchDisbursementKpi: vi.fn(),
  fetchMyPermissions: vi.fn(),
}))

vi.mock('@/api/fiscalYears', async (importOriginal) => ({
  ...(await importOriginal<typeof import('@/api/fiscalYears')>()),
  fetchFiscalYears: api.fetchFiscalYears,
}))
vi.mock('@/api/organizations', async (importOriginal) => ({
  ...(await importOriginal<typeof import('@/api/organizations')>()),
  fetchOrganizations: api.fetchOrganizations,
}))
vi.mock('@/api/budgetDocuments', async (importOriginal) => ({
  ...(await importOriginal<typeof import('@/api/budgetDocuments')>()),
  fetchMtefSummary: api.fetchMtefSummary,
  fetchMtefByAgency: api.fetchMtefByAgency,
  fetchNonBudgetaryFunds: api.fetchNonBudgetaryFunds,
  fetchStrategicLinks: api.fetchStrategicLinks,
  fetchQuarterlyVsActual: api.fetchQuarterlyVsActual,
}))
vi.mock('@/api/dashboard', async (importOriginal) => ({
  ...(await importOriginal<typeof import('@/api/dashboard')>()),
  fetchDashboardSummary: api.fetchDashboardSummary,
  fetchMonthlyChart: api.fetchMonthlyChart,
  fetchExpenseTypes: api.fetchExpenseTypes,
}))
vi.mock('@/api/disbursementKpi', async (importOriginal) => ({
  ...(await importOriginal<typeof import('@/api/disbursementKpi')>()),
  fetchDisbursementKpi: api.fetchDisbursementKpi,
}))
vi.mock('vue-router', () => ({
  useRoute: () => ({ query: {} }),
  useRouter: () => ({ replace: vi.fn() }),
}))
vi.mock('@/stores/auth', () => ({ useAuthStore: () => ({ user: { role: 'viewer' } }) }))
vi.mock('@/api/rbac', async (importOriginal) => ({
  ...(await importOriginal<typeof import('@/api/rbac')>()),
  fetchMyPermissions: api.fetchMyPermissions,
}))

import MtefOverviewPage from '../MtefOverviewPage.vue'
import DashboardPage from '../DashboardPage.vue'

// The fallback year the page would send if it read the viewer's clock.
const now = new Date()
const osClockYear = now.getMonth() + 1 >= 10 ? now.getFullYear() + 544 : now.getFullYear() + 543
// A DB current year that never equals the clock fallback.
const DB_YEAR = osClockYear + 1

const stubs = {
  PageHeader: { props: ['title', 'subtitle'], template: '<div><h1>{{ title }}</h1><slot /></div>' },
  QueryErrorState: true,
  ListEmptyState: true,
  Select: { template: '<div />' },
  Tabs: { template: '<div><slot /></div>' },
  TabList: { template: '<div><slot /></div>' },
  Tab: { template: '<div><slot /></div>' },
  TabPanels: { template: '<div><slot /></div>' },
  TabPanel: { template: '<div><slot /></div>' },
  DataTable: true,
  Column: true,
  Tag: true,
  GroupedBarChart: true,
}

function mountPage() {
  const queryClient = new QueryClient({ defaultOptions: { queries: { retry: false } } })
  return mount(MtefOverviewPage, {
    global: { stubs, plugins: [[VueQueryPlugin, { queryClient }]] },
  })
}

beforeEach(() => {
    vi.clearAllMocks()
    api.fetchFiscalYears.mockResolvedValue({
      success: true,
      data: [{ id: 1, year: DB_YEAR, is_current: true }],
      meta: { total_pages: 1, total: 1 },
    })
    api.fetchMyPermissions.mockResolvedValue({
      success: true,
      data: { is_super_admin: false, has_all_orgs: false, permissions: ['report.view'] },
    })
    api.fetchDashboardSummary.mockResolvedValue({
      success: true,
      data: {
        fiscal_year: DB_YEAR,
        allocated: 0,
        allocated_pba: 0,
        allocated_received: 0,
        act_returned: 0,
        transfer: 0,
        total_budget: 0,
        disbursed: 0,
        pending: 0,
        po: 0,
        total_used: 0,
        remaining: 0,
        used_percent: 0,
        as_of_date: null,
        data_source: 'tracking',
      },
    })
    api.fetchMonthlyChart.mockResolvedValue({
      success: true,
      data: { labels: [], data: [], cumulative_data: [], unclassified_count: 0, unclassified_amount: 0, data_source: 'tracking', as_of_date: null },
    })
    api.fetchDisbursementKpi.mockResolvedValue({
      success: true,
      data: { fiscal_year: DB_YEAR, is_configured: false, deduct_act_returned: false, rounds: [] },
    })
    api.fetchExpenseTypes.mockResolvedValue({
      success: true,
      data: { fiscal_year: DB_YEAR, data_source: 'tracking', as_of_date: null, types: [], unspecified: null },
    })
    api.fetchQuarterlyVsActual.mockResolvedValue({
      success: true,
      data: { fiscal_year: DB_YEAR, organization_id: null, data_source: 'tracking', as_of_date: null, quarters: [], totals: { plan_amount: 0, actual_disbursed: 0, execution_pct: 0, status: 'on_track' } },
    })
    api.fetchOrganizations.mockResolvedValue({ success: true, data: [], meta: { total_pages: 0, total: 0 } })
    api.fetchMtefSummary.mockResolvedValue({
      success: true,
      data: { base_fiscal_year: DB_YEAR, organization_id: null, rows: [] },
    })
    api.fetchMtefByAgency.mockResolvedValue({ success: true, data: { base_fiscal_year: DB_YEAR, rows: [] } })
    api.fetchNonBudgetaryFunds.mockResolvedValue({
      success: true,
      data: { base_fiscal_year: DB_YEAR, organization_id: null, rows: [] },
    })
    api.fetchStrategicLinks.mockResolvedValue({
      success: true,
      data: { fiscal_year: DB_YEAR, organization_id: null, nodes: [], links: [] },
    })
})

describe('fiscal-year readiness', () => {
  test('the MTEF page sends no year request until the fiscal-year list has settled', async () => {
    let settleYears: (value: unknown) => void = () => {}
    api.fetchFiscalYears.mockReturnValue(
      new Promise((resolve) => {
        settleYears = resolve
      }),
    )
    mountPage()
    await flushPromises()

    expect(api.fetchMtefSummary).not.toHaveBeenCalled()
    expect(api.fetchMtefByAgency).not.toHaveBeenCalled()

    settleYears({
      success: true,
      data: [{ id: 1, year: DB_YEAR, is_current: true }],
      meta: { total_pages: 1, total: 1 },
    })
    await vi.waitFor(() => expect(api.fetchMtefSummary).toHaveBeenCalledTimes(1))

    expect(api.fetchMtefSummary).toHaveBeenCalledWith(DB_YEAR, [], false)
    expect(api.fetchMtefByAgency).toHaveBeenCalledWith(DB_YEAR, [], false)
    expect(api.fetchMtefSummary).not.toHaveBeenCalledWith(osClockYear, expect.anything(), expect.anything())
  })
})

// A page that reads the clock fallback again would send a first wave of
// requests for the wrong year, so pin the composable each page must use.
describe('pages that must wait for the fiscal-year list', () => {
  const pagesDir = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..')
  const pages = [
    'CommitmentsPage',
    'DocumentVaultPage',
    'KpiDashboardPage',
    'KpiManagePage',
    'MtefOverviewPage',
    'PlanVsActualPage',
    'QuarterlyPlanPage',
  ]

  test.each(pages)('%s uses the ready composable', (name) => {
    const source = fs.readFileSync(path.join(pagesDir, `${name}.vue`), 'utf8')
    expect(source).toContain('useSelectedFiscalYearReady()')
    expect(source).not.toMatch(/useSelectedFiscalYear\(\)/)
  })
})

describe('Dashboard report.view gate', () => {
  function mountDashboard(
    queryClient = new QueryClient({ defaultOptions: { queries: { retry: false } } }),
  ) {
    return mount(DashboardPage, {
      global: {
        stubs: {
          PageHeader: { template: '<div><slot /></div>' },
          MonthlyExpenditureChart: true,
          QueryErrorState: true,
          SelectButton: true,
          Select: true,
        },
        plugins: [[VueQueryPlugin, { queryClient }]],
      },
    })
  }

  test('does not read the quarterly plan and says why the plan line is hidden without report.view', async () => {
    api.fetchMyPermissions.mockResolvedValue({
      success: true,
      data: { is_super_admin: false, has_all_orgs: false, permissions: [] },
    })
    const wrapper = mountDashboard()
    await vi.waitFor(() => expect(wrapper.text()).toContain('report.view'))
    expect(api.fetchQuarterlyVsActual).not.toHaveBeenCalled()
  })

  test('reads the quarterly plan when the user holds report.view', async () => {
    api.fetchMyPermissions.mockResolvedValue({
      success: true,
      data: { is_super_admin: false, has_all_orgs: false, permissions: ['report.view'] },
    })
    const wrapper = mountDashboard()
    await vi.waitFor(() => expect(api.fetchQuarterlyVsActual).toHaveBeenCalled())
    expect(wrapper.text()).not.toContain('เส้นแผนรายไตรมาสไม่แสดง')
  })

  test('reads the quarterly plan for a super admin', async () => {
    api.fetchMyPermissions.mockResolvedValue({
      success: true,
      data: { is_super_admin: true, has_all_orgs: true, permissions: [] },
    })
    mountDashboard()
    await vi.waitFor(() => expect(api.fetchQuarterlyVsActual).toHaveBeenCalled())
  })

  test('explains the missing plan line when permissions cannot be loaded', async () => {
    api.fetchMyPermissions.mockRejectedValue(new Error('network'))
    const wrapper = mountDashboard()
    await vi.waitFor(() => expect(wrapper.text()).toContain('ไม่สามารถตรวจสอบสิทธิ์'))
    expect(api.fetchQuarterlyVsActual).not.toHaveBeenCalled()
  })

  test('shows no permissions note when a refetch fails with cached permissions', async () => {
    const queryClient = new QueryClient({ defaultOptions: { queries: { retry: false } } })
    api.fetchMyPermissions.mockResolvedValue({
      success: true,
      data: { is_super_admin: false, has_all_orgs: false, permissions: ['report.view'] },
    })
    const wrapper = mountDashboard(queryClient)
    await vi.waitFor(() => expect(api.fetchQuarterlyVsActual).toHaveBeenCalled())

    api.fetchMyPermissions.mockRejectedValue(new Error('network'))
    await queryClient.refetchQueries({ queryKey: ['me', 'permissions'] })
    await flushPromises()

    expect(wrapper.text()).not.toContain('ไม่สามารถตรวจสอบสิทธิ์')
    expect(wrapper.text()).not.toContain('เส้นแผนรายไตรมาสไม่แสดง')
  })
})
