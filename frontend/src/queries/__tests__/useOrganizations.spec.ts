import { describe, expect, test } from 'vitest'
import { filterActiveOrganizations } from '../useOrganizations'

describe('filterActiveOrganizations', () => {
  test('excludes inactive organizations (0, false, "0") and keeps active/null', () => {
    const rows = [
      { id: 3, code: 'DV-5bc1', is_active: 0 },
      { id: 4, code: 'SC-ff2b', is_active: false },
      { id: 5, code: 'OLD', is_active: '0' as unknown as number },
      { id: 19, code: 'OPS-HR', is_active: 1 },
      { id: 171, code: 'OPS-HR-PERSONNEL', is_active: null },
    ]

    expect(filterActiveOrganizations(rows).map((r) => r.code)).toEqual(['OPS-HR', 'OPS-HR-PERSONNEL'])
  })
})
