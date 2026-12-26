import { useQuery } from '@tanstack/vue-query'
import { computed, type Ref } from 'vue'
import { fetchDashboardSummary, fetchExpenseTypes, fetchMonthlyChart } from '@/api/dashboard'
import { requireData } from '@/composables/useApi'
import type { BudgetDataSource } from '@/types/budget-snapshot'

const QUERY_KEY = ['dashboard'] as const

export function useDashboardSummary(
  year?: Ref<number | undefined>,
  source?: Ref<BudgetDataSource | undefined>,
  orgId?: Ref<number | null | undefined>,
) {
  return useQuery({
    queryKey: computed(() => [
      ...QUERY_KEY,
      'summary',
      year?.value ?? null,
      source?.value ?? null,
      orgId?.value ?? null,
    ]),
    queryFn: async () => {
      const res = await fetchDashboardSummary(year?.value, source?.value, orgId?.value)
      return requireData(res, 'โหลดข้อมูลแดชบอร์ดไม่สำเร็จ')
    },
  })
}

export function useMonthlyChart(
  year?: Ref<number | undefined>,
  source?: Ref<BudgetDataSource | undefined>,
  orgId?: Ref<number | null | undefined>,
) {
  return useQuery({
    queryKey: computed(() => [
      ...QUERY_KEY,
      'chart',
      year?.value ?? null,
      source?.value ?? null,
      orgId?.value ?? null,
    ]),
    queryFn: async () => {
      const res = await fetchMonthlyChart(year?.value, source?.value, orgId?.value)
      return requireData(res, 'โหลดข้อมูลกราฟไม่สำเร็จ')
    },
  })
}

export function useExpenseTypes(year: Ref<number | undefined>, orgId: Ref<number | null>) {
  return useQuery({
    queryKey: computed(() => [...QUERY_KEY, 'expense-types', year.value ?? null, orgId.value]),
    queryFn: async () => {
      const res = await fetchExpenseTypes(year.value as number, orgId.value)
      return requireData(res, 'โหลดข้อมูลแยกประเภทงบไม่สำเร็จ')
    },
    enabled: computed(() => (year.value ?? 0) > 0),
  })
}
