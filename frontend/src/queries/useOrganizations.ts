import { useQuery, useMutation, useQueryClient } from '@tanstack/vue-query'
import { computed, toValue, type MaybeRef } from 'vue'
import type { CreateOrganization, UpdateOrganization } from '@/types/organization'
import {
  fetchOrganizations,
  createOrganization,
  updateOrganization,
  deleteOrganization,
} from '@/api/organizations'
import { requireData, requireOk } from '@/composables/useApi'
import { collectPages } from '@/lib/collectPages'

const QUERY_KEY = ['organizations'] as const
const ORGANIZATION_PAGE_SIZE = 100

export function useOrganizationList() {
  return useQuery({
    queryKey: QUERY_KEY,
    queryFn: async () => {
      const first = await fetchOrganizations(1, ORGANIZATION_PAGE_SIZE)
      const rows = requireData(first, 'โหลดข้อมูลไม่สำเร็จ')
      const totalPages = Number(first.meta?.total_pages ?? 1)
      return collectPages(rows, totalPages, async (page) =>
        requireData(await fetchOrganizations(page, ORGANIZATION_PAGE_SIZE), 'โหลดข้อมูลไม่สำเร็จ'),
      )
    },
    staleTime: 5 * 60 * 1000,
  })
}

export function useOrganizationPage(page: MaybeRef<number>, perPage = 10) {
  return useQuery({
    queryKey: computed(() => ['organizations', 'page', toValue(page), perPage]),
    queryFn: async () => {
      const res = await fetchOrganizations(toValue(page), perPage)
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
    onSuccess: () => qc.invalidateQueries({ queryKey: QUERY_KEY }),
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
    onSuccess: () => qc.invalidateQueries({ queryKey: QUERY_KEY }),
  })
}

export function useDeleteOrganization() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async (id: number) => {
      const res = await deleteOrganization(id)
      requireOk(res, 'ไม่สามารถลบหน่วยงานได้')
    },
    onSuccess: () => qc.invalidateQueries({ queryKey: QUERY_KEY }),
  })
}
