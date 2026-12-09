import { useQuery } from '@tanstack/vue-query'
import { computed, type Ref } from 'vue'
import { fetchComparison, fetchForecast, fetchRequestVsApproved } from '@/api/analytics'
import type { ComparisonDimension } from '@/types/analytics'
import type { BudgetDataSource } from '@/types/budget-snapshot'
import { requireData } from '@/composables/useApi'

const QUERY_KEY = ['analytics'] as const

/**
 * Comparison report. `active` lets the page gate the query to the visible tab
 * (lazy per-tab fetch) — folded into `enabled` alongside the year guard.
 */
export function useComparison(
  year: Ref<number | undefined>,
  dimension: Ref<ComparisonDimension>,
  active: Ref<boolean>,
  source?: Ref<BudgetDataSource | undefined>,
) {
  return useQuery({
    queryKey: computed(() => [
      ...QUERY_KEY,
      'comparison',
      year.value,
      dimension.value,
      source?.value ?? null,
    ]),
    queryFn: async () => {
      const res = await fetchComparison(year.value as number, dimension.value, source?.value)
      return requireData(res, 'โหลดข้อมูลเปรียบเทียบไม่สำเร็จ')
    },
    enabled: computed(() => active.value && !!year.value),
  })
}

export function useForecast(
  year: Ref<number | undefined>,
  active: Ref<boolean>,
  source?: Ref<BudgetDataSource | undefined>,
) {
  return useQuery({
    queryKey: computed(() => [...QUERY_KEY, 'forecast', year.value, source?.value ?? null]),
    queryFn: async () => {
      const res = await fetchForecast(year.value as number, source?.value)
      return requireData(res, 'โหลดข้อมูล Forecast ไม่สำเร็จ')
    },
    enabled: computed(() => active.value && !!year.value),
  })
}

export function useRequestVsApproved(year: Ref<number | undefined>, active: Ref<boolean>) {
  return useQuery({
    queryKey: computed(() => [...QUERY_KEY, 'request-vs-approved', year.value]),
    queryFn: async () => {
      const res = await fetchRequestVsApproved(year.value as number)
      return requireData(res, 'โหลดข้อมูลคำขอ vs อนุมัติไม่สำเร็จ')
    },
    enabled: computed(() => active.value && !!year.value),
  })
}
