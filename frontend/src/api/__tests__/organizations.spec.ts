// @vitest-environment node
import { beforeEach, describe, expect, test, vi } from 'vitest'
import { createPinia, setActivePinia } from 'pinia'
import { fetchOrganizations } from '../organizations'
import { UNIT_MENU_ORG_TYPES } from '@/queries/useOrganizations'

function stubFetch(): void {
  vi.stubGlobal(
    'fetch',
    vi.fn().mockResolvedValue({ status: 200, json: () => Promise.resolve({ success: true, data: [] }) }),
  )
}

function lastUrl(): string {
  const calls = vi.mocked(fetch).mock.calls
  return String(calls[calls.length - 1]?.[0])
}

describe('fetchOrganizations', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
    vi.unstubAllGlobals()
    stubFetch()
  })

  test('sends org_types so the หน่วยงาน menu only asks for กระทรวง and กรม', async () => {
    await fetchOrganizations(1, 25, UNIT_MENU_ORG_TYPES)
    expect(lastUrl()).toBe('/api/v1/organizations?page=1&per_page=25&org_types=ministry,department')
  })

  test('omits org_types when no filter is given', async () => {
    await fetchOrganizations()
    expect(lastUrl()).toBe('/api/v1/organizations?page=1&per_page=100')
  })
})
