import type { Ref } from 'vue'
import { fetchAllPages } from '@/lib/fetchAllPages'
import { useQuery, useMutation, useQueryClient } from '@tanstack/vue-query'
import type { CreatePlan, UpdatePlan } from '@/types/plan'
import { fetchPlans, createPlan, updatePlan, deletePlan } from '@/api/plans'
import { requireOk } from '@/composables/useApi'

const QUERY_KEY = ['plans'] as const

export function usePlanList(enabled?: Ref<boolean>) {
  return useQuery({
    queryKey: QUERY_KEY,
    queryFn: async () => {
      return fetchAllPages(fetchPlans)
    },
    staleTime: 5 * 60 * 1000,
    ...(enabled ? { enabled } : {}),
  })
}

export function useCreatePlan() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async (data: CreatePlan) => {
      const res = await createPlan(data)
      requireOk(res, 'ไม่สามารถสร้างแผนงานได้')
      return res.data
    },
    onSuccess: () => qc.invalidateQueries({ queryKey: QUERY_KEY }),
  })
}

export function useUpdatePlan() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async ({ id, data }: { id: number; data: UpdatePlan }) => {
      const res = await updatePlan(id, data)
      requireOk(res, 'ไม่สามารถแก้ไขแผนงานได้')
      return res.data
    },
    onSuccess: () => qc.invalidateQueries({ queryKey: QUERY_KEY }),
  })
}

export function useDeletePlan() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async (id: number) => {
      const res = await deletePlan(id)
      requireOk(res, 'ไม่สามารถลบแผนงานได้')
    },
    onSuccess: () => qc.invalidateQueries({ queryKey: QUERY_KEY }),
  })
}
