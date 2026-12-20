// @vitest-environment happy-dom
import { describe, expect, test, vi } from 'vitest'
import { mount } from '@vue/test-utils'
import { ref } from 'vue'

const { permissionsRef, fetchTargetMock, targetsRef } = vi.hoisted(() => ({
  permissionsRef: { value: null as unknown },
  fetchTargetMock: vi.fn(),
  targetsRef: { value: [] as Record<string, unknown>[] },
}))

vi.mock('@/queries/usePermissions', () => ({
  useMyPermissions: () => ({ data: ref(permissionsRef.value) }),
}))

vi.mock('@/queries/useFiscalYears', () => ({
  useSelectedFiscalYearReady: () => ({ selected: ref(2569), ready: ref(true), year: ref(2569) }),
  useFiscalYearOptions: () => ref([{ label: '2569', value: 2569 }]),
}))

vi.mock('@/queries/useOrganizations', () => ({
  useOrganizationList: () => ({ data: ref([{ id: 7, name_th: 'กองทดสอบ' }]) }),
}))

vi.mock('@/queries/useKpi', () => ({
  useKpiSources: () => ({ data: ref([{ id: 1, code: 'OPS_PLAN', name_th: 'แผน สป.ยธ.' }]) }),
  useKpiDefinitions: () => ({
    data: ref([
      {
        id: 10, kpi_source_id: 1, code: 'K1', name_th: 'ตัวชี้วัดทดสอบ', name_en: null,
        description: null, metric_type: 'percentage', calculation_method: null, unit: '%',
        has_target: 1, target_type: 'fixed', display_format: '0.00', color_good: null,
        color_warning: null, color_bad: null, icon: null, fiscal_year: 2569, sort_order: 0,
        is_active: 1, kpi_level: 'activity', indicator_category: 'quantity',
        service_goal_text: null, source_code: 'OPS_PLAN', source_name: 'แผน สป.ยธ.',
      },
    ]),
    isLoading: ref(false), isError: ref(false), error: ref(null), refetch: vi.fn(),
  }),
  useKpiTargets: () => ({
    data: ref(targetsRef.value),
    isLoading: ref(false), isError: ref(false), error: ref(null), refetch: vi.fn(),
  }),
  useCreateKpiDefinition: () => ({ mutateAsync: vi.fn(), isPending: ref(false) }),
  useUpdateKpiDefinition: () => ({ mutateAsync: vi.fn(), isPending: ref(false) }),
  useDeleteKpiDefinition: () => ({ mutateAsync: vi.fn(), isPending: ref(false) }),
  useCreateKpiTarget: () => ({ mutateAsync: vi.fn(), isPending: ref(false) }),
  useUpdateKpiTarget: () => ({ mutateAsync: vi.fn(), isPending: ref(false) }),
  useDeleteKpiTarget: () => ({ mutateAsync: vi.fn(), isPending: ref(false) }),
}))

vi.mock('@/api/kpi', async (importOriginal) => {
  const original = await importOriginal<typeof import('@/api/kpi')>()
  return { ...original, fetchKpiTarget: fetchTargetMock }
})

vi.mock('primevue/useconfirm', () => ({ useConfirm: () => ({ require: vi.fn() }) }))

import KpiManagePage from '../KpiManagePage.vue'

const stubs = {
  PageHeader: true,
  FormField: { props: ['label'], template: '<div><slot /></div>' },
  QueryErrorState: true,
  ListEmptyState: { props: ['message'], template: '<div>{{ message }}</div>' },
  Button: {
    props: ['label', 'disabled', 'loading'],
    emits: ['click'],
    template: '<button type="button" :disabled="disabled || loading" @click="$emit(\'click\')">{{ label }}<slot /></button>',
  },
  DataTable: { props: ['value'], template: '<div><slot /></div>' },
  Column: { template: '<div><slot name="body" :data="{}" /></div>' },
  Dialog: {
    props: ['visible', 'header'],
    template: '<div v-if="visible"><h2>{{ header }}</h2><slot /><slot name="footer" /></div>',
  },
  InputNumber: { template: '<input />' },
  InputText: { template: '<input />' },
  Message: { template: '<div><slot /></div>' },
  MultiSelect: { template: '<div />' },
  Select: { template: '<div />' },
  Tabs: { template: '<div><slot /></div>' },
  TabList: { template: '<div><slot /></div>' },
  Tab: { template: '<div><slot /></div>' },
  TabPanels: { template: '<div><slot /></div>' },
  TabPanel: { template: '<div><slot /></div>' },
  Textarea: { template: '<textarea />' },
}

function mountPage() {
  return mount(KpiManagePage, { global: { stubs } })
}

describe('KpiManagePage', () => {
  test('denies the page without kpi.manage', () => {
    permissionsRef.value = { is_super_admin: false, permissions: ['kpi.view'] }
    const wrapper = mountPage()
    expect(wrapper.text()).toContain('ไม่มีสิทธิ์จัดการตัวชี้วัด')
  })

  test('opens the create dialog for a manager', async () => {
    permissionsRef.value = { is_super_admin: false, has_all_orgs: true, permissions: ['kpi.manage'] }
    const wrapper = mountPage()

    const addButton = wrapper.findAll('button').find((button) => button.text().includes('เพิ่มนิยาม'))
    expect(addButton).toBeDefined()
    await addButton!.trigger('click')

    expect(wrapper.text()).toContain('เพิ่มนิยามตัวชี้วัด')
  })

  test('opens the create-target dialog from the targets tab', async () => {
    permissionsRef.value = { is_super_admin: true, permissions: [] }
    const wrapper = mountPage()

    const addButton = wrapper.findAll('button').find((button) => button.text().includes('เพิ่มเป้าหมาย'))
    expect(addButton).toBeDefined()
    await addButton!.trigger('click')

    expect(wrapper.text()).toContain('เพิ่มเป้าหมาย KPI')
  })
})
