import { useQuery } from '@tanstack/vue-query'
import { computed, type Ref } from 'vue'
import { fetchExecutionReport, fetchExecutionYears } from '@/api/budgetExecution'
import { requireData } from '@/composables/useApi'

const QUERY_KEY = ['budget-execution'] as const

export function useExecutionReport(year: Ref<number | undefined>, org: Ref<number | null>) {
  return useQuery({
    queryKey: computed(() => [...QUERY_KEY, 'report', year.value, org.value]),
    queryFn: async () => {
      const res = await fetchExecutionReport(year.value, org.value)
      return requireData(res, 'โหลดรายงานไม่สำเร็จ')
    },
    enabled: computed(() => !!year.value),
  })
}

export function useExecutionYears() {
  return useQuery({
    queryKey: [...QUERY_KEY, 'years'],
    queryFn: async () => {
      const res = await fetchExecutionYears()
      return requireData(res, 'โหลดปีงบประมาณไม่สำเร็จ')
    },
  })
}
