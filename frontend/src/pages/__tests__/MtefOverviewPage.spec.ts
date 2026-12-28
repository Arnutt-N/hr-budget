// @vitest-environment happy-dom
import { describe, expect, test, vi } from 'vitest'
import { ref, type Ref } from 'vue'
import { mount } from '@vue/test-utils'
import fs from 'node:fs'
import path from 'node:path'
import { fileURLToPath } from 'node:url'

const routerReplace = vi.fn()
const capturedMtefSummary: { value: Ref<number[]> | null; exact: Ref<boolean> | null } = { value: null, exact: null }
const capturedByAgency: { value: Ref<number[]> | null; exact: Ref<boolean> | null } = { value: null, exact: null }
const capturedFunds: { value: Ref<number[]> | null; exact: Ref<boolean> | null } = { value: null, exact: null }
const capturedLinks: { value: Ref<number[]> | null; exact: Ref<boolean> | null } = { value: null, exact: null }

vi.mock('vue-router', () => ({
  useRoute: () => ({ query: {} }),
  useRouter: () => ({ replace: routerReplace }),
}))
vi.mock('@/queries/usePermissions', () => ({
  useMyPermissions: () => ({
    data: ref({ is_super_admin: true, has_all_orgs: true, organization_ids: [], permissions: ['report.view'] }),
  }),
}))

vi.mock('@/queries/useFiscalYears', () => ({
  useSelectedFiscalYearReady: () => ({
    current: ref(2569),
    selected: ref(2569),
    ready: ref(true),
    year: ref(2569),
  }),
  useFiscalYearOptions: () => ref([{ label: '2569', value: 2569 }]),
}))
vi.mock('@/queries/useOrganizations', () => ({
  useOrganizationList: () => ({ data: ref([{ id: 7, name_th: 'กองทดสอบ' }]) }),
}))
vi.mock('@/queries/useBudgetDocuments', () => ({
  useMtefSummary: (_y: unknown, orgIds: Ref<number[]>, exact?: Ref<boolean>) => {
    capturedMtefSummary.value = orgIds
    capturedMtefSummary.exact = exact ?? null
    return {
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
    }
  },
  useMtefByAgency: (_y: unknown, _a?: unknown, orgIds?: Ref<number[]>, exact?: Ref<boolean>) => {
    capturedByAgency.value = orgIds ?? null
    capturedByAgency.exact = exact ?? null
    return {
      data: ref({
        base_fiscal_year: 2569,
        rows: [{ organization_id: 7, org_name: 'กองทดสอบ', target_fiscal_year: 2571, total_amount: 150 }],
      }),
      isLoading: ref(false),
      isError: ref(false),
      error: ref(null),
      refetch: vi.fn(),
    }
  },
  useNonBudgetaryFunds: (_y: unknown, orgIds: Ref<number[]>, _a?: unknown, exact?: Ref<boolean>) => {
    capturedFunds.value = orgIds
    capturedFunds.exact = exact ?? null
    return {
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
    }
  },
  useStrategicLinks: (_y: unknown, orgIds: Ref<number[]>, _a?: unknown, exact?: Ref<boolean>) => {
    capturedLinks.value = orgIds
    capturedLinks.exact = exact ?? null
    return {
      data: ref({ fiscal_year: 2569, organization_id: null, nodes: [], links: [] }),
      isLoading: ref(false),
      isError: ref(false),
      error: ref(null),
      refetch: vi.fn(),
    }
  },
}))

import MtefOverviewPage from '../MtefOverviewPage.vue'

const OrgHierarchyFilterStub = {
  name: 'OrgHierarchyFilter',
  props: ['modelValue', 'organizations', 'permissions', 'loading'],
  emits: ['update:modelValue'],
  template: '<div data-test="org-filter" />',
}

const stubs = {
  PageHeader: {
    props: ['title', 'subtitle'],
    template: '<div><h1>{{ title }}</h1><p>{{ subtitle }}</p><slot /></div>',
  },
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
  OrgHierarchyFilter: OrgHierarchyFilterStub,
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

  test('shows the MTEF page title the menu and route promise', () => {
    const wrapper = mountPage()
    // PageHeader is stubbed above, so its slot text is visible in the output.
    expect(wrapper.text()).toContain('ประมาณการรายจ่ายล่วงหน้า (MTEF)')
  })

  test('forwards multi-org selection to summary, by-agency, funds, and strategic queries', async () => {
    routerReplace.mockReset()
    const wrapper = mountPage()
    wrapper.findComponent(OrgHierarchyFilterStub).vm.$emit('update:modelValue', {
      ministryId: 1,
      departmentId: 2,
      divisionIds: [11, 12],
    })
    await wrapper.vm.$nextTick()

    expect(capturedMtefSummary.value?.value).toEqual([11, 12])
    expect(capturedMtefSummary.exact?.value).toBe(true)
    expect(capturedByAgency.value?.value).toEqual([11, 12])
    expect(capturedByAgency.exact?.value).toBe(true)
    expect(capturedFunds.value?.value).toEqual([11, 12])
    expect(capturedFunds.exact?.value).toBe(true)
    expect(capturedLinks.value?.value).toEqual([11, 12])
    expect(capturedLinks.exact?.value).toBe(true)
    expect(routerReplace).toHaveBeenCalled()
  })
})

// PR-06 (R06): every visible sidebar link must resolve to a real route,
// and the route/page titles must agree with the menu label. These read the
// shipped sources, so a menu pointing at a path with no route (or a route
// renamed away) fails here instead of stranding the user.
describe('AppLayout navigation (PR-06)', () => {
  const srcDir = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..')
  const layout = fs.readFileSync(path.join(srcDir, 'layouts/AppLayout.vue'), 'utf8')
  const routesFile = fs.readFileSync(path.join(srcDir, 'router/index.ts'), 'utf8')

  // Child route paths (`path: 'xxx'`) plus the root `/login` route.
  const routePaths = new Set<string>([
    ...[...routesFile.matchAll(/path:\s*'([^']+)'/g)].map((m) => m[1]),
    ...[...routesFile.matchAll(/path:\s*"([^"]+)"/g)].map((m) => m[1]),
  ])

  // `to="/xxx"` sidebar links, with the label in the following <span>.
  const menuLinks = [
    ...layout.matchAll(
      /<RouterLink[^>]*\bto="([^"]+)"[^>]*>([\s\S]*?)<\/RouterLink>/g,
    ),
  ].map((m) => {
    const label = m[2].match(/<span[^>]*>([^<]+)<\/span>/)?.[1]?.trim() ?? ''
    return { to: m[1], label }
  })

  test('sidebar exposes menu links', () => {
    expect(menuLinks.length).toBeGreaterThan(0)
  })

  test('every visible menu route resolves to a defined route', () => {
    const unresolved = menuLinks.filter(({ to }) => {
      const child = to.replace(/^\//, '')
      // Parameterised routes (e.g. requests/:id) also satisfy a static link.
      return ![...routePaths].some(
        (p) => p === to || p === child || p.replace(/:[^/]+/g, '0') === child,
      )
    })
    expect(unresolved.map((l) => `${l.to} (${l.label})`)).toEqual([])
  })

  test('MTEF menu label matches the route title and page heading', () => {
    const mtef = menuLinks.find((l) => l.to === '/mtef')
    expect(mtef, 'MTEF sidebar link').toBeDefined()
    expect(mtef!.label).toBe('ประมาณการล่วงหน้า (MTEF)')

    const routeBlock = routesFile.match(
      /path:\s*'mtef'[\s\S]*?meta:\s*\{[^}]*title:\s*'([^']+)'/,
    )
    expect(routeBlock?.[1]).toBe('ประมาณการรายจ่ายล่วงหน้า (MTEF)')

    const page = fs.readFileSync(path.join(srcDir, 'pages/MtefOverviewPage.vue'), 'utf8')
    expect(page).toContain('title="ประมาณการรายจ่ายล่วงหน้า (MTEF)"')
  })

  test('MTEF route is gated by the same report.view permission the menu checks', () => {
    expect(routesFile).toMatch(/path:\s*'mtef'[\s\S]*?permission:\s*'report\.view'/)
    const mtefLink = layout.match(/<RouterLink[^>]*to="\/mtef"[^>]*>/)?.[0] ?? ''
    expect(mtefLink).toContain('v-if="canViewReports"')
  })
})
