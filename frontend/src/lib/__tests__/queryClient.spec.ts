import { describe, expect, test, vi, beforeEach } from 'vitest'
import { createPinia, setActivePinia } from 'pinia'
import { apiFetch, HttpError, requireData } from '@/composables/useApi'
import { shouldRetryQuery } from '../queryClient'

vi.mock('@/router', () => ({
  default: {
    currentRoute: { value: { fullPath: '/dashboard', matched: [] } },
    replace: vi.fn(),
  },
}))

describe('queryClient retry policy', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
    vi.unstubAllGlobals()
  })

  test('does not retry on HTTP 401, 403, or 404', () => {
    expect(shouldRetryQuery(0, new HttpError('Unauthorized', 401))).toBe(false)
    expect(shouldRetryQuery(0, new HttpError('Forbidden', 403))).toBe(false)
    expect(shouldRetryQuery(0, new HttpError('Not found', 404))).toBe(false)
  })

  test('retries once on 5xx or network errors', () => {
    expect(shouldRetryQuery(0, new HttpError('Server error', 500))).toBe(true)
    expect(shouldRetryQuery(1, new HttpError('Server error', 500))).toBe(false)
    expect(shouldRetryQuery(0, new Error('Network error'))).toBe(true)
    expect(shouldRetryQuery(1, new Error('Network error'))).toBe(false)
  })

  test('apiFetch + requireData preserves HTTP status for retry decision', async () => {
    vi.stubGlobal(
      'fetch',
      vi.fn().mockResolvedValue({
        status: 403,
        json: () => Promise.resolve({ success: false, error: 'ไม่มีสิทธิ์' }),
      }),
    )

    const res = await apiFetch('/users')
    let caught: unknown = null
    try {
      requireData(res, 'โหลดไม่สำเร็จ')
    } catch (e) {
      caught = e
    }

    expect(caught).toBeInstanceOf(HttpError)
    expect((caught as HttpError).status).toBe(403)
    expect(shouldRetryQuery(0, caught)).toBe(false)
  })
})
