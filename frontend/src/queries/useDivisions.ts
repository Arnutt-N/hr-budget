import { useQuery, useMutation, useQueryClient } from '@tanstack/vue-query'
import type { CreateDivision, UpdateDivision } from '@/types/division'
import {
  fetchDivisions,
  createDivision,
  updateDivision,
  deleteDivision,
} from '@/api/divisions'
import { requireData, requireOk } from '@/composables/useApi'

const QUERY_KEY = ['divisions'] as const

export function useDivisionList() {
  return useQuery({
    queryKey: QUERY_KEY,
    queryFn: async () => {
      const res = await fetchDivisions()
      return requireData(res, 'โหลดข้อมูลไม่สำเร็จ')
    },
    staleTime: 5 * 60 * 1000,
  })
}

export function useCreateDivision() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async (data: CreateDivision) => {
      const res = await createDivision(data)
      requireOk(res, 'ไม่สามารถสร้างกอง/สำนักได้')
      return res.data
    },
    onSuccess: () => qc.invalidateQueries({ queryKey: QUERY_KEY }),
  })
}

export function useUpdateDivision() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async ({ id, data }: { id: number; data: UpdateDivision }) => {
      const res = await updateDivision(id, data)
      requireOk(res, 'ไม่สามารถแก้ไขกอง/สำนักได้')
      return res.data
    },
    onSuccess: () => qc.invalidateQueries({ queryKey: QUERY_KEY }),
  })
}

export function useDeleteDivision() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async (id: number) => {
      const res = await deleteDivision(id)
      requireOk(res, 'ไม่สามารถลบกอง/สำนักได้')
    },
    onSuccess: () => qc.invalidateQueries({ queryKey: QUERY_KEY }),
  })
}
