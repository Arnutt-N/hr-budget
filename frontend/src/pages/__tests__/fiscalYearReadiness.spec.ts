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
}))

import MtefOverviewPage from '../MtefOverviewPage.vue'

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

describe('fiscal-year readiness', () => {
  beforeEach(() => {
    vi.clearAllMocks()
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

    expect(api.fetchMtefSummary).toHaveBeenCalledWith(DB_YEAR, null)
    expect(api.fetchMtefByAgency).toHaveBeenCalledWith(DB_YEAR)
    expect(api.fetchMtefSummary).not.toHaveBeenCalledWith(osClockYear, null)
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
