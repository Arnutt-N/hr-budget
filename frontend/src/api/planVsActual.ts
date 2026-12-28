import { apiFetch } from '@/composables/useApi'
import { apiUrl } from '@/api/base'
import { appendOrgIdsParam } from '@/lib/orgHierarchyFilter'
import type { ApiResponse } from '@/types/api'
import type {
  PlanVsActualHierarchy,
  PlanVsActualQueryParams,
  PlanVsActualSummary,
} from '@/types/plan-vs-actual'

function queryString(params: PlanVsActualQueryParams): string {
  const search = new URLSearchParams({ fiscal_year: String(params.fiscal_year) })
  if (params.org_ids && params.org_ids.length > 0) {
    appendOrgIdsParam(search, [...params.org_ids], params.exact_orgs)
  } else if (params.org_id) {
    search.set('org_id', String(params.org_id))
  }
  if (params.plan_id) search.set('plan_id', String(params.plan_id))
  if (params.as_of_date) search.set('as_of_date', params.as_of_date)
  return search.toString()
}

export async function fetchPlanVsActualSummary(
  params: PlanVsActualQueryParams,
): Promise<ApiResponse<PlanVsActualSummary>> {
  return apiFetch<PlanVsActualSummary>(`/plan-vs-actual/summary?${queryString(params)}`)
}

export async function fetchPlanVsActualHierarchy(
  params: PlanVsActualQueryParams,
): Promise<ApiResponse<PlanVsActualHierarchy>> {
  return apiFetch<PlanVsActualHierarchy>(`/plan-vs-actual/hierarchy?${queryString(params)}`)
}

/**
 * Direct download URL for the xlsx export. Mirrors executionExportUrl: the
 * httpOnly auth cookie rides along on the same-origin GET, so a plain anchor
 * authenticates without JS reading the token.
 */
export function planVsActualExportUrl(params: PlanVsActualQueryParams): string {
  return `${apiUrl('/plan-vs-actual/export')}?${queryString(params)}`
}
