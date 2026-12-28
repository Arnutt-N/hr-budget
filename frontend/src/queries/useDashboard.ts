import { useQuery } from '@tanstack/vue-query'
import { computed, type Ref } from 'vue'
import { fetchDashboardSummary, fetchExpenseTypes, fetchMonthlyChart } from '@/api/dashboard'
import { requireData } from '@/composables/useApi'
import { orgIdsQueryKey, type OrgIdsInput } from '@/lib/orgHierarchyFilter'
import type { BudgetDataSource } from '@/types/budget-snapshot'

const QUERY_KEY = ['dashboard'] as const

export function useDashboardSummary(
  year?: Ref<number | undefined>,
  source?: Ref<BudgetDataSource | undefined>,
  orgIds?: Ref<OrgIdsInput>,
  exactOrgs?: Ref<boolean>,
) {
  return useQuery({
    queryKey: computed(() => [
      ...QUERY_KEY,
      'summary',
      year?.value ?? null,
      source?.value ?? null,
      orgIdsQueryKey(orgIds?.value, exactOrgs?.value ?? false),
    ]),
    queryFn: async () => {
      const res = await fetchDashboardSummary(
        year?.value,
        source?.value,
        orgIds?.value,
        exactOrgs?.value ?? false,
      )
      return requireData(res, 'โหลดข้อมูลแดชบอร์ดไม่สำเร็จ')
    },
  })
}

export function useMonthlyChart(
  year?: Ref<number | undefined>,
  source?: Ref<BudgetDataSource | undefined>,
  orgIds?: Ref<OrgIdsInput>,
  exactOrgs?: Ref<boolean>,
) {
  return useQuery({
    queryKey: computed(() => [
      ...QUERY_KEY,
      'chart',
      year?.value ?? null,
      source?.value ?? null,
      orgIdsQueryKey(orgIds?.value, exactOrgs?.value ?? false),
    ]),
    queryFn: async () => {
      const res = await fetchMonthlyChart(
        year?.value,
        source?.value,
        orgIds?.value,
        exactOrgs?.value ?? false,
      )
      return requireData(res, 'โหลดข้อมูลกราฟไม่สำเร็จ')
    },
  })
}

export function useExpenseTypes(
  year: Ref<number | undefined>,
  orgIds: Ref<OrgIdsInput>,
  exactOrgs?: Ref<boolean>,
) {
  return useQuery({
    queryKey: computed(() => [
      ...QUERY_KEY,
      'expense-types',
      year.value ?? null,
      orgIdsQueryKey(orgIds.value, exactOrgs?.value ?? false),
    ]),
    queryFn: async () => {
      const res = await fetchExpenseTypes(
        year.value as number,
        orgIds.value,
        exactOrgs?.value ?? false,
      )
      return requireData(res, 'โหลดข้อมูลแยกประเภทงบไม่สำเร็จ')
    },
    enabled: computed(() => (year.value ?? 0) > 0),
  })
}
