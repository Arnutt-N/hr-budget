import { useQuery } from '@tanstack/vue-query'
import { computed, type Ref } from 'vue'
import { fetchPlanVsActualHierarchy, fetchPlanVsActualSummary } from '@/api/planVsActual'
import type { PlanVsActualQueryParams } from '@/types/plan-vs-actual'
import { requireData } from '@/composables/useApi'

const QUERY_KEY = ['plan-vs-actual'] as const

function params(
  fiscalYear: Ref<number | undefined>,
  orgId: Ref<number | null>,
  asOfDate: Ref<string | null>,
  planId?: Ref<number | null>,
): PlanVsActualQueryParams {
  return {
    fiscal_year: fiscalYear.value as number,
    org_id: orgId.value,
    plan_id: planId?.value ?? null,
    as_of_date: asOfDate.value,
  }
}

export function usePlanVsActualSummary(
  fiscalYear: Ref<number | undefined>,
  orgId: Ref<number | null>,
  asOfDate: Ref<string | null>,
) {
  return useQuery({
    queryKey: computed(() => [...QUERY_KEY, 'summary', fiscalYear.value, orgId.value, asOfDate.value]),
    queryFn: async () => {
      const res = await fetchPlanVsActualSummary(params(fiscalYear, orgId, asOfDate))
      return requireData(res, 'โหลดรายงานแผนเทียบผลเบิกจ่ายไม่สำเร็จ')
    },
    enabled: computed(() => (fiscalYear.value ?? 0) > 0),
  })
}

export function usePlanVsActualHierarchy(
  fiscalYear: Ref<number | undefined>,
  orgId: Ref<number | null>,
  asOfDate: Ref<string | null>,
  planId?: Ref<number | null>,
) {
  return useQuery({
    queryKey: computed(() => [
      ...QUERY_KEY,
      'hierarchy',
      fiscalYear.value,
      orgId.value,
      planId?.value ?? null,
      asOfDate.value,
    ]),
    queryFn: async () => {
      const res = await fetchPlanVsActualHierarchy(params(fiscalYear, orgId, asOfDate, planId))
      return requireData(res, 'โหลดโครงสร้างแผนเทียบผลเบิกจ่ายไม่สำเร็จ')
    },
    enabled: computed(() => (fiscalYear.value ?? 0) > 0),
  })
}
