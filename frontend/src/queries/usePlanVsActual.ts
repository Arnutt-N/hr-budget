import { useQuery } from '@tanstack/vue-query'
import { computed, type Ref } from 'vue'
import { fetchPlanVsActualHierarchy, fetchPlanVsActualSummary } from '@/api/planVsActual'
import { orgIdsQueryKey } from '@/lib/orgHierarchyFilter'
import type { PlanVsActualQueryParams } from '@/types/plan-vs-actual'
import { requireData } from '@/composables/useApi'

const QUERY_KEY = ['plan-vs-actual'] as const

function normalizeOrgIds(org?: number | readonly number[] | null): number[] {
  if (Array.isArray(org)) return [...org]
  return typeof org === 'number' && org > 0 ? [org] : []
}

function params(
  fiscalYear: Ref<number | undefined>,
  orgIds: Ref<number | readonly number[] | null>,
  asOfDate: Ref<string | null>,
  planId?: Ref<number | null>,
  exactOrgs?: Ref<boolean>,
): PlanVsActualQueryParams {
  const normalized = normalizeOrgIds(orgIds.value)
  return {
    fiscal_year: fiscalYear.value as number,
    org_ids: normalized.length > 0 ? normalized : null,
    exact_orgs: exactOrgs?.value,
    plan_id: planId?.value ?? null,
    as_of_date: asOfDate.value,
  }
}

export function usePlanVsActualSummary(
  fiscalYear: Ref<number | undefined>,
  orgIds: Ref<number | readonly number[] | null>,
  asOfDate: Ref<string | null>,
  exactOrgs?: Ref<boolean>,
) {
  return useQuery({
    queryKey: computed(() => [
      ...QUERY_KEY,
      'summary',
      fiscalYear.value,
      orgIdsQueryKey(normalizeOrgIds(orgIds.value), exactOrgs?.value),
      asOfDate.value,
    ]),
    queryFn: async () => {
      const res = await fetchPlanVsActualSummary(params(fiscalYear, orgIds, asOfDate, undefined, exactOrgs))
      return requireData(res, 'โหลดรายงานแผนเทียบผลเบิกจ่ายไม่สำเร็จ')
    },
    enabled: computed(() => (fiscalYear.value ?? 0) > 0),
  })
}

export function usePlanVsActualHierarchy(
  fiscalYear: Ref<number | undefined>,
  orgIds: Ref<number | readonly number[] | null>,
  asOfDate: Ref<string | null>,
  planId?: Ref<number | null>,
  exactOrgs?: Ref<boolean>,
) {
  return useQuery({
    queryKey: computed(() => [
      ...QUERY_KEY,
      'hierarchy',
      fiscalYear.value,
      orgIdsQueryKey(normalizeOrgIds(orgIds.value), exactOrgs?.value),
      planId?.value ?? null,
      asOfDate.value,
    ]),
    queryFn: async () => {
      const res = await fetchPlanVsActualHierarchy(params(fiscalYear, orgIds, asOfDate, planId, exactOrgs))
      return requireData(res, 'โหลดโครงสร้างแผนเทียบผลเบิกจ่ายไม่สำเร็จ')
    },
    enabled: computed(() => (fiscalYear.value ?? 0) > 0),
  })
}
