import { useMutation, useQuery, useQueryClient } from '@tanstack/vue-query'
import { computed, type Ref } from 'vue'
import { fetchExecutionReport, fetchExecutionYears, updateDefaultBudgetView } from '@/api/budgetExecution'
import { requireData } from '@/composables/useApi'
import type { BudgetDataSource } from '@/types/budget-snapshot'
import type { BudgetView } from '@/types/budget-execution'

const QUERY_KEY = ['budget-execution'] as const

export function useExecutionReport(
  year: Ref<number | undefined>,
  org: Ref<number | null>,
  asOfDate?: Ref<string | null>,
  source?: Ref<BudgetDataSource | undefined>,
  view?: Ref<BudgetView | null>,
) {
  return useQuery({
    queryKey: computed(() => [
      ...QUERY_KEY,
      'report',
      year.value,
      org.value,
      asOfDate?.value ?? null,
      source?.value ?? null,
      view?.value ?? null,
    ]),
    queryFn: async () => {
      const res = await fetchExecutionReport(year.value, org.value, asOfDate?.value, source?.value, view?.value)
      return requireData(res, 'โหลดรายงานไม่สำเร็จ')
    },
    enabled: computed(() => !!year.value),
  })
}

export function useUpdateDefaultBudgetView() {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: async (view: BudgetView) =>
      requireData(await updateDefaultBudgetView(view), 'บันทึกค่าเริ่มต้นไม่สำเร็จ'),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: [...QUERY_KEY, 'report'] }),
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
