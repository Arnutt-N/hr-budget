// @vitest-environment happy-dom
import { flushPromises, mount } from '@vue/test-utils'
import { ref, type Ref } from 'vue'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import type { BudgetView, ExecutionReport } from '@/types/budget-execution'

const money = {
  allocated: 0, allocated_pba: 0, act_returned: 0, transfer: 250, disbursed: 150, po: 0, pending: 0,
  q1: 0, q2: 0, q3: 0, q4: 150, net_budget: 250, total_used: 150, balance: 100, used_percent: 60,
}

function report(overrides: Partial<ExecutionReport> = {}): ExecutionReport {
  const org = { organization_id: 11, org_name: 'สยจ.ก' }
  return {
    fiscal_year: 2569, organization_id: null, data_source: 'snapshot', as_of_date: '2026-08-31',
    view: 'spender', can_switch_view: true, default_view: 'owner',
    stats: {
      allocated: 0, allocated_pba: 0, act_returned: -75, transfer: 250, total_budget: 250, disbursed: 150,
      pending: 0, po: 0, total_used: 150, remaining: 100, used_percent: 60,
    },
    projects: [{
      ...money, ...org, act_returned: -75, project_id: -11, project_name: 'สยจ.ก',
      activities: [{ ...money, ...org, activity_id: 11, activity_name: 'ยอดรวม', as_of_date: '2026-08-31' }],
    }],
    category_chart: { labels: [], values: [] },
    org_chart: { labels: ['สยจ.ก'], values: [250] },
    ...overrides,
  }
}

const routerReplace = vi.fn()
const state = {
  data: ref<ExecutionReport | undefined>(report()),
  isSuperAdmin: ref(true),
  requestedView: null as Ref<BudgetView | null> | null,
  requestedOrgIds: null as Ref<number[]> | null,
  requestedExactOrgs: null as Ref<boolean> | null,
  setDefault: vi.fn(),
  notifySuccess: vi.fn(),
  organizations: ref([{ id: 1, name_th: 'กระทรวง', parent_id: null, level: 0, is_active: true }]),
}

vi.mock('vue-router', () => ({
  useRoute: () => ({ query: {} }),
  useRouter: () => ({ replace: routerReplace }),
}))

vi.mock('@/queries/useBudgetExecution', () => ({
  useExecutionYears: () => ({ data: ref([]) }),
  useExecutionReport: (
    _y: unknown,
    o: Ref<number[]>,
    _d: unknown,
    _s: unknown,
    view: Ref<BudgetView | null>,
    exact?: Ref<boolean>,
  ) => {
    state.requestedOrgIds = o
    state.requestedExactOrgs = exact ?? null
    state.requestedView = view
    return { data: state.data, isLoading: ref(false), isError: ref(false), error: ref(null), refetch: vi.fn() }
  },
  useUpdateDefaultBudgetView: () => ({
    mutate: state.setDefault, isPending: ref(false), isError: ref(false), error: ref(null),
  }),
}))
vi.mock('@/queries/useBudgetSnapshots', () => ({ useSnapshotDates: () => ({ data: ref([]), isLoading: ref(false) }) }))
vi.mock('@/queries/usePermissions', () => ({
  useMyPermissions: () => ({
    data: ref({
      is_super_admin: state.isSuperAdmin.value,
      has_all_orgs: state.isSuperAdmin.value,
      organization_ids: [],
      permissions: [],
    }),
  }),
}))
vi.mock('@/queries/useOrganizations', () => ({
  useOrganizationList: () => ({ data: state.organizations, isLoading: ref(false) }),
}))
vi.mock('@/composables/useNotify', () => ({ useNotify: () => ({ success: state.notifySuccess }) }))
vi.mock('@/queries/useFiscalYears', () => ({
  useSelectedFiscalYearReady: () => ({ current: ref(2569), selected: ref(2569), year: ref(2569) }),
}))

import BudgetExecutionPage from '../BudgetExecutionPage.vue'

const SelectButton = {
  props: ['modelValue', 'options'],
  emits: ['update:modelValue'],
  template: `<div data-test="views"><button v-for="o in options" :key="o.value" :data-view="o.value"
    :aria-pressed="o.value === modelValue" @click="$emit('update:modelValue', o.value)">{{ o.label }}</button></div>`,
}
const Button = { props: ['label'], template: '<button :data-label="label" :href="$attrs.href">{{ label }}</button>' }
// Renders the header and the first row of each column that is not switched off.
const DataTable = { props: ['value'], provide(this: { value: unknown[] }) { return { row: this.value[0] } }, template: '<div><slot /></div>' }
const Column = { props: ['header'], inject: ['row'], template: '<div :data-column="header">{{ header }} <slot name="body" :data="row" /></div>' }

const OrgHierarchyFilterStub = {
  name: 'OrgHierarchyFilter',
  props: ['modelValue', 'organizations', 'permissions', 'loading'],
  emits: ['update:modelValue'],
  template: '<div data-test="org-filter" />',
}

function render() {
  return mount(BudgetExecutionPage, {
    global: {
      stubs: {
        Button, Column, DataTable, SelectButton, Select: true, HorizontalBarChart: true,
        BudgetSnapshotImportDialog: true, QueryErrorState: true, OrgHierarchyFilter: OrgHierarchyFilterStub,
      },
    },
  })
}

describe('BudgetExecutionPage views', () => {
  beforeEach(() => {
    localStorage.clear()
    routerReplace.mockReset()
    state.notifySuccess.mockReset()
    state.data.value = report()
    state.isSuperAdmin.value = true
    state.setDefault.mockReset()
  })

  it('starts with the view the server chose and asks for the one the user picks', async () => {
    const wrapper = render()

    expect(state.requestedView?.value).toBeNull()
    expect(wrapper.find('[data-view="spender"]').attributes('aria-pressed')).toBe('true')

    await wrapper.find('[data-view="owner"]').trigger('click')
    await flushPromises()

    expect(state.requestedView?.value).toBe('owner')
    expect(wrapper.find('[data-label="ส่งออก Excel"]').attributes('href')).toContain('view=owner')
  })

  it('keeps the choice in place, on the picked view, while the next report loads', async () => {
    const wrapper = render()
    const button = wrapper.find('[data-view="owner"]')
    await button.trigger('click')
    state.data.value = undefined
    await flushPromises()

    expect(wrapper.element.contains(button.element)).toBe(true)
    expect(button.attributes('aria-pressed')).toBe('true')
  })

  it('hides the choice for a year with one view', () => {
    state.data.value = report({ view: 'owner', can_switch_view: false, default_view: null })

    expect(render().find('[data-test="views"]').exists()).toBe(false)
  })

  it('shows the allocation received next to the budget under the act', () => {
    const data = report()
    state.data.value = { ...data, projects: [{ ...data.projects[0], allocated_pba: 900, allocated: 600 }] }
    const wrapper = render()
    const headers = wrapper.findAll('[data-column]').map((column) => column.attributes('data-column'))

    expect(headers.slice(headers.indexOf('งบตาม พ.ร.บ.')).slice(0, 2)).toEqual(['งบตาม พ.ร.บ.', 'ได้รับจัดสรร'])
    expect(wrapper.find('[data-column="ได้รับจัดสรร"]').text()).toContain('600.00')
  })

  it('shows money returned under the act next to transfers', () => {
    const wrapper = render()

    expect(wrapper.find('[data-column="พ.ร.บ. โอนกลับ"]').text()).toContain('-75')
    expect(wrapper.find('[data-column="โอนเปลี่ยนแปลง"]').text()).toContain('250')
  })

  it('opens with the view the user picked last time, not the default', async () => {
    await render().find('[data-view="owner"]').trigger('click')
    render()
    expect(state.requestedView?.value).toBe('owner')

    localStorage.setItem('budget-execution-view', 'something else')
    render()
    expect(state.requestedView?.value).toBeNull()
  })

  it('lets only an admin make the current view the default, and says that it is saved', async () => {
    const label = '[data-label="ตั้งเป็นค่าเริ่มต้นของทุกคน"]'
    state.setDefault.mockImplementation((_view: BudgetView, options: { onSuccess: () => void }) => options.onSuccess())
    await render().find(label).trigger('click')
    expect(state.setDefault.mock.calls[0][0]).toBe('spender')
    expect(state.notifySuccess).toHaveBeenCalledWith('ตั้ง "ตามผู้ใช้เงิน" เป็นค่าเริ่มต้นของทุกคนแล้ว')

    state.data.value = report({ default_view: 'spender' })
    const wrapper = render()
    expect(wrapper.find(label).exists()).toBe(false)
    expect(wrapper.text()).toContain('ค่าเริ่มต้นของทุกคน')

    state.data.value = report()
    state.isSuperAdmin.value = false
    expect(render().find(label).exists()).toBe(false)
  })

  it('shows the budget under the act only for years with monthly reports', () => {
    const labels = () => render().findAll('.stat-card-container').map((card) => card.find('p').text())

    expect(labels()).toEqual(['งบตาม พ.ร.บ.', 'งบที่ได้รับจัดสรร', 'งบสุทธิ', 'ใช้ไปแล้ว', 'คงเหลือ'])

    state.data.value = report({ data_source: 'tracking' })
    expect(labels()).toEqual(['งบที่ได้รับจัดสรร', 'งบสุทธิ', 'ใช้ไปแล้ว', 'คงเหลือ'])
  })

  it('tells an office without its own budget where its money is', () => {
    state.data.value = report({ view: 'owner', projects: [] })

    expect(render().text()).toContain('หน่วยงานนี้ไม่ได้เป็นเจ้าของงบ')
  })

  it('forwards multi-org hierarchy selection to report query, export URL, and URL query', async () => {
    const wrapper = render()
    wrapper.findComponent(OrgHierarchyFilterStub).vm.$emit('update:modelValue', {
      ministryId: 1,
      departmentId: 2,
      divisionIds: [11, 12],
    })
    await flushPromises()

    expect(state.requestedOrgIds?.value).toEqual([11, 12])
    expect(state.requestedExactOrgs?.value).toBe(true)
    const exportHref = wrapper.find('[data-label="ส่งออก Excel"]').attributes('href') ?? ''
    expect(exportHref).toContain('org_ids=11%2C12')
    expect(exportHref).toContain('exact_orgs=1')
    expect(routerReplace).toHaveBeenCalled()
  })
})
