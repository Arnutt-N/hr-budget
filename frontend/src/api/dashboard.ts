import { apiFetch } from '@/composables/useApi'
import { appendOrgIdsParam, type OrgIdsInput } from '@/lib/orgHierarchyFilter'
import type { ApiResponse } from '@/types/api'
import type { BudgetDataSource } from '@/types/budget-snapshot'
import type { DashboardSummary, ExpenseTypeBreakdown, MonthlyChart } from '@/types/dashboard'

export async function fetchDashboardSummary(
  year?: number,
  source?: BudgetDataSource,
  orgIds?: OrgIdsInput,
  exactOrgs = false,
): Promise<ApiResponse<DashboardSummary>> {
  const params = new URLSearchParams()
  if (year) params.set('year', String(year))
  if (source) params.set('source', source)
  appendOrgIdsParam(params, orgIds, exactOrgs)
  const qs = params.toString()
  return apiFetch<DashboardSummary>(`/dashboard/summary${qs ? `?${qs}` : ''}`)
}

export async function fetchMonthlyChart(
  year?: number,
  source?: BudgetDataSource,
  orgIds?: OrgIdsInput,
  exactOrgs = false,
): Promise<ApiResponse<MonthlyChart>> {
  const params = new URLSearchParams()
  if (year) params.set('year', String(year))
  if (source) params.set('source', source)
  appendOrgIdsParam(params, orgIds, exactOrgs)
  const qs = params.toString()
  return apiFetch<MonthlyChart>(`/dashboard/chart-data${qs ? `?${qs}` : ''}`)
}

export async function fetchExpenseTypes(
  year: number,
  orgIds?: OrgIdsInput,
  exactOrgs = false,
): Promise<ApiResponse<ExpenseTypeBreakdown>> {
  const params = new URLSearchParams({ year: String(year) })
  appendOrgIdsParam(params, orgIds, exactOrgs)
  return apiFetch<ExpenseTypeBreakdown>(`/dashboard/expense-types?${params.toString()}`)
}
