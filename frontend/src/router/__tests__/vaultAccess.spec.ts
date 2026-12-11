// @vitest-environment happy-dom
import { afterEach, describe, expect, it, vi } from 'vitest'
import { queryClient } from '@/lib/queryClient'
import { fetchVaultCapabilities } from '@/api/vault'
import router from '..'

vi.mock('@/stores/auth', () => ({
  useAuthStore: () => ({ initialized: true, isAuthenticated: true, user: { role: 'viewer' } }),
}))
vi.mock('@/queries/usePermissions', () => ({
  myPermissionsQueryOptions: {
    queryKey: ['me', 'permissions'],
    queryFn: async () => ({ is_super_admin: false, permissions: ['vault.view'] }),
  },
}))
vi.mock('@/api/vault', () => ({ fetchVaultCapabilities: vi.fn() }))
vi.mock('@/pages/DocumentVaultPage.vue', () => ({ default: {} }))
vi.mock('@/pages/DashboardPage.vue', () => ({ default: {} }))
vi.mock('@/layouts/AppLayout.vue', () => ({ default: {} }))

describe('vault navigation', () => {
  afterEach(async () => {
    await router.push('/dashboard')
    queryClient.clear()
    vi.clearAllMocks()
  })

  it('redirects to the dashboard when vault read is unavailable', async () => {
    vi.mocked(fetchVaultCapabilities).mockResolvedValue({ success: true, data: { read: false, write: false } })

    await router.push('/vault')

    expect(router.currentRoute.value.name).toBe('dashboard')
  })

  it('opens the vault for a reader', async () => {
    vi.mocked(fetchVaultCapabilities).mockResolvedValue({ success: true, data: { read: true, write: false } })

    await router.push('/vault')

    expect(router.currentRoute.value.name).toBe('vault')
  })

  it('rechecks access when another session changes a grant', async () => {
    vi.mocked(fetchVaultCapabilities)
      .mockResolvedValueOnce({ success: true, data: { read: false, write: false } })
      .mockResolvedValueOnce({ success: true, data: { read: true, write: false } })
      .mockResolvedValueOnce({ success: true, data: { read: false, write: false } })

    await router.push('/vault')
    expect(router.currentRoute.value.name).toBe('dashboard')
    await router.push('/vault')
    expect(router.currentRoute.value.name).toBe('vault')
    await router.push('/dashboard')
    await router.push('/vault')
    expect(router.currentRoute.value.name).toBe('dashboard')
    expect(fetchVaultCapabilities).toHaveBeenCalledTimes(3)
  })
})
