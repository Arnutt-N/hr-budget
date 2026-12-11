import { QueryClient } from '@tanstack/vue-query'
import { describe, expect, test, vi } from 'vitest'
import { invalidateAfterRequestAction } from '../useBudgetRequests'

describe('invalidateAfterRequestAction', () => {
  test('refreshes the list, notifications, and the approval-chain panel', () => {
    const qc = new QueryClient()
    const spy = vi.spyOn(qc, 'invalidateQueries')

    invalidateAfterRequestAction(qc, 42)

    expect(spy.mock.calls.map(([filters]) => {
      const f = typeof filters === 'function' ? filters() : filters
      return (f as { queryKey?: unknown })?.queryKey
    })).toEqual([
      ['budget-requests'],
      ['notifications'],
      ['requests', 42, 'approval'],
      ['analytics'],
    ])
  })
})
