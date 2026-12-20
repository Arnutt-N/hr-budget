// @vitest-environment happy-dom
import { beforeEach, describe, expect, test, vi } from 'vitest'
import { ref } from 'vue'
import { mount } from '@vue/test-utils'
import RequestDetailPage from '../RequestDetailPage.vue'

vi.mock('vue-router', () => ({
  useRoute: () => ({ params: { id: '42' } }),
}))

let currentUser = { id: 1, role: 'approver_division', name: 'Approver' }

vi.mock('@/stores/auth', () => ({
  useAuthStore: () => ({ user: currentUser }),
}))

const loadedRequest = {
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
}

const mockQueryState = {
  isLoading: ref(false),
  isError: ref(false),
  error: ref<unknown>(null),
  refetch: vi.fn(),
  data: ref<Record<string, unknown> | null>({ ...loadedRequest }),
}

beforeEach(() => {
  currentUser = { id: 1, role: 'approver_division', name: 'Approver' }
  mockQueryState.isError.value = false
  mockQueryState.error.value = null
  mockQueryState.data.value = { ...loadedRequest }
})

vi.mock('@/queries/useBudgetRequests', () => ({
  useBudgetRequest: () => mockQueryState,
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

  test('renders QueryErrorState instead of not-found when the request query fails', () => {
    mockQueryState.isError.value = true
    mockQueryState.error.value = new Error('โหลดล้มเหลว')
    mockQueryState.data.value = null

    const wrapper = mount(RequestDetailPage, {
      global: {
        stubs: {
          'router-link': true,
          PageHeader: { template: '<div><slot /></div>' },
          StatusBadge: true,
          QueryErrorState: {
            props: ['error'],
            template: '<div data-testid="query-error">{{ error?.message }}</div>',
          },
          FileUploader: true,
          ApprovalChainPanel: true,
        },
      },
    })

    expect(wrapper.find('[data-testid="query-error"]').text()).toBe('โหลดล้มเหลว')
    expect(wrapper.text()).not.toContain('ไม่พบคำของบประมาณ')
  })

  test('hides the edit link from a user who is neither the creator nor an admin', () => {
    mockQueryState.data.value = { ...loadedRequest, request_status: 'draft' }
    const wrapper = mountDetail()

    expect(wrapper.find('[to="/requests/42/edit"]').exists()).toBe(false)
  })

  test('shows the edit link to an admin on another user draft', () => {
    currentUser = { id: 1, role: 'admin', name: 'Admin' }
    mockQueryState.data.value = { ...loadedRequest, request_status: 'draft' }
    const wrapper = mountDetail()

    expect(wrapper.find('[to="/requests/42/edit"]').exists()).toBe(true)
  })
})

function mountDetail() {
  return mount(RequestDetailPage, {
    global: {
      stubs: {
        'router-link': true,
        PageHeader: { template: '<div><slot /></div>' },
        StatusBadge: true,
        QueryErrorState: true,
        FileUploader: true,
        ApprovalChainPanel: true,
      },
    },
  })
}
