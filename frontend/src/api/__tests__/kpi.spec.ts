// @vitest-environment node
import { beforeEach, describe, expect, test, vi } from 'vitest'
import { createPinia, setActivePinia } from 'pinia'
import {
  buildOwnerPayload,
  createKpiActual,
  createKpiTarget,
  fetchKpiDashboard,
  fetchKpiTargets,
  updateKpiTarget,
  verifyKpiActual,
} from '../kpi'
import type { KpiTargetPayload } from '@/types/kpi'

function stubFetch(status = 200, body: unknown = { success: true, data: [] }): void {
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

const TARGET_PAYLOAD: KpiTargetPayload = {
  kpi_definition_id: 4,
  fiscal_year: 2569,
  target_value: '100',
  period_type: 'quarterly',
  period_value: 1,
  threshold_warning: '60',
  threshold_critical: '40',
  plan_id: 12,
  notes: 'หมายเหตุ',
  is_active: true,
  organization_ids: [
    { organization_id: 3, ownership_role: 'lead', sub_target_value: '95', sub_target_note: null },
    { organization_id: 5, ownership_role: 'co_owner', sub_target_value: null, sub_target_note: 'ร่วม' },
  ],
}

describe('KPI API request shapes', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
    vi.unstubAllGlobals()
    stubFetch()
  })

  test('sends filters to the targets endpoint', async () => {
    await fetchKpiTargets({ fiscalYear: 2569, kpiDefinitionId: 4, orgId: 7 })
    const [url, init] = lastCall()
    expect(url).toBe('/api/v1/kpi/targets?fiscal_year=2569&kpi_definition_id=4&org_id=7')
    expect(init.method ?? 'GET').toBe('GET')
  })

  test('posts the full target payload with owner rows', async () => {
    await createKpiTarget(TARGET_PAYLOAD)
    const [url, init] = lastCall()
    expect(url).toBe('/api/v1/kpi/targets')
    expect(init.method).toBe('POST')
    const headers = new Headers(init.headers)
    expect(headers.get('Content-Type')).toBe('application/json')
    expect(headers.get('X-Requested-With')).toBe('XMLHttpRequest')
    expect(JSON.parse(String(init.body))).toEqual(TARGET_PAYLOAD)
  })

  test('puts the target payload to the id endpoint', async () => {
    await updateKpiTarget(9, TARGET_PAYLOAD)
    const [url, init] = lastCall()
    expect(url).toBe('/api/v1/kpi/targets/9')
    expect(init.method).toBe('PUT')
    expect(JSON.parse(String(init.body))).toEqual(TARGET_PAYLOAD)
  })

  test('posts an actual record', async () => {
    await createKpiActual({
      kpi_target_id: 9,
      actual_value: '120',
      recorded_date: '2026-12-31',
      remarks: 'ผลไตรมาส 1',
      source_reference: 'รายงาน ก.',
    })
    const [url, init] = lastCall()
    expect(url).toBe('/api/v1/kpi/actuals')
    expect(init.method).toBe('POST')
    expect(JSON.parse(String(init.body))).toEqual({
      kpi_target_id: 9,
      actual_value: '120',
      recorded_date: '2026-12-31',
      remarks: 'ผลไตรมาส 1',
      source_reference: 'รายงาน ก.',
    })
  })

  test('puts the verify payload to the verify endpoint', async () => {
    await verifyKpiActual(31, { verified: true, verification_notes: 'ตรวจแล้ว' })
    const [url, init] = lastCall()
    expect(url).toBe('/api/v1/kpi/actuals/31/verify')
    expect(init.method).toBe('PUT')
    expect(JSON.parse(String(init.body))).toEqual({
      verified: true,
      verification_notes: 'ตรวจแล้ว',
    })
  })
})

describe('buildOwnerPayload', () => {
  test('trims drafts and maps blanks to null', () => {
    expect(
      buildOwnerPayload([
        {
          organization_id: 3,
          ownership_role: 'lead',
          sub_target_value: ' 95 ',
          sub_target_note: '  ',
        },
        {
          organization_id: 5,
          ownership_role: 'co_owner',
          sub_target_value: '',
          sub_target_note: 'ร่วมรับผิดชอบ',
        },
      ]),
    ).toEqual([
      { organization_id: 3, ownership_role: 'lead', sub_target_value: '95', sub_target_note: null },
      {
        organization_id: 5,
        ownership_role: 'co_owner',
        sub_target_value: null,
        sub_target_note: 'ร่วมรับผิดชอบ',
      },
    ])
  })
})

describe('KPI dashboard normalization', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
    vi.unstubAllGlobals()
  })

  test('coerces DECIMAL strings and keeps the summary buckets', async () => {
    stubFetch(200, {
      success: true,
      data: {
        fiscal_year: 2569,
        scope: 'subtree',
        kpi_level: 'agency_goal',
        quarter: null,
        org_id: null,
        data_source: 'snapshot',
        as_of_date: '2026-09-30',
        summary: { on_track: 1, warning: 1, critical: 0, pending: 0, exceeded: 0 },
        rows: [
          {
            id: 9,
            kpi_definition_id: 4,
            target_value: '100.00',
            threshold_warning: '60.00',
            threshold_critical: null,
            owners: [
              {
                kpi_target_id: 9,
                organization_id: 3,
                org_name: 'กอง ก.',
                ownership_role: 'lead',
                sub_target_value: '95.00',
                sub_target_note: null,
              },
            ],
            latest_actual: {
              id: 31,
              kpi_target_id: 9,
              actual_value: '75.50',
              achievement_rate: '75.50',
              variance: '-24.50',
              status: 'warning',
            },
            achievement_rate: '75.50',
            variance: '-24.50',
            status: 'warning',
            budget_execution_pct: null,
          },
        ],
      },
    })

    const res = await fetchKpiDashboard({ fiscalYear: 2569, kpiLevel: 'agency_goal' })
    const row = res.data?.rows[0]
    expect(lastCall()[0]).toBe('/api/v1/kpi/dashboard?fiscal_year=2569&kpi_level=agency_goal')
    expect(row?.target_value).toBe(100)
    expect(row?.threshold_warning).toBe(60)
    expect(row?.threshold_critical).toBeNull()
    expect(row?.latest_actual?.actual_value).toBe(75.5)
    expect(row?.achievement_rate).toBe(75.5)
    expect(row?.variance).toBe(-24.5)
    expect(row?.budget_execution_pct).toBeNull()
    expect(row?.owners[0]?.org_name).toBe('กอง ก.')
    expect(row?.owners[0]?.sub_target_value).toBe(95)
    expect(res.data?.summary).toEqual({ on_track: 1, warning: 1, critical: 0, pending: 0, exceeded: 0 })
  })
})
