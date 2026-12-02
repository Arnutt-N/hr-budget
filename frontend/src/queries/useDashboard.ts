import { useQuery } from '@tanstack/vue-query'
import { fetchDashboardSummary, fetchMonthlyChart } from '@/api/dashboard'
import { requireData } from '@/composables/useApi'

const QUERY_KEY = ['dashboard'] as const

export function useDashboardSummary() {
  return useQuery({
    queryKey: [...QUERY_KEY, 'summary'],
    queryFn: async () => {
      const res = await fetchDashboardSummary()
      return requireData(res, 'โหลดข้อมูลแดชบอร์ดไม่สำเร็จ')
    },
  })
}

export function useMonthlyChart() {
  return useQuery({
    queryKey: [...QUERY_KEY, 'chart'],
    queryFn: async () => {
      const res = await fetchMonthlyChart()
      return requireData(res, 'โหลดข้อมูลกราฟไม่สำเร็จ')
    },
  })
}
