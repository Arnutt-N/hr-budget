// @vitest-environment happy-dom
import { describe, expect, test, vi, beforeEach } from 'vitest'
import { ref } from 'vue'
import { mount, flushPromises } from '@vue/test-utils'
import ApprovalChainPanel from '../ApprovalChainPanel.vue'

const { approveMock, rejectMock, toastAddMock, testPermissions } = vi.hoisted(() => ({
  approveMock: vi.fn(),
  rejectMock: vi.fn(),
  toastAddMock: vi.fn(),
  testPermissions: { current: ['request.approve', 'request.reject'] },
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
      permissions: testPermissions.current,
      org_ids: [10],
    }),
  }),
}))

describe('ApprovalChainPanel', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    approveMock.mockResolvedValue({})
    rejectMock.mockResolvedValue({})
    testPermissions.current = ['request.approve', 'request.reject']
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

  test('a reject-only user can reject without an approve button', async () => {
    testPermissions.current = ['request.reject']
    const wrapper = mount(ApprovalChainPanel, {
      props: { requestId: 42 },
      global: {
        stubs: {
          Message: { template: '<div><slot /></div>' },
          Button: {
            props: ['label', 'disabled', 'loading'],
            emits: ['click'],
            template: '<button type="button" @click="$emit(\'click\')">{{ label }}</button>',
          },
        },
      },
    })

    expect(wrapper.text()).not.toContain('อนุมัติขั้นนี้')
    const reject = wrapper.findAll('button').find((button) => button.text() === 'ปฏิเสธ')
    expect(reject).toBeDefined()
    await reject!.trigger('click')
    await wrapper.find('textarea').setValue('เหตุผลทดสอบ')
    const confirm = wrapper.findAll('button').find((button) => button.text() === 'ยืนยันปฏิเสธ')
    expect(confirm).toBeDefined()
    await confirm!.trigger('click')
    await flushPromises()
    expect(rejectMock).toHaveBeenCalledWith('เหตุผลทดสอบ')
  })

  test('an approve-only user does not see the reject button', () => {
    testPermissions.current = ['request.approve']
    const wrapper = mount(ApprovalChainPanel, {
      props: { requestId: 42 },
      global: { stubs: { Message: true, Button: { props: ['label'], template: '<button>{{ label }}</button>' } } },
    })

    expect(wrapper.text()).toContain('อนุมัติขั้นนี้')
    expect(wrapper.findAll('button').some((button) => button.text() === 'ปฏิเสธ')).toBe(false)
  })
})
