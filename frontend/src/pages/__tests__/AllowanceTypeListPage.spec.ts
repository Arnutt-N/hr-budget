// @vitest-environment happy-dom
import { defineComponent, ref } from 'vue'
import { mount } from '@vue/test-utils'
import PrimeVue from 'primevue/config'
import { beforeEach, describe, expect, test, vi } from 'vitest'
import AllowanceTypeListPage from '../AllowanceTypeListPage.vue'
import type { AllowanceType } from '@/types/allowance'

const updateMutateAsync = vi.fn()
const notifySuccess = vi.fn()
const notifyError = vi.fn()
const notifyWarn = vi.fn()

const sampleType: AllowanceType = {
  id: 7,
  code: 'POS_ALLOW',
  name_th: 'เงินประจำตำแหน่ง',
  short_name: 'ปจต.',
  expense_item_id: 12,
  expense_item_name: 'เงินประจำตำแหน่ง',
  scope: 'position',
  vacant_eligible: 1,
  report_scope: 'personnel',
  basis: 'by_level',
  rate_kind: 'exact',
  budget_basis: 'establishment',
  legal_ref: 'ระเบียบ 2566',
  is_active: 1,
}

vi.mock('@/composables/useNotify', () => ({
  useNotify: () => ({
    success: notifySuccess,
    error: notifyError,
    warn: notifyWarn,
    info: vi.fn(),
  }),
}))

vi.mock('@/composables/useDeleteConfirm', () => ({
  useDeleteConfirm: () => vi.fn(),
}))

vi.mock('@/queries/useAllowances', () => ({
  useAllowanceTypeList: () => ({
    data: ref([sampleType]),
    isLoading: ref(false),
    isError: ref(false),
    error: ref(null),
  }),
  useUpdateAllowanceType: () => ({
    mutateAsync: updateMutateAsync,
    isPending: ref(false),
  }),
  useAllowanceRates: () => ({
    data: ref([]),
    isLoading: ref(false),
  }),
  useCreateAllowanceRate: () => ({
    mutateAsync: vi.fn(),
    isPending: ref(false),
  }),
  useDeleteAllowanceRate: () => ({
    mutateAsync: vi.fn(),
    isPending: ref(false),
  }),
}))

const DialogStub = defineComponent({
  name: 'Dialog',
  props: { visible: Boolean, header: String },
  template: '<div v-if="visible" data-test="dialog"><h2>{{ header }}</h2><slot /></div>',
})

describe('AllowanceTypeListPage', () => {
  beforeEach(() => {
    updateMutateAsync.mockReset()
    updateMutateAsync.mockResolvedValue({})
    notifySuccess.mockReset()
    notifyError.mockReset()
    notifyWarn.mockReset()
  })

  test('renders code column and แก้ไข button, and saves updated code', async () => {
    const wrapper = mount(AllowanceTypeListPage, {
      global: {
        plugins: [PrimeVue],
        stubs: { Dialog: DialogStub },
      },
    })

    expect(wrapper.text()).toContain('POS_ALLOW')
    const editBtn = wrapper.findAll('button').find((b) => b.text().trim() === 'แก้ไข')
    expect(editBtn).toBeDefined()

    await editBtn!.trigger('click')

    const codeInput = wrapper.find<HTMLInputElement>('input#at-code')
    expect(codeInput.element.value).toBe('POS_ALLOW')
    await codeInput.setValue('POS_ALLOW_NEW')

    const saveBtn = wrapper.findAll('button').find((b) => b.text().trim() === 'บันทึก')
    await saveBtn!.trigger('click')

    expect(updateMutateAsync).toHaveBeenCalledTimes(1)
    expect(updateMutateAsync).toHaveBeenCalledWith({
      id: 7,
      data: expect.objectContaining({
        code: 'POS_ALLOW_NEW',
        short_name: 'ปจต.',
        name_th: 'เงินประจำตำแหน่ง',
      }),
    })
  })
})
