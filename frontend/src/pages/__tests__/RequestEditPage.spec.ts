// @vitest-environment happy-dom
import { beforeEach, describe, expect, test, vi } from 'vitest'
import { ref } from 'vue'
import { flushPromises, mount } from '@vue/test-utils'
import { HttpError } from '@/composables/useApi'
import type { BudgetRequest } from '@/types/budget-request'
import RequestEditPage from '../RequestEditPage.vue'

const { pushMock, replaceMock, updateMock, toastAddMock } = vi.hoisted(() => ({
  pushMock: vi.fn(),
  replaceMock: vi.fn(),
  updateMock: vi.fn(),
  toastAddMock: vi.fn(),
}))

const loadedRequest: BudgetRequest = {
  id: 5,
  fiscal_year: 2569,
  request_title: 'คำขอเดิม',
  request_status: 'draft',
  total_amount: '100.00',
  created_by: 1,
  org_id: null,
  revision: 4,
  created_at: '2026-12-01T09:00:00Z',
  updated_at: '2026-12-01T09:00:00Z',
  submitted_at: null,
  approved_at: null,
  rejected_at: null,
  rejected_reason: null,
  items: [
    {
      item_name: 'ครุภัณฑ์',
      quantity: '1',
      unit_price: '100.00',
      amount: '100.00',
      remark: null,
      category_item_id: null,
    },
  ],
}

let currentUser = { id: 1, role: 'viewer' }
const queryState = {
  data: ref<BudgetRequest | null>(loadedRequest),
  isError: ref(false),
  error: ref<unknown>(null),
  refetch: vi.fn(),
}

vi.mock('vue-router', () => ({
  useRoute: () => ({ params: { id: '5' } }),
  useRouter: () => ({ push: pushMock, replace: replaceMock }),
}))
vi.mock('primevue/usetoast', () => ({ useToast: () => ({ add: toastAddMock }) }))
vi.mock('primevue/useconfirm', () => ({ useConfirm: () => ({ require: vi.fn() }) }))
vi.mock('@/stores/auth', () => ({ useAuthStore: () => ({ user: currentUser }) }))
vi.mock('@/queries/useBudgetRequests', () => ({
  useBudgetRequest: () => queryState,
  useUpdateBudgetRequest: () => ({ mutateAsync: updateMock, isPending: ref(false) }),
}))
vi.mock('@/queries/useFiscalYears', () => ({
  useFiscalYearList: () => ({ data: ref([{ id: 1, year: 2569, is_current: true }]) }),
  useFiscalYearOptions: () => ref([{ label: 'ปีงบ 2569', value: 2569 }]),
}))
vi.mock('@/queries/useOrganizations', () => ({
  useOrganizationList: () => ({ data: ref([]) }),
}))

beforeEach(() => {
  currentUser = { id: 1, role: 'viewer' }
  queryState.data.value = loadedRequest
  queryState.isError.value = false
  queryState.error.value = null
})

function mountPage() {
  return mount(RequestEditPage, {
    global: {
      stubs: {
        'router-link': true,
        Select: true,
        ItemEditor: true,
        FileUploader: true,
        PageHeader: { template: '<div><slot /></div>' },
        QueryErrorState: {
          props: ['error', 'retry'],
          template:
            '<div><p role="alert">{{ error?.message ?? error }}</p><button type="button" @click="retry">ลองอีกครั้ง</button></div>',
        },
      },
    },
  })
}

async function clickSave(wrapper: ReturnType<typeof mountPage>) {
  const button = wrapper.findAll('button').find((b) => b.text() === 'บันทึก')
  expect(button).toBeDefined()
  await button!.trigger('click')
  await flushPromises()
}

describe('RequestEditPage optimistic lock', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    updateMock.mockResolvedValue({ id: 5 })
  })

  test('sends the revision it loaded with the update and returns to the detail page', async () => {
    const wrapper = mountPage()

    await clickSave(wrapper)

    expect(updateMock).toHaveBeenCalledTimes(1)
    expect(updateMock.mock.calls[0][0]).toMatchObject({
      id: 5,
      data: { revision: 4, request_title: 'คำขอเดิม', fiscal_year: 2569 },
    })
    expect(pushMock).toHaveBeenCalledWith('/requests/5')
  })

  test('leaves the items out when only the title changed, so the stored total stays', async () => {
    const wrapper = mountPage()

    await clickSave(wrapper)

    expect(updateMock.mock.calls[0][0].data).not.toHaveProperty('items')
  })

  test('sends the items once they were edited', async () => {
    const wrapper = mountPage()
    const edited = [{ ...loadedRequest.items![0], quantity: '2' }]
    wrapper.findComponent({ name: 'ItemEditor' }).vm.$emit('update:modelValue', edited)
    await flushPromises()

    await clickSave(wrapper)

    expect(updateMock.mock.calls[0][0].data.items).toEqual([expect.objectContaining({ quantity: '2' })])
  })

  test.each([
    [409, 'ข้อมูลนี้ถูกแก้ไขโดยผู้ใช้อื่นแล้ว กรุณาโหลดข้อมูลล่าสุดแล้วบันทึกอีกครั้ง'],
    [422, 'ไม่พบเวอร์ชันข้อมูล กรุณาโหลดหน้าใหม่แล้วบันทึกอีกครั้ง'],
    [500, 'เซิร์ฟเวอร์ขัดข้อง'],
  ])('shows the server message on a %i and stays on the form', async (status, message) => {
    updateMock.mockRejectedValueOnce(new HttpError(message, status))
    const wrapper = mountPage()

    await clickSave(wrapper)

    expect(wrapper.get('[role="alert"]').text()).toBe(message)
    expect(pushMock).not.toHaveBeenCalled()
  })
})

describe('RequestEditPage access and load failure', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    updateMock.mockResolvedValue({ id: 5 })
  })

  test('shows a retryable error state instead of the loading text when the request query fails', async () => {
    queryState.data.value = null
    queryState.isError.value = true
    queryState.error.value = new Error('ไม่พบคำขอ')
    const wrapper = mountPage()
    await flushPromises()

    expect(wrapper.get('[role="alert"]').text()).toBe('ไม่พบคำขอ')
    expect(wrapper.text()).not.toContain('กำลังโหลด')
    expect(replaceMock).not.toHaveBeenCalled()

    await wrapper.findAll('button').find((b) => b.text() === 'ลองอีกครั้ง')!.trigger('click')
    expect(queryState.refetch).toHaveBeenCalledTimes(1)
  })

  test('turns a user who is neither the creator nor an admin back to the detail page', async () => {
    currentUser = { id: 2, role: 'viewer' }
    const wrapper = mountPage()
    await flushPromises()

    expect(replaceMock).toHaveBeenCalledWith('/requests/5')
    expect(toastAddMock).toHaveBeenCalledWith(
      expect.objectContaining({ summary: 'คุณไม่มีสิทธิ์แก้ไขคำขอนี้' }),
    )
    expect(updateMock).not.toHaveBeenCalled()
    expect(wrapper.text()).not.toContain('กำลังโหลด')
    expect(wrapper.findAll('button').some((b) => b.text() === 'บันทึก')).toBe(false)
  })

  test('turns the creator back when the request is no longer editable', async () => {
    queryState.data.value = { ...loadedRequest, request_status: 'pending' }
    const wrapper = mountPage()
    await flushPromises()

    expect(replaceMock).toHaveBeenCalledWith('/requests/5')
    expect(toastAddMock).toHaveBeenCalledWith(
      expect.objectContaining({ summary: 'คำขอนี้ไม่อยู่ในสถานะที่แก้ไขได้' }),
    )
    expect(wrapper.findAll('button').some((b) => b.text() === 'บันทึก')).toBe(false)
  })

  test('tells an admin that the status, not the permission, blocks the edit', async () => {
    currentUser = { id: 2, role: 'admin' }
    queryState.data.value = { ...loadedRequest, request_status: 'pending' }
    const wrapper = mountPage()
    await flushPromises()

    expect(replaceMock).toHaveBeenCalledWith('/requests/5')
    expect(toastAddMock).toHaveBeenCalledWith(
      expect.objectContaining({ summary: 'คำขอนี้ไม่อยู่ในสถานะที่แก้ไขได้' }),
    )
  })

  test('lets an admin open a draft created by someone else', async () => {
    currentUser = { id: 2, role: 'admin' }
    const wrapper = mountPage()

    await clickSave(wrapper)

    expect(updateMock).toHaveBeenCalledTimes(1)
    expect(replaceMock).not.toHaveBeenCalled()
  })
})
