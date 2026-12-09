import { useQuery } from '@tanstack/vue-query'
import { computed, type Ref } from 'vue'
import { fetchLatestSnapshot, fetchSnapshotDates } from '@/api/budgetSnapshots'
import { requireData } from '@/composables/useApi'

const QUERY_KEY = ['budget-snapshots'] as const

/** Close-of-period dates (YYYY-MM-DD) for the fiscal year. */
export function useSnapshotDates(year: Ref<number | undefined>) {
  return useQuery({
    queryKey: computed(() => [...QUERY_KEY, 'dates', year.value ?? null]),
    queryFn: async () => {
      const res = await fetchSnapshotDates(year.value as number)
      return requireData(res, 'โหลดรายการวันที่ปิดงวดไม่สำเร็จ')
    },
    enabled: computed(() => !!year.value),
  })
}

/** Latest org_total snapshot summary + monthly series at (or before) a date. */
export function useLatestSnapshot(
  year: Ref<number | undefined>,
  asOfDate: Ref<string | null>,
) {
  return useQuery({
    queryKey: computed(() => [...QUERY_KEY, 'latest', year.value ?? null, asOfDate.value]),
    queryFn: async () => {
      const res = await fetchLatestSnapshot(year.value as number, asOfDate.value)
      return requireData(res, 'โหลดข้อมูลผลเบิกจ่ายสะสมไม่สำเร็จ')
    },
    enabled: computed(() => !!year.value),
  })
}
