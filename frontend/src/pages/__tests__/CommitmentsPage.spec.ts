// @vitest-environment happy-dom
import { describe, expect, test, vi } from 'vitest'
import { ref } from 'vue'
import { mount } from '@vue/test-utils'

const permissionsRef = { value: null as unknown }
let capturedFilters: { value: unknown } | null = null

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
  useCommitmentSummary: () => ({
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
  }),
  useCreateCommitment: () => ({ mutateAsync: vi.fn() }),
  useUpdateCommitment: () => ({ mutateAsync: vi.fn() }),
  useDeleteCommitment: () => ({ mutateAsync: vi.fn() }),
  commitmentQueryOptions: (id: number) => ({ queryKey: ['detail', id], queryFn: vi.fn() }),
}))
vi.mock('primevue/usetoast', () => ({ useToast: () => ({ add: vi.fn() }) }))
vi.mock('primevue/useconfirm', () => ({ useConfirm: () => ({ require: vi.fn() }) }))

import CommitmentsPage from '../CommitmentsPage.vue'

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
})
