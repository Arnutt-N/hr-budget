// @vitest-environment happy-dom
import { mount } from '@vue/test-utils'
import { ref } from 'vue'
import { describe, expect, it, vi } from 'vitest'

const replaceSpy = vi.fn()
const mockRoute = vi.hoisted(() => ({ query: {} as Record<string, string> }))
vi.mock('vue-router', () => ({
  useRoute: () => mockRoute,
  useRouter: () => ({ replace: replaceSpy }),
}))

const capturedSummaryOrgIds = vi.hoisted(() => ({ value: [] as unknown[] }))
vi.mock('@/queries/useDashboard', () => ({
  useDashboardSummary: (_year: unknown, _source: unknown, orgIds: { value: unknown }) => {
    capturedSummaryOrgIds.value.push(orgIds)
    return {
      data: ref({
        fiscal_year: 2568,
        allocated: 200000000,
        allocated_pba: 200000000,
        allocated_received: 200000000,
        act_returned: 0,
        transfer: -5250000.5,
        total_budget: 194749999.5,
        moved_allocate: 1000000,
        moved_on_behalf: 500000,
        disbursed: 198000000.25,
        pending: 0,
        po: 0,
        total_used: 198000000.25,
        remaining: -3250000.75,
        used_percent: 101.6,
        as_of_date: '2025-09-30',
        data_source: 'snapshot',
      }),
      isError: ref(false),
      isLoading: ref(false),
    }
  },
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
const role = vi.hoisted(() => ({ value: 'viewer' }))
const permissionsState = vi.hoisted(() => ({
  is_super_admin: false,
  has_all_orgs: false,
  permissions: [] as string[],
  organization_ids: [] as number[],
}))
const orgListRef = vi.hoisted(() => ({ data: [] as unknown[] }))
vi.mock('@/stores/auth', () => ({ useAuthStore: () => ({ user: { role: role.value } }) }))
vi.mock('@/queries/useOrganizations', () => ({
  useOrganizationList: () => ({ data: ref(orgListRef.data), isLoading: ref(false) }),
}))
vi.mock('@/queries/usePermissions', () => ({
  useMyPermissions: () => ({
    data: ref(permissionsState),
    isError: ref(false),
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
          template: `<div class="card" :data-label="label">{{ label }}:{{ value }}<span v-if="sub">{{ sub }}</span>
            <div class="details"><slot name="details" /></div></div>`,
        },
        DisbursementKpiSection: {
          props: ['year', 'orgIds', 'isPartial', 'canConfigure'],
          template: '<div class="kpi">{{ year }}|{{ (orgIds || []).join(",") }}|{{ isPartial }}|{{ canConfigure }}</div>',
        },
        BudgetExpenseTypeSection: {
          props: ['year', 'orgIds'],
          template: '<div class="expense-types">{{ year }}|{{ (orgIds || []).join(",") }}</div>',
        },
        OrgHierarchyFilter: {
          props: ['organizations', 'permissions', 'modelValue', 'loading'],
          emits: ['update:modelValue'],
          template: '<button class="org-filter-stub" @click="$emit(\'update:modelValue\', { ministryId: 5, departmentId: 6, divisionIds: [19, 8] })">filter</button>',
        },
        MonthlyExpenditureChart: {
          props: ['labels', 'data', 'plan'],
          template: '<div class="chart">{{ (plan || []).join(",") }}</div>',
        },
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
    expect(wrapper.text()).toContain('30.00 จึงไม่แสดงในกราฟ')
  })

  it('tells the KPI section that a limited user sees only some units, and who may set targets', () => {
    expect(mountPage().get('.kpi').text()).toBe('2568||true|false')
    role.value = 'admin'
    expect(mountPage().get('.kpi').text()).toBe('2568||true|true')
    role.value = 'viewer'
  })

  it('shows the snapshot badge and source label', () => {
    const wrapper = mountPage()
    expect(wrapper.text()).toContain('ข้อมูลสะสม ณ วันที่ 30 ก.ย. 2568')
    expect(wrapper.text()).toContain('รายงานสะสม')
  })

  it('shows the same cards as the budget execution page', () => {
    const wrapper = mountPage()
    const [act, , net, used] = wrapper.findAll('.card')

    expect(wrapper.findAll('.card').map((card) => card.attributes('data-label'))).toEqual([
      'งบตาม พ.ร.บ.', 'งบที่ได้รับจัดสรร', 'งบสุทธิ', 'ใช้ไปแล้ว', 'คงเหลือ',
    ])
    expect(act.text()).toContain('200,000,000.00')
    expect(act.find('.details').text()).toBe('')
    expect(net.text()).toContain('194,749,999.50')
    expect(net.find('.details').text()).toContain('-5,250,000.50')
    expect(net.find('.details').text()).toContain('1,000,000.00')
    expect(used.find('.details').text()).toContain('101.67%')
  })

  it('shows the expense types of the selected year and unit in their own section', () => {
    expect(mountPage().find('.expense-types').text()).toBe('2568|')
  })

  it('builds a 12-value monthly plan overlay from the quarterly plans', () => {
    const wrapper = mountPage()
    expect(wrapper.find('.chart').text()).toBe(
      '100,100,100,200,200,200,300,300,300,400,400,400',
    )
  })

  it('propagates multi-org filter selection to sections and URL query', async () => {
    replaceSpy.mockClear()
    orgListRef.data = [{ id: 5, code: 'MOJ', name_th: 'กระทรวงยุติธรรม', org_type: 'ministry', level: 0, parent_id: null, is_active: 1 }]
    const wrapper = mountPage()

    await wrapper.get('.org-filter-stub').trigger('click')
    expect(wrapper.get('.kpi').text()).toBe('2568|19,8|true|false')
    expect(wrapper.get('.expense-types').text()).toBe('2568|19,8')
    expect(replaceSpy).toHaveBeenCalledWith({ query: { ministry: '5', dept: '6', orgs: '19,8' } })
    orgListRef.data = []
  })
})
