import { QueryClient } from '@tanstack/vue-query'
import { HttpError } from '@/composables/useApi'

const NON_RETRYABLE_STATUSES = new Set([400, 401, 403, 404, 422])

export function shouldRetryQuery(failureCount: number, error: unknown): boolean {
  if (error instanceof HttpError && error.status !== undefined && NON_RETRYABLE_STATUSES.has(error.status)) {
    return false
  }
  if (typeof error === 'object' && error !== null && 'status' in error) {
    const status = (error as { status?: unknown }).status
    if (typeof status === 'number' && NON_RETRYABLE_STATUSES.has(status)) {
      return false
    }
  }
  return failureCount < 1
}

/**
 * App-wide TanStack Query client. Exported so logout() can clear the cache;
 * otherwise user-scoped data (notifications, requests, permissions) survives
 * a user switch in the same tab and the next login renders it.
 */
export const queryClient = new QueryClient({
  defaultOptions: {
    queries: {
      // Master data barely changes mid-session; this kills the refetch storm
      // every route mount used to trigger.
      staleTime: 30_000,
      gcTime: 300_000,
      refetchOnWindowFocus: false,
      retry: shouldRetryQuery,
    },
  },
})
