import { apiFetch } from '@/composables/useApi'
import type { ApiResponse } from '@/types/api'
import type { BudgetDataSource } from '@/types/budget-snapshot'
import type { DashboardSummary, MonthlyChart } from '@/types/dashboard'

export async function fetchDashboardSummary(
  year?: number,
  source?: BudgetDataSource,
): Promise<ApiResponse<DashboardSummary>> {
  const params = new URLSearchParams()
  if (year) params.set('year', String(year))
  if (source) params.set('source', source)
  const qs = params.toString()
  return apiFetch<DashboardSummary>(`/dashboard/summary${qs ? `?${qs}` : ''}`)
}

export async function fetchMonthlyChart(
  year?: number,
  source?: BudgetDataSource,
): Promise<ApiResponse<MonthlyChart>> {
  const params = new URLSearchParams()
  if (year) params.set('year', String(year))
  if (source) params.set('source', source)
  const qs = params.toString()
  return apiFetch<MonthlyChart>(`/dashboard/chart-data${qs ? `?${qs}` : ''}`)
}
