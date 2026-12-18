// @vitest-environment happy-dom
import { describe, expect, test, vi } from 'vitest'
import { ref } from 'vue'
import { mount, flushPromises } from '@vue/test-utils'
import fs from 'node:fs'
import path from 'node:path'
import { fileURLToPath } from 'node:url'
import FiscalCodeReportPage from '../FiscalCodeReportPage.vue'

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
    useFiscalCodeReports: () => ({ sections: vueRef([]) }),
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
})

describe('Fiscal-code report access gate', () => {
  const srcDir = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..')
  const routesFile = fs.readFileSync(path.join(srcDir, 'router/index.ts'), 'utf8')
  const layout = fs.readFileSync(path.join(srcDir, 'layouts/AppLayout.vue'), 'utf8')

  test('route and menu link are gated by report.view', () => {
    expect(routesFile).toMatch(/path:\s*'fiscal-code-reports'[\s\S]*?permission:\s*'report\.view'/)
    const link = layout.match(/<RouterLink[^>]*to="\/fiscal-code-reports"[^>]*>/)?.[0] ?? ''
    expect(link).toContain('v-if="canViewReports"')
  })
})
