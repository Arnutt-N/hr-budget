// @vitest-environment happy-dom
import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest'
import { computed, nextTick, ref } from 'vue'
import { mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import DisbursementWizardPage from '../DisbursementWizardPage.vue'
import { useDisbursementWizard } from '@/stores/disbursementWizard'
import { HttpError } from '@/composables/useApi'

const FISCAL_YEAR = 2569
const MONTH = 11
const ORG_A = { id: 101, name_th: 'หน่วยงาน ก' }
const ORG_B = { id: 202, name_th: 'หน่วยงาน ข' }

function permissionData(hasAllRecordOrgs: boolean, recordOrgIds: number[] = []) {
  return {
    user_id: 15,
    is_super_admin: false,
    has_all_orgs: true,
    organization_ids: [],
    permissions: ['disbursement.view', 'disbursement.record'],
    disbursement_record_scope: { has_all_orgs: hasAllRecordOrgs, organization_ids: recordOrgIds },
  }
}

const permissions = ref<ReturnType<typeof permissionData>>()
const organizations = ref<(typeof ORG_A)[]>()
const organizationsError = ref<Error | null>(null)
const organizationsFetching = ref(false)
const refetchOrganizations = vi.fn()
const createSession = vi.fn()
const creatingSession = ref(false)

vi.mock('vue-router', () => ({ useRouter: () => ({ push: vi.fn() }) }))
vi.mock('primevue/usetoast', () => ({ useToast: () => ({ add: vi.fn() }) }))
vi.mock('primevue/useconfirm', () => ({ useConfirm: () => ({ require: vi.fn() }) }))
vi.mock('@/stores/auth', () => ({ useAuthStore: () => ({ user: { role: 'viewer' } }) }))
vi.mock('@/queries/usePermissions', () => ({
  useMyPermissions: () => ({ data: permissions, isFetching: ref(false), isError: ref(false), error: ref(null) }),
}))
vi.mock('@/queries/useOrganizations', () => ({
  useOrganizationList: () => ({
    data: organizations,
    isFetching: organizationsFetching,
    isError: computed(() => organizationsError.value !== null),
    error: organizationsError,
    refetch: refetchOrganizations,
  }),
}))
vi.mock('@/queries/useFiscalYears', () => ({
  useFiscalYearList: () => ({ data: ref([{ year: FISCAL_YEAR, is_current: true }]) }),
  useFiscalYearOptions: () => ref([{ label: String(FISCAL_YEAR), value: FISCAL_YEAR }]),
}))
const saveRecord = vi.fn()
const recordDetail = ref<unknown>(undefined)
const refetchRecord = vi.fn()
const recordFailed = ref(false)
const recordError = ref<unknown>(null)
const createRecord = vi.fn()
const activities = ref<unknown[]>([])
// One active leaf item so seeding has something to prefill (A2/A3 tests).
const expenseTree = ref([
  {
    id: 1,
    code: 'ET-1',
    name_th: 'ประเภท',
    groups: [
      {
        id: 10,
        expense_type_id: 1,
        code: 'EG-1',
        name_th: 'กลุ่ม',
        items: [
          { id: 7, expense_group_id: 10, expense_type_id: 1, code: 'EI-7', name_th: 'รายการ', level: 4, is_header: 0, is_active: 1 },
        ],
      },
    ],
  },
])
vi.mock('@/queries/useDisbursements', () => ({
  useCreateSession: () => ({ mutateAsync: createSession, isPending: creatingSession }),
  useCreateRecord: () => ({ mutateAsync: createRecord, isPending: ref(false) }),
  useSaveRecord: () => ({ mutateAsync: saveRecord, isPending: ref(false) }),
  useSessionActivities: () => ({ data: activities, isLoading: ref(false) }),
  useDisbursementRecord: () => ({
    data: recordDetail,
    isLoading: ref(false),
    isError: computed(() => recordFailed.value),
    error: recordError,
    refetch: refetchRecord,
  }),
  useExpenseStructure: () => ({ data: expenseTree }),
}))

function mountWizard() {
  return mount(DisbursementWizardPage, {
    global: {
      plugins: [createPinia()],
      stubs: {
        Select: {
          props: ['modelValue', 'options', 'optionLabel', 'optionValue', 'placeholder', 'disabled'],
          emits: ['update:modelValue'],
          template: `
            <select :value="modelValue" :disabled="disabled" @change="$emit('update:modelValue', Number($event.target.value))">
              <option v-if="placeholder" value="">{{ placeholder }}</option>
              <option v-for="option in options" :key="option[optionValue]" :value="option[optionValue]">
                {{ option[optionLabel] }}
              </option>
            </select>
          `,
        },
        Message: { template: '<div role="alert"><slot /></div>' },
      },
    },
  })
}

let wrapper: ReturnType<typeof mountWizard>

async function chooseMonth() {
  wrapper = mountWizard()
  await wrapper.get('select[aria-labelledby="wiz-month-label"]').setValue(String(MONTH))
}

function organizationPicker() {
  return wrapper.get<HTMLSelectElement>('select[aria-labelledby="wiz-org-label"]')
}

function nextButton() {
  return wrapper.get<HTMLButtonElement>('section > div:last-child > button')
}

describe('DisbursementWizardPage organization selection', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    permissions.value = permissionData(true)
    organizations.value = [ORG_A, ORG_B]
    organizationsFetching.value = false
    organizationsError.value = null
    creatingSession.value = false
    createSession.mockResolvedValue({ id: 303 })
    recordFailed.value = false
    recordError.value = null
    recordDetail.value = undefined
  })

  afterEach(() => wrapper?.unmount())

  test('requires an explicit selection for an all-organization recorder and submits that organization', async () => {
    await chooseMonth()
    expect(nextButton().element.disabled).toBe(true)

    await organizationPicker().setValue(String(ORG_B.id))
    expect(nextButton().element.disabled).toBe(false)
    await nextButton().trigger('click')

    expect(createSession).toHaveBeenCalledExactlyOnceWith({
      organization_id: ORG_B.id,
      fiscal_year: FISCAL_YEAR,
      record_month: MONTH,
    })
  })

  test('defaults the only organization in record scope even with wider read visibility', async () => {
    permissions.value = permissionData(false, [ORG_B.id])
    await chooseMonth()

    expect(nextButton().element.disabled).toBe(false)
    await nextButton().trigger('click')

    expect(createSession).toHaveBeenCalledExactlyOnceWith({
      organization_id: ORG_B.id,
      fiscal_year: FISCAL_YEAR,
      record_month: MONTH,
    })
  })

  test('blocks submission while loading and when no organizations match the record scope', async () => {
    permissions.value = undefined
    organizations.value = undefined
    organizationsFetching.value = true
    await chooseMonth()

    expect(nextButton().element.disabled).toBe(true)
    await nextButton().trigger('click')

    permissions.value = permissionData(false)
    organizations.value = [ORG_A, ORG_B]
    organizationsFetching.value = false
    await nextTick()

    expect(wrapper.text()).toContain('ไม่มีหน่วยงานที่คุณสามารถบันทึกการเบิกจ่ายได้')
    expect(nextButton().element.disabled).toBe(true)
    await nextButton().trigger('click')
    expect(createSession).not.toHaveBeenCalled()
  })

  test('requires a new choice after the selected organization disappears', async () => {
    await chooseMonth()
    await organizationPicker().setValue(String(ORG_B.id))
    expect(nextButton().element.disabled).toBe(false)

    organizations.value = [ORG_A]
    await nextTick()

    expect(nextButton().element.disabled).toBe(true)
    await nextButton().trigger('click')
    expect(createSession).not.toHaveBeenCalled()
  })

  test('locks the session details while creation is pending', async () => {
    await chooseMonth()
    await organizationPicker().setValue(String(ORG_B.id))
    expect(nextButton().element.disabled).toBe(false)

    creatingSession.value = true
    await nextTick()

    expect(wrapper.findAll<HTMLSelectElement>('section select').map((select) => select.element.disabled))
      .toEqual([true, true, true])
    expect(nextButton().element.disabled).toBe(true)
  })

  test('shows a directory error and retry while blocking submission', async () => {
    organizations.value = undefined
    organizationsError.value = new Error('โหลดรายชื่อหน่วยงานไม่สำเร็จ')
    await chooseMonth()

    expect(wrapper.get('[role="alert"]').text()).toBe('โหลดรายชื่อหน่วยงานไม่สำเร็จ')
    const retryButton = wrapper.findAll('section button').find((button) => button.text() === 'ลองอีกครั้ง')
    expect(retryButton).toBeDefined()
    await retryButton?.trigger('click')
    expect(refetchOrganizations).toHaveBeenCalledTimes(1)
    expect(createSession).not.toHaveBeenCalled()
  })

  test('keeps the draft and shows a conflict alert when another user saved first', async () => {
    recordDetail.value = {
      record: { id: 42, session_id: 1, activity_id: 100, status: 'draft', revision: 3 },
      session: { id: 1, organization_id: 1, fiscal_year: FISCAL_YEAR, record_month: MONTH, record_date: '', created_by: null, created_at: '', updated_at: '' },
      activity: null,
      trackings: {},
    }
    saveRecord.mockRejectedValueOnce(new HttpError('ข้อมูลนี้ถูกแก้ไขโดยผู้ใช้อื่นแล้ว', 409))

    const pinia = createPinia()
    setActivePinia(pinia)
    wrapper = mount(DisbursementWizardPage, { global: { plugins: [pinia], stubs: { Select: true, Message: true } } })
    const wizard = useDisbursementWizard()
    wizard.setSession({ id: 1, organization_id: 1, fiscal_year: FISCAL_YEAR, record_month: MONTH, record_date: '', created_by: null, created_at: '', updated_at: '' })
    wizard.setRecord({ id: 42, session_id: 1, activity_id: 100, status: 'draft', revision: 3, created_at: '', updated_at: '' })
    await nextTick()
    wizard.setAmounts({ 7: { expense_item_id: 7, allocated: '1', transfer: '0', disbursed: '0', pending: '0', po: '0' } })
    wizard.goToStep(4)
    await nextTick()

    const saveButton = wrapper.findAll('button').find((b) => b.text() === 'บันทึก')
    expect(saveButton).toBeDefined()
    await saveButton!.trigger('click')
    await nextTick()

    expect(saveRecord).toHaveBeenCalledWith({ id: 42, body: { revision: 3, items: [expect.objectContaining({ expense_item_id: 7 })] } })
    expect(wrapper.get('[role="alert"]').text()).toContain('ถูกแก้ไขโดยผู้ใช้อื่น')
    // draft untouched
    expect(Object.keys(wizard.amounts)).toHaveLength(1)
    expect(wizard.record?.id).toBe(42)
  })

  test('picking the same record again reseeds even when the detail reference is unchanged (A2)', async () => {
    // Same object reference before and after the second pick (structural sharing).
    const detail = {
      record: { id: 42, session_id: 1, activity_id: 100, status: 'draft', revision: 3 },
      session: { id: 1, organization_id: 1, fiscal_year: FISCAL_YEAR, record_month: MONTH, record_date: '', created_by: null, created_at: '', updated_at: '' },
      activity: null,
      trackings: {
        7: { expense_item_id: 7, allocated: '120', transfer: '0', disbursed: '0', pending: '0', po: '0', remaining: '120' },
      },
    }
    recordDetail.value = detail
    // Step 2 needs an activity to pick, and createRecord must return record 42.
    activities.value = [{ activity_id: 100, code: 'AC-1', name_th: 'กิจกรรม', record_id: 42, record_status: 'draft' }]
    createRecord.mockResolvedValue({ id: 42, session_id: 1, activity_id: 100, status: 'draft', revision: 3, created_at: '', updated_at: '' })

    const pinia = createPinia()
    setActivePinia(pinia)
    wrapper = mount(DisbursementWizardPage, { global: { plugins: [pinia], stubs: { Select: true, Message: true } } })
    const wizard = useDisbursementWizard()
    wizard.setSession({ id: 1, organization_id: 1, fiscal_year: FISCAL_YEAR, record_month: MONTH, record_date: '', created_by: null, created_at: '', updated_at: '' })
    wizard.setRecord({ id: 42, session_id: 1, activity_id: 100, status: 'draft', revision: 3, created_at: '', updated_at: '' })
    await nextTick()
    // User clears the seeded values (draft now looks empty).
    wizard.setAmounts({})
    await nextTick()

    // Re-pick the same record through Step 2 — submitStep2 reseeds from the
    // cached detail even though the watcher will not fire twice on the same
    // object reference.
    wizard.previousStep() // Step 3 → Step 2
    await nextTick()
    wrapper.get<HTMLInputElement>('input[type="radio"][name="activity"]').setValue(true)
    await nextTick()
    const step2Next = wrapper.findAll('button').find((b) => b.text() === 'ถัดไป')
    await step2Next!.trigger('click')
    await nextTick()
    await nextTick()

    expect(wizard.amounts[7]?.allocated).toBe('120')
  })

  test('a failed latest-reload keeps the conflict alert and the draft (A3)', async () => {
    recordDetail.value = {
      record: { id: 42, session_id: 1, activity_id: 100, status: 'draft', revision: 3 },
      session: { id: 1, organization_id: 1, fiscal_year: FISCAL_YEAR, record_month: MONTH, record_date: '', created_by: null, created_at: '', updated_at: '' },
      activity: null,
      trackings: {},
    }
    saveRecord.mockRejectedValueOnce(new HttpError('ข้อมูลนี้ถูกแก้ไขโดยผู้ใช้อื่นแล้ว', 409))

    const pinia = createPinia()
    setActivePinia(pinia)
    wrapper = mount(DisbursementWizardPage, { global: { plugins: [pinia], stubs: { Select: true, Message: true } } })
    const wizard = useDisbursementWizard()
    wizard.setSession({ id: 1, organization_id: 1, fiscal_year: FISCAL_YEAR, record_month: MONTH, record_date: '', created_by: null, created_at: '', updated_at: '' })
    wizard.setRecord({ id: 42, session_id: 1, activity_id: 100, status: 'draft', revision: 3, created_at: '', updated_at: '' })
    await nextTick()
    wizard.setAmounts({ 7: { expense_item_id: 7, allocated: '1', transfer: '0', disbursed: '0', pending: '0', po: '0' } })
    wizard.goToStep(4)
    await nextTick()

    await wrapper.findAll('button').find((b) => b.text() === 'บันทึก')!.trigger('click')
    await nextTick()

    // First reload attempt fails.
    refetchRecord.mockResolvedValueOnce({ isError: true, data: undefined })
    await wrapper.findAll('button').find((b) => b.text() === 'โหลดข้อมูลล่าสุด')!.trigger('click')
    await nextTick()

    expect(wrapper.get('[role="alert"]').text()).toContain('โหลดข้อมูลล่าสุดไม่สำเร็จ')
    // Draft preserved for another attempt.
    expect(Object.keys(wizard.amounts)).toHaveLength(1)

    // Retry succeeds and reseeds from the loaded values.
    recordDetail.value = {
      record: { id: 42, session_id: 1, activity_id: 100, status: 'completed', revision: 4 },
      session: { id: 1, organization_id: 1, fiscal_year: FISCAL_YEAR, record_month: MONTH, record_date: '', created_by: null, created_at: '', updated_at: '' },
      activity: null,
      trackings: { 7: { expense_item_id: 7, allocated: '9', transfer: '0', disbursed: '0', pending: '0', po: '0', remaining: '9' } },
    }
    refetchRecord.mockResolvedValueOnce({ isError: false, data: recordDetail.value })
    await wrapper.findAll('button').find((b) => b.text() === 'โหลดข้อมูลล่าสุด')!.trigger('click')
    await nextTick()

    expect(wrapper.find('[role="alert"]').exists()).toBe(false)
    expect(wizard.amounts[7]?.allocated).toBe('9')
  })

  test('a failed save retries the mutation and keeps the draft (M7)', async () => {
    recordDetail.value = {
      record: { id: 42, session_id: 1, activity_id: 100, status: 'draft', revision: 3 },
      session: { id: 1, organization_id: 1, fiscal_year: FISCAL_YEAR, record_month: MONTH, record_date: '', created_by: null, created_at: '', updated_at: '' },
      activity: null,
      trackings: {},
    }
    saveRecord.mockRejectedValueOnce(new Error('network down'))

    const pinia = createPinia()
    setActivePinia(pinia)
    wrapper = mount(DisbursementWizardPage, { global: { plugins: [pinia], stubs: { Select: true, Message: true } } })
    const wizard = useDisbursementWizard()
    wizard.setSession({ id: 1, organization_id: 1, fiscal_year: FISCAL_YEAR, record_month: MONTH, record_date: '', created_by: null, created_at: '', updated_at: '' })
    wizard.setRecord({ id: 42, session_id: 1, activity_id: 100, status: 'draft', revision: 3, created_at: '', updated_at: '' })
    await nextTick()
    wizard.setAmounts({ 7: { expense_item_id: 7, allocated: '5', transfer: '0', disbursed: '0', pending: '0', po: '0' } })
    wizard.goToStep(4)
    await nextTick()

    await wrapper.findAll('button').find((b) => b.text() === 'บันทึก')!.trigger('click')
    await nextTick()

    // Retry button reruns the save mutation, not a page reload.
    saveRecord.mockResolvedValueOnce({ record: { id: 42 } })
    await wrapper.findAll('button').find((b) => b.text() === 'ลองอีกครั้ง')!.trigger('click')
    await nextTick()

    expect(saveRecord).toHaveBeenCalledTimes(2)
    expect(saveRecord).toHaveBeenLastCalledWith({
      id: 42,
      body: { revision: 3, items: [expect.objectContaining({ expense_item_id: 7, allocated: '5' })] },
    })
  })

  /** F7: a detail for another record must never seed or replace the active draft. */
  test('a detail for a different record is never seeded into the active draft', async () => {
    // Active record is 11; the cached detail belongs to record 12.
    recordDetail.value = {
      record: { id: 12, session_id: 1, activity_id: 100, status: 'draft', revision: 9 },
      session: { id: 1, organization_id: 1, fiscal_year: FISCAL_YEAR, record_month: MONTH, record_date: '', created_by: null, created_at: '', updated_at: '' },
      activity: null,
      trackings: { 7: { expense_item_id: 7, allocated: '777', transfer: '0', disbursed: '0', pending: '0', po: '0', remaining: '777' } },
    }
    activities.value = [{ activity_id: 100, code: 'AC-1', name_th: 'กิจกรรม', record_id: 11, record_status: 'draft' }]
    // Step 2 creates record 11 while the cached detail still describes 12.
    createRecord.mockResolvedValue({ id: 11, session_id: 1, activity_id: 100, status: 'draft', revision: 1, created_at: '', updated_at: '' })

    const pinia = createPinia()
    setActivePinia(pinia)
    wrapper = mount(DisbursementWizardPage, { global: { plugins: [pinia], stubs: { Select: true, Message: true } } })
    const wizard = useDisbursementWizard()
    wizard.setSession({ id: 1, organization_id: 1, fiscal_year: FISCAL_YEAR, record_month: MONTH, record_date: '', created_by: null, created_at: '', updated_at: '' })
    wizard.goToStep(2)
    await nextTick()
    wrapper.get<HTMLInputElement>('input[type="radio"][name="activity"]').setValue(true)
    await nextTick()
    await wrapper.findAll('button').find((b) => b.text() === 'ถัดไป')!.trigger('click')
    await nextTick()

    // The 12 detail must not have seeded 777 into the record-11 draft.
    expect(wizard.amounts[7]?.allocated ?? '0').toBe('0')
  })

  /** F6: a failed detail fetch exposes a retry on Step 3. */
  test('a failed detail fetch offers Record Retry on Step 3', async () => {
    recordFailed.value = true
    recordError.value = new Error('โหลดข้อมูลไม่สำเร็จ')

    const pinia = createPinia()
    setActivePinia(pinia)
    wrapper = mount(DisbursementWizardPage, { global: { plugins: [pinia], stubs: { Select: true, Message: true } } })
    const wizard = useDisbursementWizard()
    wizard.setSession({ id: 1, organization_id: 1, fiscal_year: FISCAL_YEAR, record_month: MONTH, record_date: '', created_by: null, created_at: '', updated_at: '' })
    wizard.setRecord({ id: 42, session_id: 1, activity_id: 100, status: 'draft', revision: 3, created_at: '', updated_at: '' })
    await nextTick()

    await wrapper.findAll('button').find((b) => b.text() === 'ลองอีกครั้ง')!.trigger('click')

    expect(refetchRecord).toHaveBeenCalledTimes(1)
  })
})
