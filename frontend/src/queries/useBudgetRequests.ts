import { useQuery, useMutation, useQueryClient, keepPreviousData } from '@tanstack/vue-query'
import { computed, toValue, type MaybeRef } from 'vue'
import {
  fetchRequests,
  fetchRequestById,
  createRequest,
  updateRequest,
  deleteRequest,
  submitRequest,
} from '@/api/budgetRequests'
import type {
  CreateBudgetRequest,
  ListFilters,
  ListMeta,
  UpdateBudgetRequest,
} from '@/types/budget-request'
import { approvalStatusKey } from './useApprovalChain'
import { requireData, requireOk } from '@/composables/useApi'

const KEY = ['budget-requests'] as const
// Submit/approve/reject dispatch notifications server-side → refresh the bell too.
const NOTIF_KEY = ['notifications'] as const

/** Refresh everything a status transition changes, including the chain panel. */
export function invalidateAfterRequestAction(
  qc: ReturnType<typeof useQueryClient>,
  requestId: number,
): void {
  void qc.invalidateQueries({ queryKey: KEY })
  void qc.invalidateQueries({ queryKey: NOTIF_KEY })
  void qc.invalidateQueries({ queryKey: approvalStatusKey(requestId) })
  void qc.invalidateQueries({ queryKey: ['analytics'] })
}

/** Paginated list. Pass a `ref<ListFilters>` so editing filters refetches. */
export function useBudgetRequestList(filters: MaybeRef<ListFilters> = {}) {
  return useQuery({
    queryKey: computed(() => [...KEY, 'list', toValue(filters)]),
    queryFn: async () => {
      const res = await fetchRequests(toValue(filters))
      requireData(res, 'โหลดคำขอไม่สำเร็จ')
      return { data: res.data, meta: (res.meta as ListMeta | undefined) ?? null }
    },
    // Keep the previous page's rows visible while the next page loads —
    // without this the lazy table blanks and the paginator jumps.
    placeholderData: keepPreviousData,
  })
}

export function useBudgetRequest(id: MaybeRef<number>) {
  return useQuery({
    queryKey: computed(() => [...KEY, 'detail', toValue(id)]),
    queryFn: async () => {
      const res = await fetchRequestById(toValue(id))
      return requireData(res, 'ไม่พบคำขอ')
    },
    enabled: () => toValue(id) > 0,
  })
}

export function useCreateBudgetRequest() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async (data: CreateBudgetRequest) => {
      const res = await createRequest(data)
      return requireData(res, 'ไม่สามารถสร้างคำขอได้')
    },
    onSuccess: () => qc.invalidateQueries({ queryKey: KEY }),
  })
}

export function useUpdateBudgetRequest() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async (vars: { id: number; data: UpdateBudgetRequest }) => {
      const res = await updateRequest(vars.id, vars.data)
      return requireData(res, 'ไม่สามารถแก้ไขคำขอได้')
    },
    onSuccess: () => qc.invalidateQueries({ queryKey: KEY }),
  })
}

export function useDeleteBudgetRequest() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async (id: number) => {
      const res = await deleteRequest(id)
      requireOk(res, 'ไม่สามารถลบคำขอได้')
    },
    onSuccess: () => qc.invalidateQueries({ queryKey: KEY }),
  })
}

export function useSubmitBudgetRequest() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async (id: number) => {
      const res = await submitRequest(id)
      return requireData(res, 'ไม่สามารถส่งอนุมัติได้')
    },
    onSuccess: (_data, id) => invalidateAfterRequestAction(qc, id),
  })
}
