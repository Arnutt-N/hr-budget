import { keepPreviousData, useQuery, useMutation, useQueryClient } from '@tanstack/vue-query'
import type { MaybeRef, Ref } from 'vue'
import { computed, toValue } from 'vue'
import type {
  CreateVacancyRecruitment,
  CreatePersonnelBudgetPolicy,
  CreatePersonnelAllowance,
  CreatePersonnelAssignment,
  ComputeBudgetResult,
} from '@/types/personnel'
import {
  fetchPositionAllowances,
  createPositionAllowance,
  deletePositionAllowance,
  fetchVacancyRecruitment,
  createVacancyRecruitment,
  deleteVacancyRecruitment,
  fetchPersonnelBudgetPolicies,
  createPersonnelBudgetPolicy,
  updatePersonnelBudgetPolicy,
  fetchPersonnelAllowances,
  createPersonnelAllowance,
  deletePersonnelAllowance,
  fetchPersonnelAssignments,
  createPersonnelAssignment,
  deletePersonnelAssignment,
  computePersonnelBudget,
} from '@/api/personnel'
import { requireData, requireOk } from '@/composables/useApi'

// ---------- position allowances ----------
export function usePositionAllowances(positionId: Ref<number | null>) {
  return useQuery({
    queryKey: computed(() => ['position-allowances', positionId.value]),
    enabled: computed(() => positionId.value !== null),
    queryFn: async () => {
      const res = await fetchPositionAllowances(positionId.value!)
      return requireData(res, 'โหลดข้อมูลไม่สำเร็จ')
    },
  })
}

export function useCreatePositionAllowance() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async ({
      positionId,
      data,
    }: {
      positionId: number
      data: { allowance_type_id: number; effective_from: string; doc_no?: string | null }
    }) => {
      const res = await createPositionAllowance(positionId, data)
      requireOk(res, 'ไม่สามารถเพิ่มสิทธิ์ได้')
      return res.data
    },
    onSuccess: () => qc.invalidateQueries({ queryKey: ['position-allowances'] }),
  })
}

export function useDeletePositionAllowance() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async ({ positionId, allowanceId }: { positionId: number; allowanceId: number }) => {
      const res = await deletePositionAllowance(positionId, allowanceId)
      requireOk(res, 'ไม่สามารถลบสิทธิ์ได้')
    },
    onSuccess: () => qc.invalidateQueries({ queryKey: ['position-allowances'] }),
  })
}

// ---------- vacancy recruitment ----------
export function useVacancyRecruitmentList(page: MaybeRef<number> = 1, perPage = 20) {
  return useQuery({
    queryKey: ['vacancy-recruitment', page, perPage],
    placeholderData: keepPreviousData,
    staleTime: 5 * 60 * 1000,
    queryFn: async () => {
      const res = await fetchVacancyRecruitment(toValue(page), perPage)
      return {
        rows: requireData(res, 'โหลดข้อมูลไม่สำเร็จ'),
        total: Number(res.meta?.total ?? 0),
      }
    },
  })
}

export function useCreateVacancyRecruitment() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async (data: CreateVacancyRecruitment) => {
      const res = await createVacancyRecruitment(data)
      requireOk(res, 'ไม่สามารถบันทึกหลักฐานได้')
      return res.data
    },
    onSuccess: () => qc.invalidateQueries({ queryKey: ['vacancy-recruitment'] }),
  })
}

export function useDeleteVacancyRecruitment() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async (id: number) => {
      const res = await deleteVacancyRecruitment(id)
      requireOk(res, 'ไม่สามารถลบหลักฐานได้')
    },
    onSuccess: () => qc.invalidateQueries({ queryKey: ['vacancy-recruitment'] }),
  })
}

// ---------- personnel budget policies ----------
export function usePersonnelBudgetPolicies() {
  return useQuery({
    queryKey: ['personnel-budget-policies'],
    staleTime: 5 * 60 * 1000,
    queryFn: async () => {
      const res = await fetchPersonnelBudgetPolicies()
      return requireData(res, 'โหลดข้อมูลไม่สำเร็จ')
    },
  })
}

export function useCreatePersonnelBudgetPolicy() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async (data: CreatePersonnelBudgetPolicy) => {
      const res = await createPersonnelBudgetPolicy(data)
      requireOk(res, 'ไม่สามารถสร้างนโยบายได้')
      return res.data
    },
    onSuccess: () => qc.invalidateQueries({ queryKey: ['personnel-budget-policies'] }),
  })
}

export function useUpdatePersonnelBudgetPolicy() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async ({
      id,
      data,
    }: {
      id: number
      data: { vacancy_rule?: string | null; calc_mode?: string; buffer_percent?: number | null; reference_date?: string | null }
    }) => {
      const res = await updatePersonnelBudgetPolicy(id, data)
      requireOk(res, 'ไม่สามารถแก้ไขนโยบายได้')
      return res.data
    },
    onSuccess: () => qc.invalidateQueries({ queryKey: ['personnel-budget-policies'] }),
  })
}

// ---------- personnel allowances (actuals) ----------
export function usePersonnelAllowanceList(page: MaybeRef<number> = 1, perPage = 20) {
  return useQuery({
    queryKey: ['personnel-allowances', page, perPage],
    placeholderData: keepPreviousData,
    queryFn: async () => {
      const res = await fetchPersonnelAllowances(toValue(page), perPage)
      return {
        rows: requireData(res, 'โหลดข้อมูลไม่สำเร็จ'),
        total: Number(res.meta?.total ?? 0),
      }
    },
  })
}

export function useCreatePersonnelAllowance() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async (data: CreatePersonnelAllowance) => {
      const res = await createPersonnelAllowance(data)
      requireOk(res, 'ไม่สามารถบันทึกการรับจริงได้')
      return res.data
    },
    onSuccess: () => qc.invalidateQueries({ queryKey: ['personnel-allowances'] }),
  })
}

export function useDeletePersonnelAllowance() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async (id: number) => {
      const res = await deletePersonnelAllowance(id)
      requireOk(res, 'ไม่สามารถลบการรับจริงได้')
    },
    onSuccess: () => qc.invalidateQueries({ queryKey: ['personnel-allowances'] }),
  })
}

// ---------- personnel assignments ----------
export function usePersonnelAssignmentList(page: MaybeRef<number> = 1, perPage = 20) {
  return useQuery({
    queryKey: ['personnel-assignments', page, perPage],
    placeholderData: keepPreviousData,
    queryFn: async () => {
      const res = await fetchPersonnelAssignments(toValue(page), perPage)
      return {
        rows: requireData(res, 'โหลดข้อมูลไม่สำเร็จ'),
        total: Number(res.meta?.total ?? 0),
      }
    },
  })
}

export function useCreatePersonnelAssignment() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async (data: CreatePersonnelAssignment) => {
      const res = await createPersonnelAssignment(data)
      requireOk(res, 'ไม่สามารถบันทึกการไปช่วยราชการได้')
      return res.data
    },
    onSuccess: () => qc.invalidateQueries({ queryKey: ['personnel-assignments'] }),
  })
}

export function useDeletePersonnelAssignment() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async (id: number) => {
      const res = await deletePersonnelAssignment(id)
      requireOk(res, 'ไม่สามารถลบการไปช่วยราชการได้')
    },
    onSuccess: () => qc.invalidateQueries({ queryKey: ['personnel-assignments'] }),
  })
}

// ---------- compute ----------
export function useComputePersonnelBudget() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async ({
      fiscalYearId,
      dryRun,
      confirmEmpty = false,
    }: {
      fiscalYearId: number
      dryRun: boolean
      confirmEmpty?: boolean
    }): Promise<ComputeBudgetResult> => {
      const res = await computePersonnelBudget(fiscalYearId, dryRun, confirmEmpty)
      return requireData(res, 'คำนวณไม่สำเร็จ')
    },
    onSuccess: (data, vars) => {
      if (!vars.dryRun && !data.requires_confirmation) {
        void qc.invalidateQueries({ queryKey: ['plan-vs-actual'] })
        void qc.invalidateQueries({ queryKey: ['budget-documents', 'expenditure-nature'] })
        void qc.invalidateQueries({ queryKey: ['fiscal-code-reports'] })
      }
    },
  })
}
