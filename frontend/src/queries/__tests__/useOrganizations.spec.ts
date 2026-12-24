import { describe, expect, test, vi } from 'vitest'
import { updateOrganization } from '@/api/organizations'
import {
  filterActiveOrganizations,
  useAllOrganizations,
  useOrganizationList,
  useReorderOrganizations,
} from '../useOrganizations'

const invalidate = vi.fn()

vi.mock('@tanstack/vue-query', async (importOriginal) => ({
  ...(await importOriginal<typeof import('@tanstack/vue-query')>()),
  useQuery: (options: unknown) => options,
  useMutation: (options: unknown) => options,
  useQueryClient: () => ({ invalidateQueries: invalidate }),
}))

vi.mock('@/api/organizations', () => ({
  updateOrganization: vi.fn(async () => ({ success: true })),
  fetchOrganizations: vi.fn(async () => ({
    success: true,
    data: [
      { id: 1, code: 'OPEN', is_active: 1 },
      { id: 2, code: 'CLOSED', is_active: 0 },
    ],
    meta: { total: 2, total_pages: 1 },
  })),
}))

interface CapturedQuery {
  queryKey: readonly unknown[]
  queryFn: () => Promise<Array<{ code: string }>>
}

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

describe('organization list queries', () => {
  test('useAllOrganizations keeps closed rows under its own key', async () => {
    const query = useAllOrganizations() as unknown as CapturedQuery

    expect(query.queryKey).toEqual(['organizations', 'all'])
    expect((await query.queryFn()).map((r) => r.code)).toEqual(['OPEN', 'CLOSED'])
  })

  test('useOrganizationList still offers open rows only', async () => {
    const query = useOrganizationList() as unknown as CapturedQuery

    expect((await query.queryFn()).map((r) => r.code)).toEqual(['OPEN'])
  })
})

describe('useReorderOrganizations', () => {
  interface CapturedMutation {
    mutationFn: (updates: Array<{ id: number; sort_order: number }>) => Promise<void>
    onSettled: () => void
  }
  const updates = [
    { id: 11, sort_order: 1 },
    { id: 10, sort_order: 2 },
  ]

  test('writes every sibling, then refreshes the views once', async () => {
    const mutation = useReorderOrganizations() as unknown as CapturedMutation

    await mutation.mutationFn(updates)
    expect(vi.mocked(updateOrganization).mock.calls).toEqual([
      [11, { sort_order: 1 }],
      [10, { sort_order: 2 }],
    ])
    expect(invalidate).not.toHaveBeenCalled()

    mutation.onSettled()
    expect(invalidate.mock.calls.map((call) => call[0].queryKey[0])).toEqual([
      'organizations',
      'dashboard',
      'budget-execution',
      'analytics',
    ])
  })

  test('rejects when one write is refused', async () => {
    vi.mocked(updateOrganization).mockResolvedValueOnce({ success: false, error: 'ไม่อนุญาต' } as never)
    const mutation = useReorderOrganizations() as unknown as CapturedMutation

    await expect(mutation.mutationFn(updates)).rejects.toThrow('ไม่อนุญาต')
  })
})
