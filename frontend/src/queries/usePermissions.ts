import { useQuery } from '@tanstack/vue-query'
import { fetchMyPermissions, fetchPermissions } from '@/api/rbac'
import type { MyPermissions } from '@/types/rbac'
import { requireData } from '@/composables/useApi'

/**
 * Effective permissions + org scope of the current user. Drives action/menu
 * visibility across the SPA. Cached for the session (rarely changes mid-session).
 * Shared with the router guard so a deep link resolves the same dataset.
 */
export const myPermissionsQueryOptions = {
  queryKey: ['me', 'permissions'] as const,
  queryFn: async (): Promise<MyPermissions> => {
    const res = await fetchMyPermissions()
    return requireData(res, 'โหลดสิทธิ์ไม่สำเร็จ')
  },
  staleTime: 5 * 60 * 1000,
}

export function useMyPermissions() {
  return useQuery(myPermissionsQueryOptions)
}

/** The fixed permission catalogue (for role displays). */
export function usePermissionCatalogue() {
  return useQuery({
    queryKey: ['permissions'] as const,
    queryFn: async () => {
      const res = await fetchPermissions()
      return requireData(res, 'โหลดรายการสิทธิ์ไม่สำเร็จ')
    },
    staleTime: 10 * 60 * 1000,
  })
}
