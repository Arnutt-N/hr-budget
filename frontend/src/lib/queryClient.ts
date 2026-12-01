import { QueryClient } from '@tanstack/vue-query'

/**
 * App-wide TanStack Query client. Exported so logout() can clear the cache —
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
      // One retry instead of three: repeated 4xx retries multiplied every
      // permission/error response by four.
      retry: 1,
    },
  },
})
