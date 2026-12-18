// @vitest-environment happy-dom
import { describe, expect, test, vi } from 'vitest'
import { ref } from 'vue'
import { mount, flushPromises } from '@vue/test-utils'
import FiscalCodeReportPage from '../FiscalCodeReportPage.vue'

const mockSections = ref<unknown[]>([])

vi.mock('@/queries/fiscalCodeReports', async () => {
  const { ref: vueRef } = await import('vue')
  return {
    useFiscalCodeReportYears: () => ({
      data: vueRef([
        { year: 2568, is_current: false },
        { year: 2569, is_current: true },
      ]),
      error: vueRef(null),
      retry: vi.fn(),
    }),
    useFiscalCodeReports: () => ({ sections: mockSections }),
  }
})

vi.mock('@/queries/useFiscalYears', () => ({
  useFiscalYearList: () => ({ data: { value: [] } }),
}))

describe('FiscalCodeReportPage year selector', () => {
  test('selects current year from report years and renders report queries', async () => {
    const wrapper = mount(FiscalCodeReportPage, {
      global: {
        stubs: {
          PageHeader: false,
          Select: { name: 'Select', props: ['modelValue', 'options'], template: '<div />' },
          DataTable: true,
          Column: true,
          QueryErrorState: true,
        },
      },
    })
    await flushPromises()

    const select = wrapper.findComponent({ name: 'Select' })
    expect(select.props('modelValue')).toBe(2569)
    expect((select.props('options') as { value: number }[]).map((option) => option.value)).toEqual([2569, 2568])
  })

  test('states the owner-confirmed scope line on the page', async () => {
    mockSections.value = []
    const wrapper = mount(FiscalCodeReportPage, {
      global: {
        stubs: {
          PageHeader: false,
          Select: { name: 'Select', props: ['modelValue', 'options'], template: '<div />' },
          DataTable: true,
          Column: true,
          QueryErrorState: true,
        },
      },
    })
    await flushPromises()

    expect(wrapper.text()).toContain(
      'ยอดจัดสรรแสดงเฉพาะหน่วยงานตามสิทธิ์ของผู้ใช้ (ผู้ดูแลระบบเห็นทุกหน่วยงาน) · จำนวนรหัสแสดงเป็นข้อมูลกลางทั้งระบบ',
    )
  })

  test('labels the allocation columns as allocated and net budget for the expense section', async () => {
    mockSections.value = [
      {
        title: 'รหัสตามประเภทรายจ่าย',
        scope: 'ขอบเขต',
        supportsYear: true,
        hasAllocation: true,
        dataKey: 'expense_type_id',
        rows: [],
        isLoading: false,
        error: null,
        retry: vi.fn(),
      },
    ]
    const wrapper = mount(FiscalCodeReportPage, {
      global: {
        stubs: {
          PageHeader: false,
          Select: { name: 'Select', props: ['modelValue', 'options'], template: '<div />' },
          DataTable: { name: 'DataTable', props: ['value'], template: '<div><slot /></div>' },
          Column: { name: 'Column', props: ['header'], template: '<div />' },
          QueryErrorState: true,
        },
      },
    })
    await flushPromises()

    const headers = wrapper
      .findAllComponents({ name: 'Column' })
      .map((column) => column.props('header'))
      .filter(Boolean)
    expect(headers).toContain('งบตาม พ.ร.บ. (บาท)')
    expect(headers).toContain('งบสุทธิ (บาท)')
  })
})
