// @vitest-environment happy-dom
import { describe, it, expect, vi, beforeEach } from 'vitest'
import { mount, flushPromises } from '@vue/test-utils'
import { ref } from 'vue'
import DivisionListPage from '../DivisionListPage.vue'
import type { Division } from '@/types/division'

const mockMutateUpdate = vi.fn().mockResolvedValue({})
const mockMutateCreate = vi.fn().mockResolvedValue({})
const mockMutateDelete = vi.fn().mockResolvedValue({})

const sampleDivisions: Division[] = [
  {
    id: 10,
    code: 'OPS-STRAT',
    name_th: 'กองยุทธศาสตร์และแผนงาน',
    name_en: null,
    short_name: null,
    parent_id: null,
    type: 'central',
    is_active: 1,
    sort_order: 1,
    created_at: '2026-01-01',
    updated_at: '2026-01-01',
  },
  {
    id: 11,
    code: 'OPS-HR',
    name_th: 'กองบริหารทรัพยากรบุคคล',
    name_en: null,
    short_name: 'กบค.',
    parent_id: null,
    type: 'central',
    is_active: 1,
    sort_order: 2,
    created_at: '2026-01-01',
    updated_at: '2026-01-01',
  },
]

vi.mock('@/queries/useDivisions', () => ({
  useDivisionList: () => ({
    data: ref(sampleDivisions),
    isLoading: ref(false),
    isError: ref(false),
    error: ref(null),
  }),
  useCreateDivision: () => ({ mutateAsync: mockMutateCreate, isPending: ref(false) }),
  useUpdateDivision: () => ({ mutateAsync: mockMutateUpdate, isPending: ref(false) }),
  useDeleteDivision: () => ({ mutateAsync: mockMutateDelete, isPending: ref(false) }),
}))

vi.mock('@/composables/useNotify', () => ({
  useNotify: () => ({ success: vi.fn(), error: vi.fn() }),
}))

vi.mock('@/composables/useDeleteConfirm', () => ({
  useDeleteConfirm: () => vi.fn(),
}))

describe('DivisionListPage', () => {
  beforeEach(() => {
    vi.clearAllMocks()
  })

  it('renders sort_order column and division names', () => {
    const wrapper = mount(DivisionListPage, {
      global: {
        stubs: {
          PageHeader: { template: '<div><slot /></div>' },
          DataTable: {
            props: ['value'],
            template: '<div><slot v-for="(row, idx) in value" :key="row.id" /></div>',
          },
          Column: { props: ['header', 'field'], template: '<div />' },
          Dialog: { template: '<div><slot /></div>' },
          Button: { template: '<button @click="$emit(\'click\')"><slot /></button>' },
          InputText: true,
          Select: true,
          Checkbox: true,
          Tag: true,
          RowActions: true,
          FormField: true,
          QueryErrorState: true,
          ListEmptyState: true,
        },
      },
    })

    expect(wrapper.html()).toContain('ลำดับ')
  })

  it('populates and submits sort_order when editing a division', async () => {
    const wrapper = mount(DivisionListPage, {
      global: {
        stubs: {
          PageHeader: { template: '<div><slot /></div>' },
          DataTable: {
            props: ['value'],
            template: `
              <div>
                <div v-for="(row, index) in value" :key="row.id" class="row">
                  <span class="order">{{ row.sort_order }}</span>
                  <button class="edit-btn" @click="$emit('edit', row)">edit</button>
                </div>
              </div>
            `,
          },
          Column: true,
          Dialog: {
            props: ['visible'],
            template: '<div v-if="visible"><slot /></div>',
          },
          Button: {
            props: ['label', 'type'],
            template: '<button :type="type || \'button\'" @click="$emit(\'click\')">{{ label }}</button>',
          },
          InputText: {
            props: ['modelValue', 'id'],
            template: '<input :id="id" :value="modelValue" @input="$emit(\'update:modelValue\', $event.target.value)" />',
          },
          Select: true,
          Checkbox: true,
          Tag: true,
          RowActions: true,
          FormField: { props: ['label', 'id'], template: '<div><label :for="id">{{ label }}</label><slot /></div>' },
          QueryErrorState: true,
          ListEmptyState: true,
        },
      },
    })

    const vm = wrapper.vm as unknown as { openEdit: (d: Division) => void }
    vm.openEdit(sampleDivisions[0])
    await flushPromises()

    const sortInput = wrapper.find('#div-sort-order')
    expect((sortInput.element as HTMLInputElement).value).toBe('1')

    await sortInput.setValue('5')
    await wrapper.find('form').trigger('submit')
    await vi.waitFor(() => {
      expect(mockMutateUpdate).toHaveBeenCalledWith({
        id: 10,
        data: expect.objectContaining({
          code: 'OPS-STRAT',
          sort_order: 5,
        }),
      })
    })
  })

  it('swaps sort_order by division id and handles tied 0 values without negative numbers', async () => {
    const wrapper = mount(DivisionListPage, {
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
          RowActions: true,
          FormField: true,
          QueryErrorState: true,
          ListEmptyState: true,
        },
      },
    })

    const vm = wrapper.vm as unknown as { moveOrder: (id: number, dir: -1 | 1) => Promise<void> }
    await vm.moveOrder(11, -1)

    expect(mockMutateUpdate).toHaveBeenCalledTimes(2)
    expect(mockMutateUpdate).toHaveBeenCalledWith({ id: 11, data: { sort_order: 1 } })
    expect(mockMutateUpdate).toHaveBeenCalledWith({ id: 10, data: { sort_order: 2 } })

    vi.clearAllMocks()
    sampleDivisions[0].sort_order = 0
    sampleDivisions[1].sort_order = 0
    await vm.moveOrder(11, -1)

    expect(mockMutateUpdate).toHaveBeenCalledTimes(1)
    expect(mockMutateUpdate).toHaveBeenCalledWith({ id: 10, data: { sort_order: 1 } })
    sampleDivisions[0].sort_order = 1
    sampleDivisions[1].sort_order = 2
  })
})
