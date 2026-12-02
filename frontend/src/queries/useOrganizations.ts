import { useQuery, useMutation, useQueryClient } from '@tanstack/vue-query'
import type { CreateOrganization, UpdateOrganization } from '@/types/organization'
import {
  fetchOrganizations,
  createOrganization,
  updateOrganization,
  deleteOrganization,
} from '@/api/organizations'
import { requireData, requireOk } from '@/composables/useApi'

const QUERY_KEY = ['organizations'] as const

export function useOrganizationList() {
  return useQuery({
    queryKey: QUERY_KEY,
    queryFn: async () => {
      const res = await fetchOrganizations()
      return requireData(res, 'โหลดข้อมูลไม่สำเร็จ')
    },
    staleTime: 5 * 60 * 1000,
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
