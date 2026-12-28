import { beforeEach, describe, expect, test, vi } from 'vitest'
import { createPinia, setActivePinia } from 'pinia'
import {
  createCommitment,
  createQuarterlyPlan,
  deleteCommitment,
  deleteQuarterlyPlan,
  fetchCommitment,
  fetchCommitmentSummary,
  fetchCommitments,
  fetchMtefByAgency,
  fetchMtefSummary,
  fetchNonBudgetaryFunds,
  fetchQuarterlyPlans,
  fetchQuarterlyVsActual,
  fetchStrategicLinks,
  updateCommitment,
  updateQuarterlyPlan,
} from '../budgetDocuments'

/** Stubs global fetch and returns a success envelope (mirrors analytics.spec). */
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

function lastBody(): Record<string, unknown> {
  return JSON.parse(String(lastCall()[1].body)) as Record<string, unknown>
}

describe('budget document api request shapes', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
    vi.unstubAllGlobals()
    stubFetch(200, { success: true, data: [] })
  })

  test('fetchQuarterlyPlans GETs with fiscal_year, org_id and plan_id', async () => {
    await fetchQuarterlyPlans({ fiscal_year: 2569, org_id: 7, plan_id: 3 })
    expect(lastCall()[0]).toBe('/api/v1/quarterly-plans?fiscal_year=2569&org_id=7&plan_id=3')
    expect(lastCall()[1].method ?? 'GET').toBe('GET')
  })

  test('fetchQuarterlyPlans omits null filters', async () => {
    await fetchQuarterlyPlans({ fiscal_year: 2569 })
    expect(lastCall()[0]).toBe('/api/v1/quarterly-plans?fiscal_year=2569')
  })

  test('createQuarterlyPlan POSTs the DTO body', async () => {
    await createQuarterlyPlan({
      fiscal_year: 2569,
      organization_id: 7,
      plan_id: 3,
      q1_amount: 100,
      q2_amount: 200,
      q3_amount: 300,
      q4_amount: 400,
      source_doc_ref: 'DOC-1',
    })
    const [url, init] = lastCall()
    expect(url).toBe('/api/v1/quarterly-plans')
    expect(init.method).toBe('POST')
    expect(lastBody()).toMatchObject({
      fiscal_year: 2569,
      organization_id: 7,
      plan_id: 3,
      q1_amount: 100,
      q2_amount: 200,
      q3_amount: 300,
      q4_amount: 400,
      source_doc_ref: 'DOC-1',
    })
  })

  test('updateQuarterlyPlan PUTs to the row id', async () => {
    await updateQuarterlyPlan(5, {
      fiscal_year: 2569,
      organization_id: 7,
      plan_id: 3,
      q1_amount: 1,
      q2_amount: 2,
      q3_amount: 3,
      q4_amount: 4,
    })
    const [url, init] = lastCall()
    expect(url).toBe('/api/v1/quarterly-plans/5')
    expect(init.method).toBe('PUT')
  })

  test('deleteQuarterlyPlan DELETEs the row id', async () => {
    await deleteQuarterlyPlan(5)
    const [url, init] = lastCall()
    expect(url).toBe('/api/v1/quarterly-plans/5')
    expect(init.method).toBe('DELETE')
  })

  test('fetchQuarterlyVsActual GETs with fiscal_year and org_id', async () => {
    stubFetch(200, { success: true, data: { quarters: [], totals: {} } })
    await fetchQuarterlyVsActual(2569, 7)
    expect(lastCall()[0]).toBe('/api/v1/quarterly-plans/vs-actual?fiscal_year=2569&org_id=7')
  })

  test('fetchQuarterlyVsActual omits a null org_id', async () => {
    stubFetch(200, { success: true, data: { quarters: [], totals: {} } })
    await fetchQuarterlyVsActual(2569)
    expect(lastCall()[0]).toBe('/api/v1/quarterly-plans/vs-actual?fiscal_year=2569')
  })

  test('fetchCommitments GETs with every filter', async () => {
    await fetchCommitments({
      fiscal_year: 2569,
      org_id: 7,
      status: 'waitlist',
      budget_source: 'non_budgetary',
      province_id: 10,
    })
    expect(lastCall()[0]).toBe(
      '/api/v1/commitments?fiscal_year=2569&org_id=7&status=waitlist&budget_source=non_budgetary&province_id=10',
    )
  })

  test('fetchCommitments omits null filters', async () => {
    await fetchCommitments({ fiscal_year: 2569, status: null, budget_source: null })
    expect(lastCall()[0]).toBe('/api/v1/commitments?fiscal_year=2569')
  })

  test('fetchCommitment GETs the detail row', async () => {
    stubFetch(200, { success: true, data: { id: 5, schedules: [] } })
    await fetchCommitment(5)
    expect(lastCall()[0]).toBe('/api/v1/commitments/5')
  })

  test('createCommitment POSTs the parent and schedule rows', async () => {
    await createCommitment({
      fiscal_year: 2569,
      organization_id: 7,
      item_name: 'ก่อสร้างอาคาร',
      commitment_status: 'ongoing',
      budget_source: 'budgetary',
      total_ceiling: 1000,
      schedules: [
        { schedule_fiscal_year: 2569, schedule_type: 'current_fy', amount: 400 },
        { schedule_fiscal_year: 2570, schedule_type: 'future_committed', amount: 600 },
      ],
    })
    expect(lastCall()[0]).toBe('/api/v1/commitments')
    expect(lastCall()[1].method).toBe('POST')
    expect(lastBody()).toMatchObject({
      item_name: 'ก่อสร้างอาคาร',
      total_ceiling: 1000,
      schedules: [
        { schedule_fiscal_year: 2569, schedule_type: 'current_fy', amount: 400 },
        { schedule_fiscal_year: 2570, schedule_type: 'future_committed', amount: 600 },
      ],
    })
  })

  test('updateCommitment PUTs to the row id', async () => {
    await updateCommitment(5, {
      fiscal_year: 2569,
      organization_id: 7,
      item_name: 'ปรับปรุง',
      commitment_status: 'new',
      budget_source: 'budgetary',
      total_ceiling: 10,
      schedules: [],
    })
    expect(lastCall()[0]).toBe('/api/v1/commitments/5')
    expect(lastCall()[1].method).toBe('PUT')
  })

  test('deleteCommitment DELETEs the row id', async () => {
    await deleteCommitment(5)
    expect(lastCall()[0]).toBe('/api/v1/commitments/5')
    expect(lastCall()[1].method).toBe('DELETE')
  })

  test('fetchCommitmentSummary GETs the fiscal_year summary', async () => {
    stubFetch(200, { success: true, data: { rows: [] } })
    await fetchCommitmentSummary(2569, 7)
    expect(lastCall()[0]).toBe('/api/v1/commitments/summary?fiscal_year=2569&org_id=7')
  })

  test('fetchMtefSummary uses base_fiscal_year', async () => {
    stubFetch(200, { success: true, data: { rows: [] } })
    await fetchMtefSummary(2569, 7)
    expect(lastCall()[0]).toBe('/api/v1/mtef/summary?base_fiscal_year=2569&org_id=7')
  })

  test('fetchMtefByAgency uses base_fiscal_year only', async () => {
    stubFetch(200, { success: true, data: { rows: [] } })
    await fetchMtefByAgency(2569)
    expect(lastCall()[0]).toBe('/api/v1/mtef/by-agency?base_fiscal_year=2569')
  })

  test('fetchNonBudgetaryFunds uses base_fiscal_year and org_id', async () => {
    stubFetch(200, { success: true, data: { rows: [] } })
    await fetchNonBudgetaryFunds(2569, 7)
    expect(lastCall()[0]).toBe('/api/v1/non-budgetary-funds?base_fiscal_year=2569&org_id=7')
  })

  test('fetchStrategicLinks GETs with fiscal_year and org_id', async () => {
    stubFetch(200, { success: true, data: { nodes: [], links: [] } })
    await fetchStrategicLinks(2569, 7)
    expect(lastCall()[0]).toBe('/api/v1/strategic-links?fiscal_year=2569&org_id=7')
  })

  test('maps DECIMAL strings to numbers at the boundary', async () => {
    stubFetch(200, {
      success: true,
      data: [
        {
          id: 1,
          fiscal_year: '2569',
          organization_id: '7',
          plan_id: '3',
          q1_amount: '100.50',
          q2_amount: '0.00',
          q3_amount: '0.00',
          q4_amount: '0.00',
          total_amount: '100.50',
          org_name: 'กองทดสอบ',
          plan_name: null,
        },
      ],
    })
    const res = await fetchQuarterlyPlans({ fiscal_year: 2569 })
    expect(res.data?.[0].q1_amount).toBe(100.5)
    expect(res.data?.[0].total_amount).toBe(100.5)
    expect(res.data?.[0].organization_id).toBe(7)
  })

  test('serializes org_ids and exact_orgs across Group 2 endpoints', async () => {
    await fetchQuarterlyPlans({ fiscal_year: 2570, org_ids: [11, 12], exact_orgs: true })
    expect(lastCall()[0]).toBe('/api/v1/quarterly-plans?fiscal_year=2570&org_ids=11%2C12&exact_orgs=1')

    await fetchCommitments({ fiscal_year: 2570, org_ids: [11, 12], exact_orgs: true })
    expect(lastCall()[0]).toBe('/api/v1/commitments?fiscal_year=2570&org_ids=11%2C12&exact_orgs=1')

    stubFetch(200, { success: true, data: { rows: [] } })
    await fetchCommitmentSummary(2570, [11, 12], true)
    expect(lastCall()[0]).toBe('/api/v1/commitments/summary?fiscal_year=2570&org_ids=11%2C12&exact_orgs=1')

    await fetchMtefSummary(2570, [11, 12], true)
    expect(lastCall()[0]).toBe('/api/v1/mtef/summary?base_fiscal_year=2570&org_ids=11%2C12&exact_orgs=1')

    await fetchMtefByAgency(2570, [11, 12], true)
    expect(lastCall()[0]).toBe('/api/v1/mtef/by-agency?base_fiscal_year=2570&org_ids=11%2C12&exact_orgs=1')

    await fetchNonBudgetaryFunds(2570, [11, 12], true)
    expect(lastCall()[0]).toBe('/api/v1/non-budgetary-funds?base_fiscal_year=2570&org_ids=11%2C12&exact_orgs=1')

    stubFetch(200, { success: true, data: { nodes: [], links: [] } })
    await fetchStrategicLinks(2570, [11, 12], true)
    expect(lastCall()[0]).toBe('/api/v1/strategic-links?fiscal_year=2570&org_ids=11%2C12&exact_orgs=1')
  })
})
