// @vitest-environment happy-dom
import { beforeEach, describe, expect, test, vi } from 'vitest'
import { ref } from 'vue'
import { flushPromises, mount } from '@vue/test-utils'
import { HttpError } from '@/composables/useApi'
import type { BudgetRequest } from '@/types/budget-request'
import RequestEditPage from '../RequestEditPage.vue'

const { pushMock, replaceMock, updateMock } = vi.hoisted(() => ({
  pushMock: vi.fn(),
  replaceMock: vi.fn(),
  updateMock: vi.fn(),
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

vi.mock('vue-router', () => ({
  useRoute: () => ({ params: { id: '5' } }),
  useRouter: () => ({ push: pushMock, replace: replaceMock }),
}))
vi.mock('primevue/usetoast', () => ({ useToast: () => ({ add: vi.fn() }) }))
vi.mock('primevue/useconfirm', () => ({ useConfirm: () => ({ require: vi.fn() }) }))
vi.mock('@/queries/useBudgetRequests', () => ({
  useBudgetRequest: () => ({ data: ref(loadedRequest) }),
  useUpdateBudgetRequest: () => ({ mutateAsync: updateMock, isPending: ref(false) }),
}))
vi.mock('@/queries/useFiscalYears', () => ({
  useFiscalYearList: () => ({ data: ref([{ id: 1, year: 2569, is_current: true }]) }),
  useFiscalYearOptions: () => ref([{ label: 'ปีงบ 2569', value: 2569 }]),
}))
vi.mock('@/queries/useOrganizations', () => ({
  useOrganizationList: () => ({ data: ref([]) }),
}))

function mountPage() {
  return mount(RequestEditPage, {
    global: {
      stubs: {
        'router-link': true,
        Select: true,
        ItemEditor: true,
        FileUploader: true,
        PageHeader: { template: '<div><slot /></div>' },
        QueryErrorState: { props: ['error'], template: '<p role="alert">{{ error }}</p>' },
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

  test('shows the Thai conflict message on a 409 and stays on the form', async () => {
    updateMock.mockRejectedValueOnce(new HttpError('ข้อมูลนี้ถูกแก้ไขโดยผู้ใช้อื่นแล้ว', 409))
    const wrapper = mountPage()

    await clickSave(wrapper)

    const alert = wrapper.get('[role="alert"]').text()
    expect(alert).toContain('ถูกแก้ไขในแท็บอื่นแล้ว')
    expect(alert).toContain('โหลดหน้าใหม่')
    expect(pushMock).not.toHaveBeenCalled()
  })

  test('shows a Thai message when the server rejects a missing revision with 422', async () => {
    updateMock.mockRejectedValueOnce(
      new HttpError('revision is required', 422, { revision: 'revision is required' }),
    )
    const wrapper = mountPage()

    await clickSave(wrapper)

    const alert = wrapper.get('[role="alert"]').text()
    expect(alert).toContain('เวอร์ชัน')
    expect(alert).toContain('โหลดหน้าใหม่')
    expect(alert).not.toContain('revision is required')
    expect(pushMock).not.toHaveBeenCalled()
  })

  test('surfaces the server message for other failures instead of the conflict text', async () => {
    updateMock.mockRejectedValueOnce(new HttpError('เซิร์ฟเวอร์ขัดข้อง', 500))
    const wrapper = mountPage()

    await clickSave(wrapper)

    expect(wrapper.get('[role="alert"]').text()).toBe('เซิร์ฟเวอร์ขัดข้อง')
  })
})
