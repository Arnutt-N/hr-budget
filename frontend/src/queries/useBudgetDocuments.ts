import { useMutation, useQuery, useQueryClient } from '@tanstack/vue-query'
import { computed, toValue, type MaybeRef, type Ref } from 'vue'
import {
  createCommitment,
  createQuarterlyPlan,
  deleteCommitment,
  deleteQuarterlyPlan,
  fetchCommitment,
  fetchCommitmentSummary,
  fetchCommitments,
  fetchMtefByAgency,
  fetchMtefSummary,
  fetchNonBudgetaryFunds,
  fetchQuarterlyPlans,
  fetchQuarterlyVsActual,
  fetchStrategicLinks,
  updateCommitment,
  updateQuarterlyPlan,
} from '@/api/budgetDocuments'
import { requireData, requireOk } from '@/composables/useApi'
import { orgIdsQueryKey, type OrgIdsInput } from '@/lib/orgHierarchyFilter'
import type {
  Commitment,
  CommitmentFilters,
  CommitmentPayload,
  QuarterlyPlanPayload,
} from '@/types/budget-document'

const QUERY_KEY = ['budget-documents'] as const

function invalidateAll(qc: ReturnType<typeof useQueryClient>): void {
  void qc.invalidateQueries({ queryKey: QUERY_KEY })
}


function toOrgIdsInput(input: OrgIdsInput | readonly number[]): OrgIdsInput {
  return Array.isArray(input) ? [...input] : (input as number | null | undefined)
}

export function useQuarterlyPlans(
  fiscalYear: Ref<number | undefined>,
  orgIds: Ref<OrgIdsInput | readonly number[]>,
  planId?: Ref<number | null>,
  exactOrgs?: Ref<boolean>,
) {
  return useQuery({
    queryKey: computed(() => [
      ...QUERY_KEY,
      'quarterly-plans',
      fiscalYear.value,
      orgIdsQueryKey(toOrgIdsInput(orgIds.value), exactOrgs?.value ?? false),
      planId?.value ?? null,
    ]),
    queryFn: async () => {
      const normalized = toOrgIdsInput(orgIds.value)
      const res = await fetchQuarterlyPlans({
        fiscal_year: fiscalYear.value as number,
        org_ids: Array.isArray(normalized) ? normalized : normalized ? [normalized] : null,
        exact_orgs: exactOrgs?.value ?? false,
        plan_id: planId?.value ?? null,
      })
      return requireData(res, 'โหลดแผนการใช้จ่ายรายไตรมาสไม่สำเร็จ')
    },
    enabled: computed(() => (fiscalYear.value ?? 0) > 0),
  })
}

export function useQuarterlyVsActual(
  fiscalYear: Ref<number | undefined>,
  orgIds: Ref<OrgIdsInput>,
  active?: Ref<boolean>,
  exactOrgs?: Ref<boolean>,
) {
  return useQuery({
    queryKey: computed(() => [
      ...QUERY_KEY,
      'quarterly-vs-actual',
      fiscalYear.value,
      orgIdsQueryKey(orgIds.value, exactOrgs?.value ?? false),
    ]),
    queryFn: async () => {
      const res = await fetchQuarterlyVsActual(
        fiscalYear.value as number,
        orgIds.value,
        exactOrgs?.value ?? false,
      )
      return requireData(res, 'โหลดผลเบิกจ่ายรายไตรมาสไม่สำเร็จ')
    },
    enabled: computed(() => (fiscalYear.value ?? 0) > 0 && (active?.value ?? true)),
  })
}

function useQuarterlyInvalidation() {
  const qc = useQueryClient()
  return () => invalidateAll(qc)
}

export function useCreateQuarterlyPlan() {
  const invalidate = useQuarterlyInvalidation()
  return useMutation({
    mutationFn: async (payload: QuarterlyPlanPayload) => {
      const res = await createQuarterlyPlan(payload)
      requireOk(res, 'ไม่สามารถบันทึกแผนรายไตรมาสได้')
      return res.data
    },
    onSuccess: invalidate,
  })
}

export function useUpdateQuarterlyPlan() {
  const invalidate = useQuarterlyInvalidation()
  return useMutation({
    mutationFn: async ({ id, payload }: { id: number; payload: QuarterlyPlanPayload }) => {
      const res = await updateQuarterlyPlan(id, payload)
      requireOk(res, 'ไม่สามารถแก้ไขแผนรายไตรมาสได้')
      return res.data
    },
    onSuccess: invalidate,
  })
}

export function useDeleteQuarterlyPlan() {
  const invalidate = useQuarterlyInvalidation()
  return useMutation({
    mutationFn: async (id: number) => {
      const res = await deleteQuarterlyPlan(id)
      requireOk(res, 'ไม่สามารถลบแผนรายไตรมาสได้')
    },
    onSuccess: invalidate,
  })
}


export function useCommitments(filters: Ref<CommitmentFilters>) {
  return useQuery({
    queryKey: computed(() => [
      ...QUERY_KEY,
      'commitments',
      filters.value.fiscal_year,
      orgIdsQueryKey(
        filters.value.org_ids ? [...filters.value.org_ids] : filters.value.org_id ?? null,
        filters.value.exact_orgs ?? false,
      ),
      filters.value.status ?? null,
      filters.value.budget_source ?? null,
      filters.value.province_id ?? null,
    ]),
    queryFn: async () => {
      const res = await fetchCommitments(filters.value)
      return requireData(res, 'โหลดรายการผูกพันข้ามปีไม่สำเร็จ')
    },
    enabled: computed(() => filters.value.fiscal_year > 0),
  })
}

export function commitmentQueryOptions(id: number) {
  return {
    queryKey: [...QUERY_KEY, 'commitments', 'detail', id],
    queryFn: async (): Promise<Commitment> => {
      const res = await fetchCommitment(id)
      return requireData(res, 'โหลดรายละเอียดรายการผูกพันไม่สำเร็จ')
    },
  }
}

export function useCommitmentDetail(id: MaybeRef<number>) {
  return useQuery({
    queryKey: computed(() => [...QUERY_KEY, 'commitments', 'detail', toValue(id)]),
    queryFn: async (): Promise<Commitment> => {
      const res = await fetchCommitment(toValue(id))
      return requireData(res, 'โหลดรายละเอียดรายการผูกพันไม่สำเร็จ')
    },
  })
}

export function useCommitmentSummary(
  fiscalYear: Ref<number | undefined>,
  orgIds: Ref<OrgIdsInput | readonly number[]>,
  exactOrgs?: Ref<boolean>,
) {
  return useQuery({
    queryKey: computed(() => [
      ...QUERY_KEY,
      'commitments',
      'summary',
      fiscalYear.value,
      orgIdsQueryKey(toOrgIdsInput(orgIds.value), exactOrgs?.value ?? false),
    ]),
    queryFn: async () => {
      const res = await fetchCommitmentSummary(
        fiscalYear.value as number,
        toOrgIdsInput(orgIds.value),
        exactOrgs?.value ?? false,
      )
      return requireData(res, 'โหลดสรุปรายการผูกพันไม่สำเร็จ')
    },
    enabled: computed(() => (fiscalYear.value ?? 0) > 0),
  })
}

export function useCreateCommitment() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async (payload: CommitmentPayload) => {
      const res = await createCommitment(payload)
      requireOk(res, 'ไม่สามารถบันทึกรายการผูกพันได้')
      return res.data
    },
    onSuccess: () => invalidateAll(qc),
  })
}

export function useUpdateCommitment() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async ({ id, payload }: { id: number; payload: CommitmentPayload }) => {
      const res = await updateCommitment(id, payload)
      requireOk(res, 'ไม่สามารถแก้ไขรายการผูกพันได้')
      return res.data
    },
    onSuccess: () => invalidateAll(qc),
  })
}

export function useDeleteCommitment() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async (id: number) => {
      const res = await deleteCommitment(id)
      requireOk(res, 'ไม่สามารถลบรายการผูกพันได้')
    },
    onSuccess: () => invalidateAll(qc),
  })
}


export function useMtefSummary(
  baseFiscalYear: Ref<number | undefined>,
  orgIds: Ref<OrgIdsInput | readonly number[]>,
  exactOrgs?: Ref<boolean>,
) {
  return useQuery({
    queryKey: computed(() => [
      ...QUERY_KEY,
      'mtef',
      'summary',
      baseFiscalYear.value,
      orgIdsQueryKey(toOrgIdsInput(orgIds.value), exactOrgs?.value ?? false),
    ]),
    queryFn: async () => {
      const res = await fetchMtefSummary(
        baseFiscalYear.value as number,
        toOrgIdsInput(orgIds.value),
        exactOrgs?.value ?? false,
      )
      return requireData(res, 'โหลดข้อมูล MTEF ไม่สำเร็จ')
    },
    enabled: computed(() => (baseFiscalYear.value ?? 0) > 0),
  })
}

export function useMtefByAgency(
  baseFiscalYear: Ref<number | undefined>,
  active?: Ref<boolean>,
  orgIds?: Ref<OrgIdsInput | readonly number[]>,
  exactOrgs?: Ref<boolean>,
) {
  return useQuery({
    queryKey: computed(() => [
      ...QUERY_KEY,
      'mtef',
      'by-agency',
      baseFiscalYear.value,
      orgIdsQueryKey(orgIds ? toOrgIdsInput(orgIds.value) : null, exactOrgs?.value ?? false),
    ]),
    queryFn: async () => {
      const res = await fetchMtefByAgency(
        baseFiscalYear.value as number,
        orgIds ? toOrgIdsInput(orgIds.value) : null,
        exactOrgs?.value ?? false,
      )
      return requireData(res, 'โหลดข้อมูล MTEF รายหน่วยงานไม่สำเร็จ')
    },
    enabled: computed(() => (baseFiscalYear.value ?? 0) > 0 && (active?.value ?? true)),
  })
}

export function useNonBudgetaryFunds(
  baseFiscalYear: Ref<number | undefined>,
  orgIds: Ref<OrgIdsInput | readonly number[]>,
  active?: Ref<boolean>,
  exactOrgs?: Ref<boolean>,
) {
  return useQuery({
    queryKey: computed(() => [
      ...QUERY_KEY,
      'non-budgetary-funds',
      baseFiscalYear.value,
      orgIdsQueryKey(toOrgIdsInput(orgIds.value), exactOrgs?.value ?? false),
    ]),
    queryFn: async () => {
      const res = await fetchNonBudgetaryFunds(
        baseFiscalYear.value as number,
        toOrgIdsInput(orgIds.value),
        exactOrgs?.value ?? false,
      )
      return requireData(res, 'โหลดข้อมูลเงินนอกงบประมาณไม่สำเร็จ')
    },
    enabled: computed(() => (baseFiscalYear.value ?? 0) > 0 && (active?.value ?? true)),
  })
}


export function useStrategicLinks(
  fiscalYear: Ref<number | undefined>,
  orgIds: Ref<OrgIdsInput | readonly number[]>,
  active?: Ref<boolean>,
  exactOrgs?: Ref<boolean>,
) {
  return useQuery({
    queryKey: computed(() => [
      ...QUERY_KEY,
      'strategic-links',
      fiscalYear.value,
      orgIdsQueryKey(toOrgIdsInput(orgIds.value), exactOrgs?.value ?? false),
    ]),
    queryFn: async () => {
      const res = await fetchStrategicLinks(
        fiscalYear.value as number,
        toOrgIdsInput(orgIds.value),
        exactOrgs?.value ?? false,
      )
      return requireData(res, 'โหลดความเชื่อมโยงยุทธศาสตร์ไม่สำเร็จ')
    },
    enabled: computed(() => (fiscalYear.value ?? 0) > 0 && (active?.value ?? true)),
  })
}
