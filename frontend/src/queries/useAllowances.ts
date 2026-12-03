import { useQuery, useMutation, useQueryClient } from '@tanstack/vue-query'
import type { Ref } from 'vue'
import { computed } from 'vue'
import type { UpdateAllowanceType, CreateAllowanceRate } from '@/types/allowance'
import {
  fetchAllowanceTypes,
  updateAllowanceType,
  fetchAllowanceRates,
  createAllowanceRate,
  deleteAllowanceRate,
} from '@/api/allowanceTypes'
import { requireData, requireOk } from '@/composables/useApi'

const QUERY_KEY = ['allowance-types'] as const

export function useAllowanceTypeList() {
  return useQuery({
    queryKey: QUERY_KEY,
    queryFn: async () => {
      const res = await fetchAllowanceTypes()
      return requireData(res, 'โหลดข้อมูลไม่สำเร็จ')
    },
    staleTime: 5 * 60 * 1000,
  })
}

export function useUpdateAllowanceType() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async ({ id, data }: { id: number; data: UpdateAllowanceType }) => {
      const res = await updateAllowanceType(id, data)
      requireOk(res, 'ไม่สามารถแก้ไขชนิดเงินเพิ่มได้')
      return res.data
    },
    onSuccess: () => qc.invalidateQueries({ queryKey: QUERY_KEY }),
  })
}

export function useAllowanceRates(typeId: Ref<number | null>) {
  return useQuery({
    queryKey: computed(() => ['allowance-rates', typeId.value]),
    enabled: computed(() => typeId.value !== null),
    queryFn: async () => {
      const res = await fetchAllowanceRates(typeId.value!)
      return requireData(res, 'โหลดอัตราไม่สำเร็จ')
    },
    staleTime: 5 * 60 * 1000,
  })
}

export function useCreateAllowanceRate() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async ({ typeId, data }: { typeId: number; data: CreateAllowanceRate }) => {
      const res = await createAllowanceRate(typeId, data)
      requireOk(res, 'ไม่สามารถบันทึกอัตราได้')
      return res.data
    },
    onSuccess: () => qc.invalidateQueries({ queryKey: ['allowance-rates'] }),
  })
}

export function useDeleteAllowanceRate() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async ({ typeId, rateId }: { typeId: number; rateId: number }) => {
      const res = await deleteAllowanceRate(typeId, rateId)
      requireOk(res, 'ไม่สามารถลบอัตราได้')
    },
    onSuccess: () => qc.invalidateQueries({ queryKey: ['allowance-rates'] }),
  })
}
