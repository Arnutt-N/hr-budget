// @vitest-environment happy-dom
import { describe, expect, test, vi } from 'vitest'
import { ref } from 'vue'
import { mount } from '@vue/test-utils'
import RequestDetailPage from '../RequestDetailPage.vue'

vi.mock('vue-router', () => ({
  useRoute: () => ({ params: { id: '42' } }),
}))

vi.mock('@/stores/auth', () => ({
  useAuthStore: () => ({ user: { id: 1, role: 'approver_division', name: 'Approver' } }),
}))

vi.mock('@/queries/useBudgetRequests', () => ({
  useBudgetRequest: () => ({
    isLoading: ref(false),
    data: ref({
      id: 42,
      request_title: 'คำขอทดสอบสายอนุมัติ',
      fiscal_year: 2570,
      org_name: 'กองบริหารทรัพยากรบุคคล',
      request_status: 'pending',
      total_amount: '10000.00',
      created_by: 99,
      created_by_name: 'ผู้ยื่นคำขอ',
      created_at: '2026-12-01T09:00:00Z',
      submitted_at: '2026-12-01T10:00:00Z',
      rejected_reason: null,
      items: [],
      approvals: [],
    }),
  }),
  useSubmitBudgetRequest: () => ({ mutateAsync: vi.fn(), isPending: ref(false) }),
}))

describe('RequestDetailPage', () => {
  test('mounts ApprovalChainPanel for the loaded request', () => {
    const wrapper = mount(RequestDetailPage, {
      global: {
        stubs: {
          'router-link': true,
          PageHeader: { template: '<div><slot /></div>' },
          StatusBadge: true,
          QueryErrorState: true,
          FileUploader: true,
          ApprovalChainPanel: {
            name: 'ApprovalChainPanel',
            props: ['requestId'],
            template: '<div data-testid="approval-chain-panel" :data-request-id="requestId"></div>',
          },
        },
      },
    })

    const panel = wrapper.find('[data-testid="approval-chain-panel"]')
    expect(panel.exists()).toBe(true)
    expect(panel.attributes('data-request-id')).toBe('42')
  })
})
