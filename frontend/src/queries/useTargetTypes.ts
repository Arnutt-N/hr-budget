import { useQuery, useMutation, useQueryClient } from '@tanstack/vue-query'
import type { CreateTargetType, UpdateTargetType } from '@/types/target-type'
import {
  fetchTargetTypes,
  createTargetType,
  updateTargetType,
  deleteTargetType,
} from '@/api/targetTypes'
import { requireData, requireOk } from '@/composables/useApi'

const QUERY_KEY = ['target-types'] as const

export function useTargetTypeList() {
  return useQuery({
    queryKey: QUERY_KEY,
    queryFn: async () => {
      const res = await fetchTargetTypes()
      return requireData(res, 'โหลดข้อมูลไม่สำเร็จ')
    },
    staleTime: 5 * 60 * 1000,
  })
}

export function useCreateTargetType() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async (data: CreateTargetType) => {
      const res = await createTargetType(data)
      requireOk(res, 'ไม่สามารถสร้างประเภทเป้าหมายได้')
      return res.data
    },
    onSuccess: () => qc.invalidateQueries({ queryKey: QUERY_KEY }),
  })
}

export function useUpdateTargetType() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async ({ id, data }: { id: number; data: UpdateTargetType }) => {
      const res = await updateTargetType(id, data)
      requireOk(res, 'ไม่สามารถแก้ไขประเภทเป้าหมายได้')
      return res.data
    },
    onSuccess: () => qc.invalidateQueries({ queryKey: QUERY_KEY }),
  })
}

export function useDeleteTargetType() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async (id: number) => {
      const res = await deleteTargetType(id)
      requireOk(res, 'ไม่สามารถลบประเภทเป้าหมายได้')
    },
    onSuccess: () => qc.invalidateQueries({ queryKey: QUERY_KEY }),
  })
}
