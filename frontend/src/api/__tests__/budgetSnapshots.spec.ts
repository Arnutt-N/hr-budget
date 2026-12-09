// @vitest-environment node
import { beforeEach, describe, expect, test, vi } from 'vitest'
import { createPinia, setActivePinia } from 'pinia'
import { fetchLatestSnapshot, fetchSnapshotDates, importSnapshots } from '../budgetSnapshots'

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

describe('budget snapshot API request shapes', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
    vi.unstubAllGlobals()
    stubFetch()
  })

  test('sends the fiscal year to the dates endpoint', async () => {
    await fetchSnapshotDates(2569)
    const [url, init] = lastCall()
    expect(url).toBe('/api/v1/budget-snapshots/dates?fiscal_year=2569')
    expect(init.method ?? 'GET').toBe('GET')
    expect(new Headers(init.headers).get('X-Requested-With')).toBe('XMLHttpRequest')
  })

  test('adds as_of_date to the latest endpoint when supplied', async () => {
    await fetchLatestSnapshot(2568, '2025-09-30')
    expect(lastCall()[0]).toBe(
      '/api/v1/budget-snapshots/latest?fiscal_year=2568&as_of_date=2025-09-30',
    )
  })

  test('omits as_of_date from the latest endpoint when not supplied', async () => {
    await fetchLatestSnapshot(2568)
    expect(lastCall()[0]).toBe('/api/v1/budget-snapshots/latest?fiscal_year=2568')
  })

  test('posts the import body as JSON with the CSRF header', async () => {
    const rows = [
      {
        organization_id: 7,
        fiscal_year: 2568,
        snapshot_scope: 'org_total',
        snapshot_date: '2025-09-30',
        allocated_pba: '246684200.00',
        transfer: '-2905649.94',
        disbursed: '247771011.08',
      },
    ]

    await importSnapshots({ rows, dry_run: true })

    const [url, init] = lastCall()
    expect(url).toBe('/api/v1/budget-snapshots/import')
    expect(init.method).toBe('POST')
    const headers = new Headers(init.headers)
    expect(headers.get('Content-Type')).toBe('application/json')
    expect(headers.get('X-Requested-With')).toBe('XMLHttpRequest')
    expect(JSON.parse(String(init.body))).toEqual({ rows, dry_run: true })
  })
})
