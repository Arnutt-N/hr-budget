// @vitest-environment happy-dom
import { describe, it, expect, vi, beforeEach } from 'vitest'
import { mount } from '@vue/test-utils'
import { ref } from 'vue'
import OrganizationListPage from '../OrganizationListPage.vue'
import type { Organization } from '@/types/organization'

const mockMutateUpdate = vi.fn().mockResolvedValue({})
const mockMutateCreate = vi.fn().mockResolvedValue({})
const mockMutateDelete = vi.fn().mockResolvedValue({})

const sampleOrgs: Organization[] = [
  {
    id: 19,
    code: 'OPS-HR',
    name_th: 'กองบริหารทรัพยากรบุคคล',
    abbreviation: 'กบค.',
    org_type: 'division',
    parent_id: 6,
    level: 2,
    is_active: 1,
    sort_order: 1,
    created_at: '2026-01-01',
    updated_at: '2026-01-01',
  } as unknown as Organization,
]

vi.mock('@/queries/useOrganizations', () => ({
  useOrganizationPage: () => ({
    data: ref({ rows: sampleOrgs, total: 1 }),
    isLoading: ref(false),
    isError: ref(false),
    error: ref(null),
  }),
  useCreateOrganization: () => ({ mutateAsync: mockMutateCreate, isPending: ref(false) }),
  useUpdateOrganization: () => ({ mutateAsync: mockMutateUpdate, isPending: ref(false) }),
  useDeleteOrganization: () => ({ mutateAsync: mockMutateDelete, isPending: ref(false) }),
}))

vi.mock('@/composables/useNotify', () => ({
  useNotify: () => ({ success: vi.fn(), error: vi.fn() }),
}))

vi.mock('@/composables/useDeleteConfirm', () => ({
  useDeleteConfirm: () => vi.fn(),
}))

describe('OrganizationListPage', () => {
  beforeEach(() => {
    vi.clearAllMocks()
  })

  it('calls updateOrganization when toggling organization active status', async () => {
    const wrapper = mount(OrganizationListPage, {
      global: {
        stubs: {
          PageHeader: { template: '<div><slot /></div>' },
          DataTable: true,
          Column: true,
          Dialog: true,
          Button: true,
          InputText: true,
          Select: true,
          Checkbox: true,
          Tag: true,
          ToggleSwitch: true,
          RowActions: true,
          FormField: true,
          QueryErrorState: true,
          ListEmptyState: true,
        },
      },
    })

    const vm = wrapper.vm as unknown as { toggleActive: (org: Organization, next: boolean) => Promise<void> }
    await vm.toggleActive(sampleOrgs[0], false)

    expect(mockMutateUpdate).toHaveBeenCalledWith({
      id: 19,
      data: { is_active: false },
    })
  })
})
