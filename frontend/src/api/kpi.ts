import { apiFetch, requireData } from '@/composables/useApi'
import { finiteNumber } from '@/lib/number'
import type { ApiResponse } from '@/types/api'
import type {
  KpiActual,
  KpiActualPayload,
  KpiDashboard,
  KpiDashboardRow,
  KpiDefinition,
  KpiDefinitionPayload,
  KpiLevel,
  KpiOwner,
  KpiOwnerPayload,
  KpiOwnershipRole,
  KpiSource,
  KpiStatus,
  KpiTarget,
  KpiTargetPayload,
  KpiVerifyPayload,
} from '@/types/kpi'

type Wire = Record<string, unknown>

const INVALID_PAYLOAD = 'ข้อมูล KPI ไม่ถูกต้อง'

function num(value: unknown): number {
  return finiteNumber(value) ?? 0
}

function numOrNull(value: unknown): number | null {
  return value === null || value === undefined ? null : finiteNumber(value)
}

function toOwner(raw: Wire): KpiOwner {
  return {
    kpi_target_id: num(raw.kpi_target_id),
    organization_id: num(raw.organization_id),
    org_name: typeof raw.org_name === 'string' ? raw.org_name : '',
    ownership_role: raw.ownership_role === 'lead' ? 'lead' : 'co_owner',
    sub_target_value: numOrNull(raw.sub_target_value),
    sub_target_note: typeof raw.sub_target_note === 'string' ? raw.sub_target_note : null,
  }
}

function toActual(raw: Wire): KpiActual {
  return {
    ...(raw as unknown as KpiActual),
    actual_value: num(raw.actual_value),
    achievement_rate: num(raw.achievement_rate),
    variance: num(raw.variance),
    ...(raw.target_value === undefined ? {} : { target_value: num(raw.target_value) }),
  }
}

function toTarget(raw: Wire): KpiTarget {
  const owners = Array.isArray(raw.owners)
    ? raw.owners.map((owner) => toOwner(owner as Wire))
    : undefined
  return {
    ...(raw as unknown as KpiTarget),
    target_value: num(raw.target_value),
    threshold_warning: numOrNull(raw.threshold_warning),
    threshold_critical: numOrNull(raw.threshold_critical),
    latest_actual: raw.latest_actual == null ? null : toActual(raw.latest_actual as Wire),
    ...(owners === undefined ? {} : { owners }),
  }
}

function toDashboardRow(raw: Wire): KpiDashboardRow {
  const target = toTarget(raw)
  return {
    ...target,
    owners: target.owners ?? [],
    latest_actual: target.latest_actual ?? null,
    achievement_rate: numOrNull(raw.achievement_rate),
    variance: numOrNull(raw.variance),
    status: (raw.status as KpiStatus | undefined) ?? 'pending',
    budget_execution_pct: numOrNull(raw.budget_execution_pct),
  }
}

function payloadObject(data: unknown): Wire {
  if (typeof data !== 'object' || data === null) {
    throw new Error(INVALID_PAYLOAD)
  }
  return data as Wire
}

/** Coerce selected owner drafts into the DTO's organization_ids rows. */
export interface KpiOwnerDraft {
  organization_id: number
  ownership_role: KpiOwnershipRole
  sub_target_value: string
  sub_target_note: string
}

export function buildOwnerPayload(rows: KpiOwnerDraft[]): KpiOwnerPayload[] {
  return rows.map((row) => ({
    organization_id: row.organization_id,
    ownership_role: row.ownership_role,
    sub_target_value: row.sub_target_value.trim() === '' ? null : row.sub_target_value.trim(),
    sub_target_note: row.sub_target_note.trim() === '' ? null : row.sub_target_note.trim(),
  }))
}

export interface KpiDefinitionFilters {
  fiscalYear?: number
  kpiLevel?: KpiLevel | null
  kpiSourceId?: number | null
}

export interface KpiTargetFilters {
  fiscalYear?: number
  kpiLevel?: KpiLevel | null
  kpiDefinitionId?: number | null
  orgId?: number | null
}

export interface KpiDashboardFilters {
  fiscalYear?: number
  kpiLevel?: KpiLevel | null
  quarter?: number | null
  orgId?: number | null
}

function filtersToParams(filters: Record<string, string | number | null | undefined>): string {
  const params = new URLSearchParams()
  for (const [key, value] of Object.entries(filters)) {
    if (value !== null && value !== undefined && value !== '') params.set(key, String(value))
  }
  const qs = params.toString()
  return qs === '' ? '' : `?${qs}`
}

export async function fetchKpiSources(): Promise<ApiResponse<KpiSource[]>> {
  return apiFetch<KpiSource[]>('/kpi/sources')
}

export async function fetchKpiDefinitions(
  filters: KpiDefinitionFilters = {},
): Promise<ApiResponse<KpiDefinition[]>> {
  const qs = filtersToParams({
    fiscal_year: filters.fiscalYear,
    kpi_level: filters.kpiLevel,
    kpi_source_id: filters.kpiSourceId,
  })
  return apiFetch<KpiDefinition[]>(`/kpi/definitions${qs}`)
}

export async function fetchKpiDefinition(id: number): Promise<ApiResponse<KpiDefinition>> {
  return apiFetch<KpiDefinition>(`/kpi/definitions/${id}`)
}

export async function createKpiDefinition(
  payload: KpiDefinitionPayload,
): Promise<ApiResponse<KpiDefinition>> {
  return apiFetch<KpiDefinition>('/kpi/definitions', {
    method: 'POST',
    body: JSON.stringify(payload),
  })
}

export async function updateKpiDefinition(
  id: number,
  payload: KpiDefinitionPayload,
): Promise<ApiResponse<KpiDefinition>> {
  return apiFetch<KpiDefinition>(`/kpi/definitions/${id}`, {
    method: 'PUT',
    body: JSON.stringify(payload),
  })
}

export async function deleteKpiDefinition(id: number): Promise<ApiResponse<void>> {
  return apiFetch<void>(`/kpi/definitions/${id}`, { method: 'DELETE' })
}

export async function fetchKpiTargets(
  filters: KpiTargetFilters = {},
): Promise<ApiResponse<KpiTarget[]>> {
  const qs = filtersToParams({
    fiscal_year: filters.fiscalYear,
    kpi_level: filters.kpiLevel,
    kpi_definition_id: filters.kpiDefinitionId,
    org_id: filters.orgId,
  })
  const res = await apiFetch<unknown>(`/kpi/targets${qs}`)
  const data = requireData(res, 'โหลดเป้าหมาย KPI ไม่สำเร็จ')
  if (!Array.isArray(data)) throw new Error(INVALID_PAYLOAD)
  return { ...res, data: data.map((row) => toTarget(row as Wire)) }
}

export async function fetchKpiTarget(id: number): Promise<ApiResponse<KpiTarget>> {
  const res = await apiFetch<unknown>(`/kpi/targets/${id}`)
  return { ...res, data: toTarget(payloadObject(requireData(res, 'โหลดเป้าหมาย KPI ไม่สำเร็จ'))) }
}

export async function createKpiTarget(
  payload: KpiTargetPayload,
): Promise<ApiResponse<KpiTarget>> {
  const res = await apiFetch<unknown>('/kpi/targets', {
    method: 'POST',
    body: JSON.stringify(payload),
  })
  return { ...res, data: toTarget(payloadObject(requireData(res, 'สร้างเป้าหมาย KPI ไม่สำเร็จ'))) }
}

export async function updateKpiTarget(
  id: number,
  payload: KpiTargetPayload,
): Promise<ApiResponse<KpiTarget>> {
  const res = await apiFetch<unknown>(`/kpi/targets/${id}`, {
    method: 'PUT',
    body: JSON.stringify(payload),
  })
  return { ...res, data: toTarget(payloadObject(requireData(res, 'แก้ไขเป้าหมาย KPI ไม่สำเร็จ'))) }
}

export async function deleteKpiTarget(id: number): Promise<ApiResponse<void>> {
  return apiFetch<void>(`/kpi/targets/${id}`, { method: 'DELETE' })
}

export async function fetchKpiActuals(
  filters: { fiscalYear?: number; kpiTargetId?: number } = {},
): Promise<ApiResponse<KpiActual[]>> {
  const qs = filtersToParams({
    fiscal_year: filters.fiscalYear,
    kpi_target_id: filters.kpiTargetId,
  })
  const res = await apiFetch<unknown>(`/kpi/actuals${qs}`)
  const data = requireData(res, 'โหลดผลการดำเนินงาน KPI ไม่สำเร็จ')
  if (!Array.isArray(data)) throw new Error(INVALID_PAYLOAD)
  return { ...res, data: data.map((row) => toActual(row as Wire)) }
}

export async function createKpiActual(
  payload: KpiActualPayload,
): Promise<ApiResponse<{ id: number }>> {
  return apiFetch<{ id: number }>('/kpi/actuals', {
    method: 'POST',
    body: JSON.stringify(payload),
  })
}

export async function verifyKpiActual(
  id: number,
  payload: KpiVerifyPayload,
): Promise<ApiResponse<{ id: number; verified: boolean }>> {
  return apiFetch<{ id: number; verified: boolean }>(`/kpi/actuals/${id}/verify`, {
    method: 'PUT',
    body: JSON.stringify(payload),
  })
}

export async function fetchKpiDashboard(
  filters: KpiDashboardFilters = {},
): Promise<ApiResponse<KpiDashboard>> {
  const qs = filtersToParams({
    fiscal_year: filters.fiscalYear,
    kpi_level: filters.kpiLevel,
    quarter: filters.quarter,
    org_id: filters.orgId,
  })
  const res = await apiFetch<unknown>(`/kpi/dashboard${qs}`)
  const raw = payloadObject(requireData(res, 'โหลดข้อมูล KPI ไม่สำเร็จ'))
  const rows = Array.isArray(raw.rows) ? raw.rows.map((row) => toDashboardRow(row as Wire)) : []
  const summary = payloadObject(raw.summary ?? {})
  return {
    ...res,
    data: {
      ...(raw as unknown as KpiDashboard),
      rows,
      summary: {
        on_track: num(summary.on_track),
        warning: num(summary.warning),
        critical: num(summary.critical),
        pending: num(summary.pending),
        exceeded: num(summary.exceeded),
      },
    },
  }
}
