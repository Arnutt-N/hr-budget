import { useQuery, useMutation, useQueryClient } from '@tanstack/vue-query'
import type { CreateTarget, UpdateTarget } from '@/types/target'
import { fetchTargets, createTarget, updateTarget, deleteTarget } from '@/api/targets'
import { requireData, requireOk } from '@/composables/useApi'

const QUERY_KEY = ['targets'] as const

export function useTargetList() {
  return useQuery({
    queryKey: QUERY_KEY,
    staleTime: 5 * 60 * 1000,
    queryFn: async () => {
      const res = await fetchTargets()
      return requireData(res, 'โหลดข้อมูลไม่สำเร็จ')
    },
  })
}

export function useCreateTarget() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async (data: CreateTarget) => {
      const res = await createTarget(data)
      requireOk(res, 'ไม่สามารถสร้างเป้าหมายได้')
      return res.data
    },
    onSuccess: () => qc.invalidateQueries({ queryKey: QUERY_KEY }),
  })
}

export function useUpdateTarget() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async ({ id, data }: { id: number; data: UpdateTarget }) => {
      const res = await updateTarget(id, data)
      requireOk(res, 'ไม่สามารถแก้ไขเป้าหมายได้')
      return res.data
    },
    onSuccess: () => qc.invalidateQueries({ queryKey: QUERY_KEY }),
  })
}

export function useDeleteTarget() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async (id: number) => {
      const res = await deleteTarget(id)
      requireOk(res, 'ไม่สามารถลบเป้าหมายได้')
    },
    onSuccess: () => qc.invalidateQueries({ queryKey: QUERY_KEY }),
  })
}
