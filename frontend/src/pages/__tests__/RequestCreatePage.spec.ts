// @vitest-environment happy-dom
import { describe, expect, test, vi, beforeEach } from 'vitest'
import { ref } from 'vue'
import { mount, flushPromises } from '@vue/test-utils'
import RequestCreatePage from '../RequestCreatePage.vue'

const { pushMock, toastAddMock, createMock, submitMock } = vi.hoisted(() => ({
  pushMock: vi.fn(),
  toastAddMock: vi.fn(),
  createMock: vi.fn(),
  submitMock: vi.fn(),
}))

vi.mock('vue-router', () => ({ useRouter: () => ({ push: pushMock }) }))
vi.mock('primevue/usetoast', () => ({ useToast: () => ({ add: toastAddMock }) }))
vi.mock('@/queries/useBudgetRequests', () => ({
  useCreateBudgetRequest: () => ({ mutateAsync: createMock, isPending: ref(false) }),
  useSubmitBudgetRequest: () => ({ mutateAsync: submitMock, isPending: ref(false) }),
}))
vi.mock('@/queries/useFiscalYears', () => ({
  useFiscalYearList: () => ({ data: ref([{ id: 1, year: 2569, is_current: true }]) }),
  useFiscalYearOptions: () => ref([{ label: 'ปีงบ 2569', value: 2569 }]),
}))
vi.mock('@/queries/useOrganizations', () => ({
  useOrganizationList: () => ({ data: ref([]) }),
}))

describe('RequestCreatePage submit-once (double-submit regression)', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    createMock.mockResolvedValue({ id: 7 })
    submitMock.mockResolvedValue(undefined)
  })

  test('one user submit creates exactly one request', async () => {
    // Arrange
    const wrapper = mount(RequestCreatePage, {
      global: { stubs: { 'router-link': true, Select: true } },
    })
    await wrapper.find('#req-title').setValue('คำขอทดสอบ')
    await wrapper.find('input[aria-label="แถว 1 ชื่อรายการ"]').setValue('ครุภัณฑ์')

    // Act — emulate browser event order for a real user click on a submit
    // button (happy-dom runs neither side of the activation chain, so dispatch
    // both explicitly): click first, then the submit it would cause.
    // Note: real browsers would NOT actually double-POST here — TanStack sets
    // isPending synchronously, Vue flushes :disabled in the microtask checkpoint
    // before activation behavior, and the disabled button suppresses submit.
    // This spec guards the single-binding wiring invariant instead.
    await wrapper.find('button[type="submit"]').trigger('click')
    await wrapper.find('form').trigger('submit')
    await flushPromises()

    // Assert
    expect(createMock).toHaveBeenCalledTimes(1)
    expect(submitMock).toHaveBeenCalledTimes(1)
    expect(pushMock).toHaveBeenCalledWith('/requests/7')
  })
})

// The backend replays a POST that repeats a key with the same content and
// rejects the same key with different content (409), so the key must follow
// the payload: stable across retries, fresh once the user changes anything.
describe('RequestCreatePage idempotency key', () => {
  const MAX_KEY_LENGTH = 191

  function mountForm() {
    return mount(RequestCreatePage, {
      global: { stubs: { 'router-link': true, Select: true, QueryErrorState: true } },
    })
  }

  async function fillForm(wrapper: ReturnType<typeof mountForm>, title = 'คำขอทดสอบ') {
    await wrapper.find('#req-title').setValue(title)
    await wrapper.find('input[aria-label="แถว 1 ชื่อรายการ"]').setValue('ครุภัณฑ์')
  }

  async function clickSaveDraft(wrapper: ReturnType<typeof mountForm>) {
    const button = wrapper.findAll('button').find((b) => b.text() === 'บันทึกร่าง')
    expect(button).toBeDefined()
    await button!.trigger('click')
    await flushPromises()
  }

  // Every create call must carry a key, so an equality check below can never
  // pass vacuously on two missing keys.
  function sentKeys(): string[] {
    return createMock.mock.calls.map(([payload]) => {
      expect(payload.idempotency_key).toEqual(expect.any(String))
      return payload.idempotency_key as string
    })
  }

  beforeEach(() => {
    vi.clearAllMocks()
    createMock.mockResolvedValue({ id: 7 })
  })

  test('sends a non-empty idempotency_key within the backend length limit', async () => {
    const wrapper = mountForm()
    await fillForm(wrapper)

    await clickSaveDraft(wrapper)

    const [key] = sentKeys()
    expect(typeof key).toBe('string')
    expect(key.length).toBeGreaterThan(0)
    expect(key.length).toBeLessThanOrEqual(MAX_KEY_LENGTH)
    expect(createMock.mock.calls[0][0]).toMatchObject({
      request_title: 'คำขอทดสอบ',
      fiscal_year: 2569,
    })
  })

  test('retrying an identical payload after a failure reuses the same key', async () => {
    createMock.mockRejectedValueOnce(new Error('network down'))
    const wrapper = mountForm()
    await fillForm(wrapper)

    await clickSaveDraft(wrapper)
    await clickSaveDraft(wrapper)

    expect(createMock).toHaveBeenCalledTimes(2)
    const [first, second] = sentKeys()
    expect(second).toBe(first)
    expect(pushMock).toHaveBeenCalledWith('/requests/7')
  })

  test('two rapid clicks on the same payload send the same key', async () => {
    const wrapper = mountForm()
    await fillForm(wrapper)
    const button = wrapper.findAll('button').find((b) => b.text() === 'บันทึกร่าง')

    void button!.trigger('click')
    void button!.trigger('click')
    await flushPromises()

    expect(createMock).toHaveBeenCalledTimes(2)
    const [first, second] = sentKeys()
    expect(second).toBe(first)
  })

  test('changing the payload after a failed attempt sends a new key', async () => {
    createMock.mockRejectedValueOnce(new Error('network down'))
    const wrapper = mountForm()
    await fillForm(wrapper)
    await clickSaveDraft(wrapper)

    await wrapper.find('#req-title').setValue('คำขอทดสอบ (แก้ไขชื่อ)')
    await clickSaveDraft(wrapper)

    expect(createMock).toHaveBeenCalledTimes(2)
    const [first, second] = sentKeys()
    expect(second).not.toBe(first)
  })
})
