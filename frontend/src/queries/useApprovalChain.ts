import { computed, unref, type MaybeRef } from 'vue'
import { useQuery, useMutation, useQueryClient } from '@tanstack/vue-query'
import {
  fetchApprovalLevels,
  fetchApprovalStatus,
  approveStep,
  rejectStep,
} from '@/api/approvalChain'
import { requireData, requireOk } from '@/composables/useApi'

export const approvalStatusKey = (requestId: number) => ['requests', requestId, 'approval'] as const

const statusKey = approvalStatusKey

/** The configured chain levels (shared across requests). */
export function useApprovalLevels() {
  return useQuery({
    queryKey: ['approval-levels'] as const,
    queryFn: async () => {
      const res = await fetchApprovalLevels()
      return requireData(res, 'โหลดสายอนุมัติไม่สำเร็จ')
    },
    staleTime: 10 * 60 * 1000,
  })
}

export function useApprovalStatus(requestId: MaybeRef<number>) {
  const id = computed(() => unref(requestId))
  return useQuery({
    queryKey: computed(() => statusKey(id.value)),
    queryFn: async () => {
      const res = await fetchApprovalStatus(id.value)
      return requireData(res, 'โหลดสถานะอนุมัติไม่สำเร็จ')
    },
    enabled: computed(() => id.value > 0),
  })
}

/**
 * Invalidate the chain status AND the budget-request queries so the page's
 * status badge + history reflect the new state immediately. The
 * ['budget-requests'] prefix covers both the list and detail keys
 * (['budget-requests','list',…] / ['budget-requests','detail',id]); the bell
 * refreshes because acting dispatches notifications server-side.
 */
function invalidateRequest(qc: ReturnType<typeof useQueryClient>, id: number): void {
  void qc.invalidateQueries({ queryKey: statusKey(id) })
  void qc.invalidateQueries({ queryKey: ['budget-requests'] })
  void qc.invalidateQueries({ queryKey: ['notifications'] })
  void qc.invalidateQueries({ queryKey: ['analytics'] })
}

export function useApproveStep(requestId: MaybeRef<number>) {
  const qc = useQueryClient()
  const id = computed(() => unref(requestId))
  return useMutation({
    mutationFn: async (note?: string) => {
      const res = await approveStep(id.value, note)
      requireOk(res, 'อนุมัติไม่สำเร็จ')
      return res.data
    },
    onSuccess: () => invalidateRequest(qc, id.value),
  })
}

export function useRejectStep(requestId: MaybeRef<number>) {
  const qc = useQueryClient()
  const id = computed(() => unref(requestId))
  return useMutation({
    mutationFn: async (note: string) => {
      const res = await rejectStep(id.value, note)
      requireOk(res, 'ปฏิเสธไม่สำเร็จ')
      return res.data
    },
    onSuccess: () => invalidateRequest(qc, id.value),
  })
}
