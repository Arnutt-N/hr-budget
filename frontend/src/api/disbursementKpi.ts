import { apiFetch } from '@/composables/useApi'
import { appendOrgIdsParam, type OrgIdsInput } from '@/lib/orgHierarchyFilter'
import type { ApiResponse } from '@/types/api'
import type { DisbursementKpiResult, DisbursementKpiSettings, SaveDisbursementKpi } from '@/types/disbursement-kpi'

export async function fetchDisbursementKpiSettings(year: number): Promise<ApiResponse<DisbursementKpiSettings>> {
  return apiFetch<DisbursementKpiSettings>(`/disbursement-kpi?fiscal_year=${year}`)
}

export async function saveDisbursementKpiSettings(data: SaveDisbursementKpi): Promise<ApiResponse<DisbursementKpiSettings>> {
  return apiFetch<DisbursementKpiSettings>('/disbursement-kpi', { method: 'PUT', body: JSON.stringify(data) })
}

export async function fetchDisbursementKpi(
  year: number,
  orgIds?: OrgIdsInput,
  exactOrgs = false,
): Promise<ApiResponse<DisbursementKpiResult>> {
  const params = new URLSearchParams({ year: String(year) })
  appendOrgIdsParam(params, orgIds, exactOrgs)
  return apiFetch<DisbursementKpiResult>(`/dashboard/disbursement-kpi?${params.toString()}`)
}
