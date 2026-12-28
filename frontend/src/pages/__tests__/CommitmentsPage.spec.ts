// @vitest-environment happy-dom
import { describe, expect, test, vi } from 'vitest'
import { ref, type Ref } from 'vue'
import { mount } from '@vue/test-utils'

const routerReplace = vi.fn()
const permissionsRef = { value: null as unknown }
let capturedFilters: { value: unknown } | null = null
const capturedSummaryOrgIds: { value: Ref<number[]> | null; exact: Ref<boolean> | null } = {
  value: null,
  exact: null,
}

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
vi.mock('@/queries/useOrganizations', () => ({
  useOrganizationList: () => ({ data: ref([{ id: 7, name_th: 'กองทดสอบ' }]) }),
}))
vi.mock('@/queries/usePlans', () => ({
  usePlanList: () => ({ data: ref([]) }),
}))
vi.mock('@/queries/usePermissions', () => ({
  useMyPermissions: () => ({ data: ref(permissionsRef.value) }),
}))
vi.mock('@/queries/useBudgetDocuments', () => ({
  useCommitments: (filters: { value: unknown }) => {
    capturedFilters = filters
    return {
      data: ref([]),
      isLoading: ref(false),
      isError: ref(false),
      error: ref(null),
      refetch: vi.fn(),
    }
  },
  useCommitmentSummary: (_y: unknown, orgIds: Ref<number[]>, exact?: Ref<boolean>) => {
    capturedSummaryOrgIds.value = orgIds
    capturedSummaryOrgIds.exact = exact ?? null
    return {
      data: ref({
        fiscal_year: 2569,
        organization_id: null,
        rows: [
          { schedule_fiscal_year: 2570, schedule_type: 'future_committed', commitment_count: 2, total_amount: 1200 },
        ],
      }),
      isLoading: ref(false),
      isError: ref(false),
      error: ref(null),
      refetch: vi.fn(),
    }
  },
  useCreateCommitment: () => ({ mutateAsync: vi.fn() }),
  useUpdateCommitment: () => ({ mutateAsync: vi.fn() }),
  useDeleteCommitment: () => ({ mutateAsync: vi.fn() }),
  commitmentQueryOptions: (id: number) => ({ queryKey: ['detail', id], queryFn: vi.fn() }),
}))
vi.mock('primevue/usetoast', () => ({ useToast: () => ({ add: vi.fn() }) }))
vi.mock('primevue/useconfirm', () => ({ useConfirm: () => ({ require: vi.fn() }) }))

import CommitmentsPage from '../CommitmentsPage.vue'

const OrgHierarchyFilterStub = {
  name: 'OrgHierarchyFilter',
  props: ['modelValue', 'organizations', 'permissions', 'loading'],
  emits: ['update:modelValue'],
  template: '<div data-test="org-filter" />',
}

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
  SelectButton: {
    props: ['modelValue', 'options', 'optionLabel', 'optionValue'],
    emits: ['update:modelValue'],
    template:
      '<div class="select-button"><button v-for="o in options" :key="String(o.value)" type="button" @click="$emit(\'update:modelValue\', o.value)">{{ o.label }}</button></div>',
  },
  Tag: { props: ['value'], template: '<span class="tag">{{ value }}</span>' },
  Textarea: { template: '<textarea />' },
  CommitmentSchedulesTimeline: true,
  OrgHierarchyFilter: OrgHierarchyFilterStub,
}

function mountPage() {
  return mount(CommitmentsPage, { global: { stubs } })
}

describe('CommitmentsPage', () => {
  test('renders the per-year burden summary strip', () => {
    permissionsRef.value = { is_super_admin: false, permissions: ['report.view'] }
    const wrapper = mountPage()
    const text = wrapper.text()
    expect(text).toContain('ภาระผูกพันตามปีงบประมาณ')
    expect(text).toContain('ปี 2570')
    expect(text).toContain('ผูกพันล่วงหน้า')
    expect(text).toContain('2 รายการ')
    expect(text).toContain('1,200.00')
  })

  test('status filter feeds the list query', async () => {
    permissionsRef.value = { is_super_admin: false, permissions: ['report.view'] }
    const wrapper = mountPage()
    expect((capturedFilters?.value as { status: unknown }).status).toBeNull()

    const waitlistButton = wrapper
      .findAll('button')
      .find((button) => button.text() === 'รอรับการสนับสนุน')
    expect(waitlistButton).toBeDefined()
    await waitlistButton!.trigger('click')

    expect((capturedFilters?.value as { status: unknown }).status).toBe('waitlist')
  })

  test('gates the add button on budget.edit', () => {
    permissionsRef.value = { is_super_admin: false, permissions: ['report.view'] }
    expect(mountPage().text()).not.toContain('เพิ่มรายการผูกพัน')

    permissionsRef.value = { is_super_admin: false, permissions: ['report.view', 'budget.edit'] }
    expect(mountPage().text()).toContain('เพิ่มรายการผูกพัน')
  })

  test('forwards multi-org selection to list filters, summary query, and router', async () => {
    routerReplace.mockReset()
    permissionsRef.value = { is_super_admin: true, has_all_orgs: true, organization_ids: [], permissions: ['report.view'] }
    const wrapper = mountPage()
    wrapper.findComponent(OrgHierarchyFilterStub).vm.$emit('update:modelValue', {
      ministryId: 1,
      departmentId: 2,
      divisionIds: [11, 12],
    })
    await wrapper.vm.$nextTick()

    expect((capturedFilters?.value as { org_ids: number[]; exact_orgs: boolean }).org_ids).toEqual([11, 12])
    expect((capturedFilters?.value as { org_ids: number[]; exact_orgs: boolean }).exact_orgs).toBe(true)
    expect(capturedSummaryOrgIds.value?.value).toEqual([11, 12])
    expect(capturedSummaryOrgIds.exact?.value).toBe(true)
    expect(routerReplace).toHaveBeenCalled()
  })
})
