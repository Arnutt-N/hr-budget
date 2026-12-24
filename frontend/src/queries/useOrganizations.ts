import { useQuery, useMutation, useQueryClient, type QueryClient } from '@tanstack/vue-query'
import { computed, toValue, type MaybeRef, type Ref } from 'vue'
import type { CreateOrganization, UpdateOrganization } from '@/types/organization'
import {
  fetchOrganizations,
  createOrganization,
  updateOrganization,
  deleteOrganization,
} from '@/api/organizations'
import { requireData, requireOk } from '@/composables/useApi'
import { fetchAllPages } from '@/lib/fetchAllPages'
import { isActiveOrganization } from '@/lib/organizationTree'

const QUERY_KEY = ['organizations'] as const
const ORGANIZATION_PAGE_SIZE = 100

// หน่วยงาน menu holds only กระทรวง and กรม; lower levels live under the กอง/สำนัก menu.
export const UNIT_MENU_ORG_TYPES = ['ministry', 'department'] as const

export function filterActiveOrganizations<T extends { is_active?: number | boolean | null }>(rows: T[]): T[] {
  return rows.filter(isActiveOrganization)
}

function fetchEveryOrganization() {
  return fetchAllPages(async (page) => fetchOrganizations(page, ORGANIZATION_PAGE_SIZE))
}

export function useOrganizationList(enabled?: Ref<boolean>) {
  return useQuery({
    queryKey: QUERY_KEY,
    queryFn: async () => filterActiveOrganizations(await fetchEveryOrganization()),
    staleTime: 5 * 60 * 1000,
    ...(enabled ? { enabled } : {}),
  })
}

/** Closed units included: the menus that manage the tree need them. */
export function useAllOrganizations() {
  return useQuery({
    queryKey: [...QUERY_KEY, 'all'],
    queryFn: fetchEveryOrganization,
    staleTime: 5 * 60 * 1000,
  })
}

export function useOrganizationPage(page: MaybeRef<number>, perPage = 10) {
  return useQuery({
    queryKey: computed(() => ['organizations', 'page', toValue(page), perPage]),
    queryFn: async () => {
      const res = await fetchOrganizations(toValue(page), perPage, UNIT_MENU_ORG_TYPES)
      return {
        rows: requireData(res, 'โหลดข้อมูลไม่สำเร็จ'),
        total: Number(res.meta?.total ?? 0),
      }
    },
  })
}

function invalidateOrganizationViews(qc: QueryClient): void {
  for (const queryKey of [QUERY_KEY, ['dashboard'], ['budget-execution'], ['analytics']]) {
    void qc.invalidateQueries({ queryKey })
  }
}

export function useCreateOrganization() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async (data: CreateOrganization) => {
      const res = await createOrganization(data)
      requireOk(res, 'ไม่สามารถสร้างหน่วยงานได้')
      return res.data
    },
    onSuccess: () => invalidateOrganizationViews(qc),
  })
}

export function useUpdateOrganization() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async ({ id, data }: { id: number; data: UpdateOrganization }) => {
      const res = await updateOrganization(id, data)
      requireOk(res, 'ไม่สามารถแก้ไขหน่วยงานได้')
      return res.data
    },
    onSuccess: () => invalidateOrganizationViews(qc),
  })
}

/** One refresh for a whole reorder, after every write has settled. */
export function useReorderOrganizations() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async (updates: Array<{ id: number; sort_order: number }>) => {
      const results = await Promise.allSettled(
        updates.map(async ({ id, sort_order }) => {
          requireOk(await updateOrganization(id, { sort_order }), 'ไม่สามารถแก้ไขหน่วยงานได้')
        }),
      )
      const refused = results.find((result) => result.status === 'rejected')
      if (refused) throw refused.reason
    },
    onSettled: () => invalidateOrganizationViews(qc),
  })
}

export function useDeleteOrganization() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async (id: number) => {
      const res = await deleteOrganization(id)
      requireOk(res, 'ไม่สามารถลบหน่วยงานได้')
    },
    onSuccess: () => invalidateOrganizationViews(qc),
  })
}
