import { apiFetch } from '@/composables/useApi'
import { apiUrl } from '@/api/base'
import { appendOrgIdsParam } from '@/lib/orgHierarchyFilter'
import type { ApiResponse } from '@/types/api'
import type { BudgetDataSource } from '@/types/budget-snapshot'
import type { BudgetView, ExecutionReport, ExecutionYear } from '@/types/budget-execution'

function appendBudgetExecutionOrgParams(
  params: URLSearchParams,
  org?: number | readonly number[] | null,
  exactOrgs?: boolean,
): void {
  if (typeof org === 'number') {
    if (org > 0) params.set('org', String(org))
    return
  }
  if (Array.isArray(org)) {
    appendOrgIdsParam(params, [...org], exactOrgs)
  }
}

export async function fetchExecutionReport(
  year?: number,
  org?: number | readonly number[] | null,
  asOfDate?: string | null,
  source?: BudgetDataSource,
  view?: BudgetView | null,
  exactOrgs?: boolean,
): Promise<ApiResponse<ExecutionReport>> {
  const params = new URLSearchParams()
  if (year) params.set('year', String(year))
  appendBudgetExecutionOrgParams(params, org, exactOrgs)
  if (asOfDate) params.set('as_of_date', asOfDate)
  if (source) params.set('source', source)
  if (view) params.set('view', view)
  const qs = params.toString()
  return apiFetch<ExecutionReport>(`/budget-execution${qs ? `?${qs}` : ''}`)
}

export async function fetchExecutionYears(): Promise<ApiResponse<ExecutionYear[]>> {
  return apiFetch<ExecutionYear[]>(`/budget-execution/years`)
}

/** Admin only: the view the report opens with, for everyone. */
export async function updateDefaultBudgetView(view: BudgetView): Promise<ApiResponse<{ default_view: BudgetView }>> {
  return apiFetch<{ default_view: BudgetView }>('/budget-execution/default-view', {
    method: 'PUT',
    body: JSON.stringify({ view }),
  })
}

/**
 * Direct download URL for the xlsx export. Mirrors vaultFileDownloadUrl: the
 * httpOnly auth cookie rides along on the same-origin GET, so a plain anchor /
 * window.open authenticates without JS reading the token.
 */
export function executionExportUrl(
  year: number,
  org?: number | readonly number[] | null,
  asOfDate?: string | null,
  source?: BudgetDataSource,
  view?: BudgetView | null,
  exactOrgs?: boolean,
): string {
  const params = new URLSearchParams({ year: String(year) })
  appendBudgetExecutionOrgParams(params, org, exactOrgs)
  if (asOfDate) params.set('as_of_date', asOfDate)
  if (source) params.set('source', source)
  if (view) params.set('view', view)
  return `${apiUrl('/budget-execution/export')}?${params.toString()}`
}
