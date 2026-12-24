// @vitest-environment happy-dom
import { describe, it, expect, vi, beforeEach } from 'vitest'
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { ref } from 'vue'
import PrimeVue from 'primevue/config'
import OrganizationListPage from '../OrganizationListPage.vue'
import { DialogStub, SelectStub } from '@/components/__tests__/primeStubs'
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

function unit(id: number, parentId: number | null, orgType: string, name: string, isActive = 1): Organization {
  return {
    id,
    parent_id: parentId,
    org_type: orgType,
    code: `U-${id}`,
    name_th: name,
    abbreviation: null,
    level: parentId === null ? 0 : 1,
    sort_order: id,
    is_active: isActive,
  } as Organization
}

const ministry = unit(5, null, 'ministry', 'กระทรวงยุติธรรม')
const closedMinistry = unit(6, null, 'ministry', 'กระทรวงเดิม', 0)
const department = unit(7, 5, 'department', 'กรมตัวอย่าง')
const oldDepartment = unit(8, 6, 'department', 'กรมเดิม')

const listRows = ref<Organization[]>(sampleOrgs)
const allRows = ref<Organization[]>([])

vi.mock('@/queries/useOrganizations', () => ({
  useAllOrganizations: () => ({ data: allRows, isLoading: ref(false), isError: ref(false), error: ref(null) }),
  useOrganizationPage: () => ({
    data: ref({ rows: listRows.value, total: listRows.value.length }),
    isLoading: ref(false),
    isError: ref(false),
    error: ref(null),
  }),
  useCreateOrganization: () => ({ mutateAsync: mockMutateCreate, isPending: ref(false) }),
  useUpdateOrganization: () => ({ mutateAsync: mockMutateUpdate, isPending: ref(false) }),
  useDeleteOrganization: () => ({ mutateAsync: mockMutateDelete, isPending: ref(false) }),
}))

const toastAdd = vi.fn()
vi.mock('primevue/usetoast', () => ({ useToast: () => ({ add: toastAdd }) }))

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

describe('OrganizationListPage ministry field', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    listRows.value = [ministry, department, oldDepartment]
    allRows.value = [ministry, closedMinistry, department, oldDepartment]
  })

  function mountPage(): VueWrapper {
    return mount(OrganizationListPage, {
      global: { plugins: [PrimeVue], stubs: { Dialog: DialogStub, Select: SelectStub } },
    })
  }

  const click = async (wrapper: VueWrapper, label: string, index = 0): Promise<void> => {
    await wrapper.findAll('button').filter((b) => b.text() === label)[index].trigger('click')
    await flushPromises()
  }

  async function fillAndSubmit(wrapper: VueWrapper): Promise<void> {
    await wrapper.get('#org-code').setValue('NEW')
    await wrapper.get('#org-name').setValue('หน่วยใหม่')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
  }

  it('shows which ministry each department belongs to', () => {
    const cells = mountPage()
      .findAll('tbody tr')
      .map((tr) => tr.findAll('td').map((td) => td.text()))

    const column = mountPage().findAll('thead th').findIndex((th) => th.text() === 'สังกัด')
    expect(column).toBeGreaterThan(-1)
    expect(cells.map((row) => row[column])).toEqual(['-', 'กระทรวงยุติธรรม', 'กระทรวงเดิม'])
  })

  it('starts a new unit as a department of the only open ministry', async () => {
    const wrapper = mountPage()
    await click(wrapper, 'เพิ่มหน่วยงาน')

    expect((wrapper.get('#org-type').element as HTMLSelectElement).value).toBe('department')
    expect(wrapper.get('#org-parent').findAll('option').map((o) => o.text())).toEqual(['กระทรวงยุติธรรม'])
    await fillAndSubmit(wrapper)

    await vi.waitFor(() =>
      expect(mockMutateCreate).toHaveBeenCalledWith(
        expect.objectContaining({ org_type: 'department', parent_id: 5 }),
      ),
    )
  })

  it('requires a ministry for a department when there is a choice', async () => {
    allRows.value = [ministry, unit(9, null, 'ministry', 'กระทรวงที่สอง')]
    const wrapper = mountPage()
    await click(wrapper, 'เพิ่มหน่วยงาน')

    await fillAndSubmit(wrapper)

    await vi.waitFor(() => expect(wrapper.text()).toContain('กรุณาเลือกกระทรวง'))
    expect(mockMutateCreate).not.toHaveBeenCalled()
  })

  it('has no ministry field for a ministry and sends no parent', async () => {
    const wrapper = mountPage()
    await click(wrapper, 'เพิ่มหน่วยงาน')

    await wrapper.get('#org-type').setValue('ministry')
    await flushPromises()
    expect(wrapper.find('#org-parent').exists()).toBe(false)
    await fillAndSubmit(wrapper)

    await vi.waitFor(() =>
      expect(mockMutateCreate).toHaveBeenCalledWith(
        expect.objectContaining({ org_type: 'ministry', parent_id: null }),
      ),
    )
  })

  it('keeps the current closed ministry selectable when editing its department', async () => {
    const wrapper = mountPage()
    await click(wrapper, 'แก้ไข', 2)

    expect((wrapper.get('#org-parent').element as HTMLSelectElement).value).toBe('6')
    expect(wrapper.get('#org-parent').findAll('option').map((o) => o.text())).toEqual([
      'กระทรวงยุติธรรม',
      'กระทรวงเดิม',
    ])
  })

  const options = (wrapper: VueWrapper, selector: string): string[] =>
    wrapper.get(selector).findAll('option').map((o) => o.text())

  it('offers only กระทรวง and กรม for a new unit, and every level for an existing one', async () => {
    const wrapper = mountPage()
    await click(wrapper, 'เพิ่มหน่วยงาน')
    expect(options(wrapper, '#org-type')).toEqual(['กระทรวง', 'กรม'])
    expect(wrapper.find('#org-is-active').exists()).toBe(false)

    await click(wrapper, 'ยกเลิก')
    await click(wrapper, 'แก้ไข', 1)
    expect(options(wrapper, '#org-type')).toEqual(['กระทรวง', 'กรม', 'สำนัก/กอง', 'สำนักงานจังหวัด', 'กลุ่มงาน', 'สาขา'])
    expect(wrapper.find('#org-is-active').exists()).toBe(true)
  })

  it('moves a กรม down to สำนัก/กอง under another กรม', async () => {
    const wrapper = mountPage()
    await click(wrapper, 'แก้ไข', 1)

    await wrapper.get('#org-type').setValue('division')
    await flushPromises()
    expect(options(wrapper, '#org-parent')).toEqual(['กรมเดิม'])
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    await vi.waitFor(() => expect(wrapper.text()).toContain('กรุณาเลือกต้นสังกัด'))
    expect(mockMutateUpdate).not.toHaveBeenCalled()

    await wrapper.get('#org-parent').setValue('8')
    await wrapper.get('form').trigger('submit')
    await flushPromises()

    await vi.waitFor(() => expect(mockMutateUpdate).toHaveBeenCalled())
    expect(mockMutateUpdate.mock.calls[0][0]).toMatchObject({ id: 7, data: { org_type: 'division', parent_id: 8 } })
    await flushPromises()
    expect(toastAdd).toHaveBeenCalledWith(expect.objectContaining({ detail: 'ย้ายไปอยู่ในเมนูสำนัก/กองแล้ว' }))
  })
})
