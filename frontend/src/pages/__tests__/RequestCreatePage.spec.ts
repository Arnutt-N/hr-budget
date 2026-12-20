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
const CURRENT_YEAR = { id: 1, year: 2569, is_current: true }
const yearState = {
  data: ref<typeof CURRENT_YEAR[] | undefined>([CURRENT_YEAR]),
  isError: ref(false),
  error: ref<unknown>(null),
  refetch: vi.fn(),
}

vi.mock('@/queries/useFiscalYears', () => ({
  useFiscalYearList: () => yearState,
  useFiscalYearOptions: () => ref([{ label: 'ปีงบ 2569', value: 2569 }]),
}))
vi.mock('@/queries/useOrganizations', () => ({
  useOrganizationList: () => ({ data: ref([]) }),
}))

beforeEach(() => {
  yearState.data.value = [CURRENT_YEAR]
  yearState.isError.value = false
  yearState.error.value = null
})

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

describe('RequestCreatePage fiscal-year readiness', () => {
  function mountForm() {
    return mount(RequestCreatePage, {
      global: {
        stubs: {
          'router-link': true,
          Select: true,
          QueryErrorState: {
            props: ['error', 'retry'],
            template:
              '<div data-testid="query-error">{{ error?.message ?? error }}<button type="button" @click="retry">retry</button></div>',
          },
        },
      },
    })
  }

  function saveDraftButton(wrapper: ReturnType<typeof mountForm>) {
    return wrapper.findAll('button').find((b) => b.text() === 'บันทึกร่าง')!
  }

  async function fillForm(wrapper: ReturnType<typeof mountForm>) {
    await wrapper.find('#req-title').setValue('คำขอทดสอบ')
    await wrapper.find('input[aria-label="แถว 1 ชื่อรายการ"]').setValue('ครุภัณฑ์')
  }

  beforeEach(() => {
    vi.clearAllMocks()
    createMock.mockResolvedValue({ id: 7 })
  })

  test('keeps both buttons disabled and sends nothing while the year list is pending', async () => {
    yearState.data.value = undefined
    const wrapper = mountForm()
    await fillForm(wrapper)

    expect(saveDraftButton(wrapper).attributes('disabled')).toBeDefined()
    expect(wrapper.find('button[type="submit"]').attributes('disabled')).toBeDefined()

    await saveDraftButton(wrapper).trigger('click')
    await wrapper.find('form').trigger('submit')
    await flushPromises()

    expect(createMock).not.toHaveBeenCalled()
  })

  test('enables the buttons and sends the current year once the list arrives', async () => {
    yearState.data.value = undefined
    const wrapper = mountForm()
    await fillForm(wrapper)

    yearState.data.value = [CURRENT_YEAR]
    await flushPromises()

    expect(saveDraftButton(wrapper).attributes('disabled')).toBeUndefined()
    await saveDraftButton(wrapper).trigger('click')
    await flushPromises()

    expect(createMock).toHaveBeenCalledTimes(1)
    expect(createMock.mock.calls[0][0]).toMatchObject({ fiscal_year: 2569 })
  })

  test('shows a retryable error state when the year list fails to load', async () => {
    yearState.data.value = undefined
    yearState.isError.value = true
    yearState.error.value = new Error('โหลดปีงบประมาณไม่สำเร็จ')
    const wrapper = mountForm()

    expect(wrapper.get('[data-testid="query-error"]').text()).toContain('โหลดปีงบประมาณไม่สำเร็จ')
    expect(wrapper.find('button[type="submit"]').attributes('disabled')).toBeDefined()

    await wrapper.get('[data-testid="query-error"] button').trigger('click')
    expect(yearState.refetch).toHaveBeenCalledTimes(1)
  })

  test('shows a retryable message when the year list loads empty', async () => {
    yearState.data.value = []
    const wrapper = mountForm()

    expect(wrapper.get('[data-testid="query-error"]').text()).toContain('ยังไม่มีปีงบประมาณในระบบ')
    expect(wrapper.find('button[type="submit"]').attributes('disabled')).toBeDefined()
  })
})
