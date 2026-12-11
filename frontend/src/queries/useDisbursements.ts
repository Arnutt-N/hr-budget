import { useQuery, useMutation, useQueryClient, keepPreviousData } from '@tanstack/vue-query'
import { computed, toValue, type MaybeRef } from 'vue'
import {
  fetchSessions,
  fetchSession,
  createSession,
  deleteSession,
  fetchActivities,
  createRecord,
  fetchRecord,
  saveRecord,
  fetchExpenseStructure,
} from '@/api/disbursements'
import type {
  CreateRecordBody,
  CreateSessionBody,
  SaveRecordBody,
  SessionFilters,
  SessionListMeta,
} from '@/types/disbursement'
import { requireData, requireOk } from '@/composables/useApi'

const KEY = ['disbursements'] as const

/** Paginated session list. Pass a `ref<SessionFilters>` so editing filters refetches. */
export function useDisbursementSessions(filters: MaybeRef<SessionFilters> = {}) {
  return useQuery({
    queryKey: computed(() => [...KEY, 'sessions', toValue(filters)]),
    queryFn: async () => {
      const res = await fetchSessions(toValue(filters))
      requireData(res, 'โหลดข้อมูลไม่สำเร็จ')
      return { data: res.data, meta: (res.meta as SessionListMeta | undefined) ?? null }
    },
    // Keep the previous page's rows visible while the next page loads —
    // without this the lazy table blanks and the paginator jumps.
    placeholderData: keepPreviousData,
  })
}

export function useDisbursementSession(id: MaybeRef<number>) {
  return useQuery({
    queryKey: computed(() => [...KEY, 'session', toValue(id)]),
    queryFn: async () => {
      const res = await fetchSession(toValue(id))
      return requireData(res, 'ไม่พบรอบการบันทึก')
    },
    enabled: () => toValue(id) > 0,
  })
}

export function useSessionActivities(sessionId: MaybeRef<number>) {
  return useQuery({
    queryKey: computed(() => [...KEY, 'activities', toValue(sessionId)]),
    queryFn: async () => {
      const res = await fetchActivities(toValue(sessionId))
      return requireData(res, 'โหลดกิจกรรมไม่สำเร็จ')
    },
    enabled: () => toValue(sessionId) > 0,
  })
}

export function useDisbursementRecord(id: MaybeRef<number>) {
  return useQuery({
    queryKey: computed(() => [...KEY, 'record', toValue(id)]),
    queryFn: async () => {
      const res = await fetchRecord(toValue(id))
      return requireData(res, 'ไม่พบข้อมูลการบันทึก')
    },
    enabled: () => toValue(id) > 0,
  })
}

/** Reference data — never changes mid-session; avoid refetch churn across wizard steps. */
export function useExpenseStructure() {
  return useQuery({
    queryKey: [...KEY, 'expense-structure'],
    queryFn: async () => {
      const res = await fetchExpenseStructure()
      return requireData(res, 'โหลดโครงสร้างรายจ่ายไม่สำเร็จ')
    },
    staleTime: Infinity,
    gcTime: Infinity,
  })
}

export function useCreateSession() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async (body: CreateSessionBody) => {
      const res = await createSession(body)
      return requireData(res, 'ไม่สามารถสร้างรอบการบันทึกได้')
    },
    onSuccess: () => {
      void qc.invalidateQueries({ queryKey: KEY })
      void qc.invalidateQueries({ queryKey: ['dashboard'] })
      void qc.invalidateQueries({ queryKey: ['analytics'] })
      void qc.invalidateQueries({ queryKey: ['budget-execution'] })
      void qc.invalidateQueries({ queryKey: ['plan-vs-actual'] })
      void qc.invalidateQueries({ queryKey: ['budget-documents', 'expenditure-nature'] })
      void qc.invalidateQueries({ queryKey: ['kpi'] })
    },
  })
}

export function useDeleteSession() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async (id: number) => {
      const res = await deleteSession(id)
      requireOk(res, 'ไม่สามารถลบรอบการบันทึกได้')
    },
    onSuccess: () => {
      void qc.invalidateQueries({ queryKey: KEY })
      void qc.invalidateQueries({ queryKey: ['dashboard'] })
      void qc.invalidateQueries({ queryKey: ['analytics'] })
      void qc.invalidateQueries({ queryKey: ['budget-execution'] })
      void qc.invalidateQueries({ queryKey: ['plan-vs-actual'] })
      void qc.invalidateQueries({ queryKey: ['budget-documents', 'expenditure-nature'] })
      void qc.invalidateQueries({ queryKey: ['kpi'] })
    },
  })
}

export function useCreateRecord() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async (body: CreateRecordBody) => {
      const res = await createRecord(body)
      return requireData(res, 'ไม่สามารถสร้างรายการได้')
    },
    onSuccess: (_data, body) => {
      qc.invalidateQueries({ queryKey: KEY })
      qc.invalidateQueries({ queryKey: [...KEY, 'activities', body.session_id] })
    },
  })
}

export function useSaveRecord() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async (vars: { id: number; body: SaveRecordBody }) => {
      const res = await saveRecord(vars.id, vars.body)
      return requireData(res, 'บันทึกไม่สำเร็จ')
    },
    onSuccess: (_data, vars) => {
      void qc.invalidateQueries({ queryKey: KEY })
      void qc.invalidateQueries({ queryKey: [...KEY, 'record', vars.id] })
      void qc.invalidateQueries({ queryKey: ['dashboard'] })
      void qc.invalidateQueries({ queryKey: ['analytics'] })
      void qc.invalidateQueries({ queryKey: ['budget-execution'] })
      void qc.invalidateQueries({ queryKey: ['plan-vs-actual'] })
      void qc.invalidateQueries({ queryKey: ['budget-documents', 'expenditure-nature'] })
      void qc.invalidateQueries({ queryKey: ['kpi'] })
    },
  })
}
