// @vitest-environment node
import { beforeEach, describe, expect, test, vi } from 'vitest'
import { createPinia, setActivePinia } from 'pinia'
import {
  fetchPlanVsActualHierarchy,
  fetchPlanVsActualSummary,
  planVsActualExportUrl,
} from '../planVsActual'

function stubFetch(status = 200, body: unknown = { success: true, data: {} }): void {
  vi.stubGlobal(
    'fetch',
    vi.fn().mockResolvedValue({
      status,
      json: () => Promise.resolve(body),
    }),
  )
}

function lastCall(): [string, RequestInit] {
  const calls = vi.mocked(fetch).mock.calls
  return calls[calls.length - 1] as unknown as [string, RequestInit]
}

describe('plan-vs-actual API request shapes', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
    vi.unstubAllGlobals()
    stubFetch()
  })

  test('sends only fiscal_year when no filters are set', async () => {
    await fetchPlanVsActualSummary({ fiscal_year: 2569 })
    const [url, init] = lastCall()
    expect(url).toBe('/api/v1/plan-vs-actual/summary?fiscal_year=2569')
    expect(init.method ?? 'GET').toBe('GET')
    expect(new Headers(init.headers).get('X-Requested-With')).toBe('XMLHttpRequest')
  })

  test('includes org_id and as_of_date when supplied', async () => {
    await fetchPlanVsActualSummary({
      fiscal_year: 2569,
      org_id: 7,
      as_of_date: '2026-09-30',
    })
    expect(lastCall()[0]).toBe(
      '/api/v1/plan-vs-actual/summary?fiscal_year=2569&org_id=7&as_of_date=2026-09-30',
    )
  })

  test('hits the hierarchy endpoint with plan_id when supplied', async () => {
    await fetchPlanVsActualHierarchy({ fiscal_year: 2569, plan_id: 12 })
    expect(lastCall()[0]).toBe('/api/v1/plan-vs-actual/hierarchy?fiscal_year=2569&plan_id=12')
  })

  test('builds the export URL from the same filters', () => {
    expect(
      planVsActualExportUrl({ fiscal_year: 2569, org_id: 7, as_of_date: '2026-09-30' }),
    ).toBe('/api/v1/plan-vs-actual/export?fiscal_year=2569&org_id=7&as_of_date=2026-09-30')
  })

  test('serializes org_ids and exact_orgs when multiple orgs are selected', async () => {
    await fetchPlanVsActualSummary({
      fiscal_year: 2570,
      org_ids: [11, 12],
      exact_orgs: true,
    })
    expect(lastCall()[0]).toBe(
      '/api/v1/plan-vs-actual/summary?fiscal_year=2570&org_ids=11%2C12&exact_orgs=1',
    )
    expect(
      planVsActualExportUrl({
        fiscal_year: 2570,
        org_ids: [11, 12],
        exact_orgs: true,
      }),
    ).toBe('/api/v1/plan-vs-actual/export?fiscal_year=2570&org_ids=11%2C12&exact_orgs=1')
  })
})
