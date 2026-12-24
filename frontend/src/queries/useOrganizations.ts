import { useQuery, useMutation, useQueryClient } from '@tanstack/vue-query'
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

const QUERY_KEY = ['organizations'] as const
const ORGANIZATION_PAGE_SIZE = 100

// หน่วยงาน menu holds only กระทรวง and กรม; lower levels live under กอง/สำนัก (divisions).
export const UNIT_MENU_ORG_TYPES = ['ministry', 'department'] as const

export function filterActiveOrganizations<T extends { is_active?: number | boolean | null }>(rows: T[]): T[] {
  return rows.filter((org) => org.is_active !== 0 && org.is_active !== false && String(org.is_active ?? '1') !== '0')
}

export function useOrganizationList(enabled?: Ref<boolean>) {
  return useQuery({
    queryKey: QUERY_KEY,
    queryFn: async () =>
      filterActiveOrganizations(await fetchAllPages(async (page) => fetchOrganizations(page, ORGANIZATION_PAGE_SIZE))),
    staleTime: 5 * 60 * 1000,
    ...(enabled ? { enabled } : {}),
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

export function useCreateOrganization() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async (data: CreateOrganization) => {
      const res = await createOrganization(data)
      requireOk(res, 'ไม่สามารถสร้างหน่วยงานได้')
      return res.data
    },
    onSuccess: () => {
      void qc.invalidateQueries({ queryKey: QUERY_KEY })
      void qc.invalidateQueries({ queryKey: ['dashboard'] })
      void qc.invalidateQueries({ queryKey: ['budget-execution'] })
      void qc.invalidateQueries({ queryKey: ['analytics'] })
    },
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
    onSuccess: () => {
      void qc.invalidateQueries({ queryKey: QUERY_KEY })
      void qc.invalidateQueries({ queryKey: ['dashboard'] })
      void qc.invalidateQueries({ queryKey: ['budget-execution'] })
      void qc.invalidateQueries({ queryKey: ['analytics'] })
    },
  })
}

export function useDeleteOrganization() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async (id: number) => {
      const res = await deleteOrganization(id)
      requireOk(res, 'ไม่สามารถลบหน่วยงานได้')
    },
    onSuccess: () => {
      void qc.invalidateQueries({ queryKey: QUERY_KEY })
      void qc.invalidateQueries({ queryKey: ['dashboard'] })
      void qc.invalidateQueries({ queryKey: ['budget-execution'] })
      void qc.invalidateQueries({ queryKey: ['analytics'] })
    },
  })
}
