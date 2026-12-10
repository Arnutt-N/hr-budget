import { useAuthStore } from '@/stores/auth'
import { apiUrl } from '@/api/base'
import type { ApiResponse } from '@/types/api'

export class HttpError extends Error {
  constructor(
    message: string,
    public readonly status?: number,
    public readonly details?: Record<string, string>,
  ) {
    super(message)
    this.name = 'HttpError'
  }
}

function httpErrorFrom<T>(res: ApiResponse<T>, fallback: string): HttpError {
  const detailValues = res.details ? Object.values(res.details).filter(Boolean) : []
  const message = detailValues.length > 0 ? detailValues.join(', ') : (res.error ?? fallback)
  return new HttpError(message, res.status, res.details)
}

export function requireData<T>(res: ApiResponse<T>, fallback: string): T {
  if (!res.success || res.data === undefined || res.data === null) {
    throw httpErrorFrom(res, fallback)
  }
  return res.data
}

export function requireOk<T>(res: ApiResponse<T>, fallback: string): void {
  if (!res.success) {
    throw httpErrorFrom(res, fallback)
  }
}

/**
 * Single-flight guard for 401 handling: a page often fires several queries in
 * parallel, and an expired cookie makes them all 401 at once. Only the first
 * response should log out and navigate; the rest reuse the same promise.
 */
let logoutInFlight: Promise<void> | null = null

async function handleUnauthorized(): Promise<void> {
  if (logoutInFlight) {
    return logoutInFlight
  }
  logoutInFlight = (async () => {
    const auth = useAuthStore()
    await auth.logout()
    // Keep initialized=true after an authoritative 401 so redirecting to /login
    // does not trigger an extra /auth/me probe in router.beforeEach.
    auth.initialized = true
    const { default: router } = await import('@/router')
    const current = router.currentRoute.value
    if (current.matched.some((r) => r.meta.requiresAuth)) {
      await router.replace({ name: 'login', query: { redirect: current.fullPath } })
    }
  })().finally(() => {
    logoutInFlight = null
  })
  return logoutInFlight
}

/**
 * Typed fetch wrapper. Automatically:
 *  - Prepends VITE_API_BASE_URL + /api/v1 (see @/api/base)
 *  - Sends the httpOnly auth cookie (credentials) + CSRF header
 *  - Drops local auth state on 401 (single-flight)
 */
export async function apiFetch<T = unknown>(
  path: string,
  options: RequestInit = {},
  isFormData = false,
): Promise<ApiResponse<T>> {
  const headers = new Headers(options.headers)
  if (!isFormData && !headers.has('Content-Type')) {
    headers.set('Content-Type', 'application/json')
  }
  // CSRF guard: backend rejects cookie-authed mutations without this header.
  headers.set('X-Requested-With', 'XMLHttpRequest')

  const res = await fetch(apiUrl(path), {
    ...options,
    credentials: 'same-origin',
    headers,
  })

  if (res.status === 401) {
    await handleUnauthorized()
  }

  // 204 No Content (e.g. DELETE) has no body, so res.json() would throw
  if (res.status === 204) {
    return { success: true } as ApiResponse<T>
  }

  let body: ApiResponse<T>
  try {
    body = (await res.json()) as ApiResponse<T>
  } catch {
    return {
      success: false,
      status: res.status,
      error: res.status >= 500 ? 'เกิดข้อผิดพลาดในเซิร์ฟเวอร์' : `HTTP ${res.status}`,
    }
  }

  if (!body.success && typeof res.status === 'number') {
    body.status = res.status
  }

  return body
}

export function useApi() {
  return { apiFetch }
}
