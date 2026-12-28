// @vitest-environment happy-dom
import { describe, expect, test, vi } from 'vitest'
import { ref, type Ref } from 'vue'
import { mount } from '@vue/test-utils'

const routerReplace = vi.fn()
const requestedSummaryOrgIds = { value: null as Ref<number[]> | null, exact: null as Ref<boolean> | null }
const requestedHierarchyOrgIds = { value: null as Ref<number[]> | null, exact: null as Ref<boolean> | null }
const snapshotDates = ref<string[]>([])
const hierarchyData = ref<{ plans: unknown[] } | null>(null)

const summaryData = ref({
  fiscal_year: 2569,
  organization_id: null,
  scope: 'all',
  data_source: 'snapshot',
  granularity: 'org_only',
  as_of_date: '2026-09-30',
  summary: {
    plan_allocated_pba: 1000,
    plan_pba_source: 'plan',
    plan_computed_pba: 400,
    plan_manual_pba: 600,
    allocated_received: 900,
    act_returned: 0,
    transfer: -100,
    disbursed: 500,
    po_commitment: 100,
    pending: 50,
    remaining: 150,
    actual_total_used: 650,
    plan_vs_received_diff: -100,
    plan_execution_pct: 50,
    net_execution_pct: 75,
    plan_execution_pct_status: 'ok',
    net_execution_pct_status: 'ok',
    unmatched_plan_count: 1,
    unmatched_actual_count: 0,
    row_count: 1,
  },
  rows: [] as unknown[],
})

vi.mock('vue-router', () => ({
  useRoute: () => ({ query: {} }),
  useRouter: () => ({ replace: routerReplace }),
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
vi.mock('@/queries/usePermissions', () => ({
  useMyPermissions: () => ({
    data: ref({
      is_super_admin: true,
      has_all_orgs: true,
      organization_ids: [],
      permissions: ['report.view'],
    }),
  }),
}))
vi.mock('@/queries/useOrganizations', () => ({
  useOrganizationList: () => ({
    data: ref([{ id: 1, name_th: 'กระทรวง', parent_id: null, level: 0, is_active: true }]),
    isLoading: ref(false),
  }),
}))
vi.mock('@/queries/useBudgetSnapshots', () => ({
  useSnapshotDates: () => ({ data: snapshotDates, isLoading: ref(false) }),
}))
vi.mock('@/queries/usePlanVsActual', () => ({
  usePlanVsActualSummary: (_y: unknown, orgIds: Ref<number[]>, _d: unknown, exact?: Ref<boolean>) => {
    requestedSummaryOrgIds.value = orgIds
    requestedSummaryOrgIds.exact = exact ?? null
    return {
      data: summaryData,
      isLoading: ref(false),
      isError: ref(false),
      error: ref(null),
      refetch: vi.fn(),
    }
  },
  usePlanVsActualHierarchy: (_y: unknown, orgIds: Ref<number[]>, _d: unknown, _p?: unknown, exact?: Ref<boolean>) => {
    requestedHierarchyOrgIds.value = orgIds
    requestedHierarchyOrgIds.exact = exact ?? null
    return {
      data: hierarchyData,
      isLoading: ref(false),
      isError: ref(false),
      error: ref(null),
    }
  },
}))

import PlanVsActualPage from '../PlanVsActualPage.vue'

// Keeps `options` readable, which the default stub does not.
const SelectStub = { name: 'Select', props: ['options'], template: '<div />' }

const TableStub = { template: '<div><slot /></div>' }
const ColumnStub = {
  props: ['header'],
  setup: () => ({ row: summaryData.value.summary }),
  template: `<div :data-column="header"><slot name="body" :node="{ data: row }" :data="row" /></div>`,
}

const OrgHierarchyFilterStub = {
  name: 'OrgHierarchyFilter',
  props: ['modelValue', 'organizations', 'permissions', 'loading'],
  emits: ['update:modelValue'],
  template: '<div data-test="org-filter" />',
}

function mountPage(stubs: Record<string, unknown> = {}) {
  return mount(PlanVsActualPage, {
    global: {
      stubs: {
        StatCard: {
          props: ['label', 'value', 'sub'],
          template:
            '<div>{{ label }}:{{ value }}<span v-if="sub">{{ sub }}</span><slot name="details" /></div>',
        },
        TreeTable: true,
        DataTable: true,
        Select: SelectStub,
        Column: true,
        Tag: true,
        OrgHierarchyFilter: OrgHierarchyFilterStub,
        ...stubs,
      },
    },
  })
}

describe('PlanVsActualPage', () => {
  test('shows the snapshot badge and the org_only granularity note', () => {
    const wrapper = mountPage()
    expect(wrapper.text()).toContain('ข้อมูลสะสม ณ วันที่ 30 ก.ย. 2569 (รายงานสะสม)')
    expect(wrapper.text()).toContain('ผลเบิกจ่ายจึงเป็นยอดระดับหน่วยงาน')
    expect(wrapper.text()).toContain('ตารางแสดงเฉพาะฝั่งแผน')
  })

  test('computes the four summary cards from the summary payload', () => {
    const wrapper = mountPage()
    const text = wrapper.text()
    expect(text).toContain('งบตาม พ.ร.บ.')
    expect(text).toContain('งบสุทธิ:')
    // Σ disbursed 500 + PO 100 + pending 50, as on the dashboard
    expect(text).toContain('ใช้ไปแล้ว:฿650.00')
    expect(text).toContain('ขออนุมัติวงเงิน50.00')
    // Σ allocated_received 900 + transfer -100
    expect(text).toContain('800.00')
    // Σ disbursed 500 / Σ plan_allocated_pba 1000
    expect(text).toContain('50%')
  })

  test('shows unavailable text when the summary denominator is missing', () => {
    summaryData.value = {
      ...summaryData.value,
      summary: {
        ...summaryData.value.summary,
        plan_allocated_pba: 0,
        plan_execution_pct: 0,
        plan_execution_pct_status: 'unavailable',
      },
    }
    const wrapper = mountPage()
    expect(wrapper.text()).toContain('คำนวณไม่ได้')
  })

  test('shows below-threshold text for a tiny positive summary rate', () => {
    summaryData.value = {
      ...summaryData.value,
      summary: {
        ...summaryData.value.summary,
        plan_execution_pct: 0,
        plan_execution_pct_status: 'below_threshold',
      },
    }
    const wrapper = mountPage()
    expect(wrapper.text()).toContain('< 0.01%')
  })
  test('says so when the act budget comes from the monthly report', () => {
    const original = summaryData.value
    summaryData.value = {
      ...original,
      summary: { ...original.summary, plan_allocated_pba: 8000, plan_pba_source: 'report' },
    }
    expect(mountPage().text()).toContain('8,000.00จากรายงานผลเบิกจ่าย (ยังไม่มียอดในแผน)')

    summaryData.value = {
      ...original,
      summary: { ...original.summary, plan_pba_source: 'plan' },
    }
    expect(mountPage().text()).not.toContain('จากรายงานผลเบิกจ่าย (ยังไม่มียอดในแผน)')
  })

  test.each([
    {
      table: 'tree',
      plans: [{ plan_id: 1, projects: [] }],
      columns: [
        'แผนงาน/โครงการ/กิจกรรม', 'รหัส', 'งบตาม พ.ร.บ.', 'ได้รับจัดสรร', 'โอนเปลี่ยนแปลง', 'เบิกจ่าย',
        'PO คงค้าง', 'ใช้ไป', 'ผลต่าง (ได้รับจัดสรร - พ.ร.บ.)', '% เทียบ พ.ร.บ.', '% เทียบงบสุทธิ',
      ],
    },
    {
      table: 'flat',
      plans: [],
      columns: [
        'หน่วยงาน', 'แผนงาน/ผลผลิต/กิจกรรม', 'รหัส', 'งบตาม พ.ร.บ.', 'ได้รับจัดสรร', 'เบิกจ่าย',
        'PO คงค้าง', 'ใช้ไป', 'ผลต่าง (ได้รับจัดสรร - พ.ร.บ.)', '% เทียบ พ.ร.บ.',
      ],
    },
  ])('names the $table table columns like the execution report', ({ plans, columns }) => {
    const original = summaryData.value
    summaryData.value = { ...original, rows: [{ organization_id: 1 }] }
    hierarchyData.value = { plans }
    try {
      const wrapper = mountPage({ TreeTable: TableStub, DataTable: TableStub, Column: ColumnStub })

      expect(wrapper.findAll('[data-column]').map((c) => c.attributes('data-column'))).toEqual(columns)
    } finally {
      summaryData.value = original
      hierarchyData.value = null
    }
  })

  test.each([
    { table: 'tree', plans: [{ plan_id: 1, projects: [] }], granularity: 'org_only', hasActuals: false },
    { table: 'flat', plans: [], granularity: 'org_only', hasActuals: false },
    { table: 'tree', plans: [{ plan_id: 1, projects: [] }], granularity: 'activity', hasActuals: true },
    { table: 'flat', plans: [], granularity: 'activity', hasActuals: true },
  ])('$table table of a year with $granularity data shows actual amounts: $hasActuals', ({ plans, granularity, hasActuals }) => {
    const original = summaryData.value
    summaryData.value = {
      ...original,
      granularity,
      summary: { ...original.summary, plan_allocated_pba: 1000 },
      rows: [{ organization_id: 1 }],
    }
    hierarchyData.value = { plans }
    try {
      const wrapper = mountPage({ TreeTable: TableStub, DataTable: TableStub, Column: ColumnStub })
      const cell = (header: string) => wrapper.find(`[data-column="${header}"]`).text()

      expect(cell('งบตาม พ.ร.บ.')).toBe('1,000.00')
      expect({
        received: cell('ได้รับจัดสรร'),
        disbursed: cell('เบิกจ่าย'),
        po: cell('PO คงค้าง'),
        used: cell('ใช้ไป'),
        diff: cell('ผลต่าง (ได้รับจัดสรร - พ.ร.บ.)'),
      }).toEqual(
        hasActuals
          ? { received: '900.00', disbursed: '500.00', po: '100.00', used: '650.00', diff: '-100.00' }
          : { received: '-', disbursed: '-', po: '-', used: '-', diff: '-' },
      )
      if (plans.length > 0) expect(cell('โอนเปลี่ยนแปลง')).toBe(hasActuals ? '-100.00' : '-')
    } finally {
      summaryData.value = original
      hierarchyData.value = null
    }
  })

  test('labels the as-of dates in the Buddhist era and keeps the ISO value', () => {
    snapshotDates.value = ['2026-09-30']
    try {
      const wrapper = mountPage()
      const asOf = wrapper
        .findAllComponents({ name: 'Select' })
        .find((c) => c.attributes('aria-label') === 'เลือกวันที่ปิดงวด')

      expect(asOf?.props('options')).toEqual([
        { label: 'ล่าสุด', value: null },
        { label: '30 ก.ย. 2569', value: '2026-09-30' },
      ])
    } finally {
      snapshotDates.value = []
    }
  })

  test('forwards multi-org hierarchy selection to summary, hierarchy, and export URL', async () => {
    routerReplace.mockReset()
    const original = summaryData.value
    summaryData.value = { ...original, rows: [{ organization_id: 1 }] }
    try {
      const wrapper = mountPage({
        Button: { props: ['label'], template: '<a :data-label="label" :href="$attrs.href">{{ label }}</a>' },
      })
      wrapper.findComponent(OrgHierarchyFilterStub).vm.$emit('update:modelValue', {
        ministryId: 1,
        departmentId: 2,
        divisionIds: [11, 12],
      })
      await wrapper.vm.$nextTick()

      expect(requestedSummaryOrgIds.value?.value).toEqual([11, 12])
      expect(requestedSummaryOrgIds.exact?.value).toBe(true)
      expect(requestedHierarchyOrgIds.value?.value).toEqual([11, 12])
      expect(requestedHierarchyOrgIds.exact?.value).toBe(true)
      const exportHref = wrapper.find('[data-label="ส่งออก Excel"]').attributes('href') ?? ''
      expect(exportHref).toContain('org_ids=11%2C12')
      expect(exportHref).toContain('exact_orgs=1')
      expect(routerReplace).toHaveBeenCalled()
    } finally {
      summaryData.value = original
    }
  })
})
