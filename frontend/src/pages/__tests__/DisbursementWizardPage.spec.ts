// @vitest-environment happy-dom
import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest'
import { computed, nextTick, ref } from 'vue'
import { mount } from '@vue/test-utils'
import { createPinia } from 'pinia'
import DisbursementWizardPage from '../DisbursementWizardPage.vue'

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
vi.mock('@/queries/useDisbursements', () => ({
  useCreateSession: () => ({ mutateAsync: createSession, isPending: creatingSession }),
  useCreateRecord: () => ({ mutateAsync: vi.fn(), isPending: ref(false) }),
  useSaveRecord: () => ({ mutateAsync: vi.fn(), isPending: ref(false) }),
  useSessionActivities: () => ({ data: ref([]), isLoading: ref(false) }),
  useDisbursementRecord: () => ({ data: ref(undefined), isLoading: ref(false), isError: ref(false), error: ref(null) }),
  useExpenseStructure: () => ({ data: ref([]) }),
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
})
