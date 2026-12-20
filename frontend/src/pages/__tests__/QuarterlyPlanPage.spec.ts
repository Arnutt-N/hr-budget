// @vitest-environment happy-dom
import { describe, expect, test, vi } from 'vitest'
import { ref } from 'vue'
import { mount } from '@vue/test-utils'

const permissionsRef = { value: null as unknown }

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
vi.mock('@/queries/usePlans', () => ({
  usePlanList: () => ({ data: ref([{ id: 3, name_th: 'แผนทดสอบ', fiscal_year: 2569 }]) }),
}))
vi.mock('@/queries/usePermissions', () => ({
  useMyPermissions: () => ({ data: ref(permissionsRef.value) }),
}))
vi.mock('@/queries/useBudgetDocuments', () => ({
  useQuarterlyPlans: () => ({
    data: ref([
      {
        id: 1,
        fiscal_year: 2569,
        organization_id: 7,
        plan_id: 3,
        project_id: null,
        activity_id: null,
        expense_type_id: null,
        q1_amount: 100,
        q2_amount: 200,
        q3_amount: 300,
        q4_amount: 400,
        total_amount: 1000,
        source_doc_ref: null,
        org_name: 'กองทดสอบ',
        plan_name: 'แผนทดสอบ',
      },
    ]),
    isLoading: ref(false),
    isError: ref(false),
    error: ref(null),
    refetch: vi.fn(),
  }),
  useQuarterlyVsActual: () => ({
    data: ref({
      fiscal_year: 2569,
      organization_id: null,
      data_source: 'snapshot',
      as_of_date: '2026-09-30',
      quarters: [
        { quarter: 1, label: 'ไตรมาส 1', plan_amount: 100, actual_disbursed: 100, budget: 0, execution_pct: 100, status: 'on_track' },
        { quarter: 2, label: 'ไตรมาส 2', plan_amount: 100, actual_disbursed: 85, budget: 0, execution_pct: 85, status: 'warning' },
        { quarter: 3, label: 'ไตรมาส 3', plan_amount: 100, actual_disbursed: 50, budget: 0, execution_pct: 50, status: 'behind' },
        { quarter: 4, label: 'ไตรมาส 4', plan_amount: 100, actual_disbursed: 0, budget: 0, execution_pct: 0, status: 'behind' },
      ],
      totals: { plan_amount: 400, actual_disbursed: 235, execution_pct: 58.8, status: 'behind' },
    }),
    isLoading: ref(false),
    isError: ref(false),
    error: ref(null),
    refetch: vi.fn(),
  }),
  useCreateQuarterlyPlan: () => ({ mutateAsync: vi.fn() }),
  useUpdateQuarterlyPlan: () => ({ mutateAsync: vi.fn() }),
  useDeleteQuarterlyPlan: () => ({ mutateAsync: vi.fn() }),
}))

vi.mock('primevue/usetoast', () => ({ useToast: () => ({ add: vi.fn() }) }))
vi.mock('primevue/useconfirm', () => ({ useConfirm: () => ({ require: vi.fn() }) }))

import QuarterlyPlanPage from '../QuarterlyPlanPage.vue'

const stubs = {
  PageHeader: { template: '<div><slot /></div>' },
  FormField: { props: ['label'], template: '<div><slot /></div>' },
  QueryErrorState: true,
  ListEmptyState: { props: ['message'], template: '<div>{{ message }}</div>' },
  Button: {
    props: ['label', 'disabled', 'loading'],
    emits: ['click'],
    template: '<button type="button" :disabled="disabled || loading" @click="$emit(\'click\')">{{ label }}<slot /></button>',
  },
  DataTable: true,
  Column: true,
  Dialog: {
    props: ['visible', 'header'],
    template: '<div v-if="visible"><h2>{{ header }}</h2><slot /></div>',
  },
  InputNumber: { template: '<input />' },
  InputText: { template: '<input />' },
  Select: { template: '<div />' },
  Tag: { props: ['value'], template: '<span class="tag">{{ value }}</span>' },
  ComparisonChart: true,
}

function mountPage() {
  return mount(QuarterlyPlanPage, { global: { stubs } })
}

describe('QuarterlyPlanPage', () => {
  test('renders a status tag per quarter', () => {
    permissionsRef.value = { is_super_admin: false, permissions: ['report.view'] }
    const wrapper = mountPage()
    const text = wrapper.text()
    expect(text).toContain('ไตรมาส 1')
    expect(text).toContain('ตามแผน')
    expect(text).toContain('เฝ้าระวัง')
    expect(text).toContain('ล่าช้า')
    expect(text).toContain('58.8%')
  })

  test('hides the add button without budget.edit', () => {
    permissionsRef.value = { is_super_admin: false, permissions: ['report.view'] }
    const wrapper = mountPage()
    expect(wrapper.text()).not.toContain('เพิ่มแผนรายไตรมาส')
  })

  test('shows the add button with budget.edit', () => {
    permissionsRef.value = { is_super_admin: false, permissions: ['report.view', 'budget.edit'] }
    const wrapper = mountPage()
    expect(wrapper.text()).toContain('เพิ่มแผนรายไตรมาส')
  })
})
