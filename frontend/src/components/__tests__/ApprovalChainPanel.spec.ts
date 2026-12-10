// @vitest-environment happy-dom
import { describe, expect, test, vi, beforeEach } from 'vitest'
import { ref } from 'vue'
import { mount, flushPromises } from '@vue/test-utils'
import ApprovalChainPanel from '../ApprovalChainPanel.vue'

const { approveMock, rejectMock, toastAddMock } = vi.hoisted(() => ({
  approveMock: vi.fn(),
  rejectMock: vi.fn(),
  toastAddMock: vi.fn(),
}))

vi.mock('primevue/usetoast', () => ({ useToast: () => ({ add: toastAddMock }) }))

vi.mock('@/queries/useApprovalChain', () => ({
  useApprovalLevels: () => ({
    data: ref([
      { id: 1, level: 1, code: 'division', name_th: 'ระดับกอง' },
      { id: 2, level: 2, code: 'department', name_th: 'ระดับกรม' },
    ]),
  }),
  useApprovalStatus: () => ({
    data: ref({
      request_id: 42,
      request_status: 'pending',
      current_level: 1,
      history: [],
    }),
  }),
  useApproveStep: () => ({ mutateAsync: approveMock, isPending: ref(false) }),
  useRejectStep: () => ({ mutateAsync: rejectMock, isPending: ref(false) }),
}))

vi.mock('@/queries/usePermissions', () => ({
  useMyPermissions: () => ({
    data: ref({
      is_super_admin: false,
      has_all: false,
      permissions: ['request.approve', 'request.reject'],
      org_ids: [10],
    }),
  }),
}))

describe('ApprovalChainPanel', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    approveMock.mockResolvedValue({})
    rejectMock.mockResolvedValue({})
  })

  test('renders stepper and invokes approve mutation on click', async () => {
    const wrapper = mount(ApprovalChainPanel, {
      props: { requestId: 42 },
      global: {
        stubs: {
          Message: { template: '<div><slot /></div>' },
          Button: {
            props: ['label', 'disabled', 'loading'],
            emits: ['click'],
            template: '<button type="button" :disabled="disabled || loading" @click="$emit(\'click\')">{{ label }}<slot name="icon" /></button>',
          },
        },
      },
    })

    expect(wrapper.text()).toContain('สายอนุมัติหลายชั้น')
    expect(wrapper.text()).toContain('ระดับกอง')

    const approveBtn = wrapper.findAll('button').find((b) => b.text().includes('อนุมัติขั้นนี้'))
    expect(approveBtn?.exists()).toBe(true)
    await approveBtn!.trigger('click')
    await flushPromises()

    expect(approveMock).toHaveBeenCalledTimes(1)
  })
})
