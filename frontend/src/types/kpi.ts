/**
 * KPI module contracts — mirror KpiRepository/KpiService payloads and the
 * DTOs (CreateKpiDefinitionDto, UpsertKpiTargetDto, RecordKpiActualDto,
 * VerifyKpiActualDto). Field names stay snake_case to match the JSON envelope.
 * Money/percent fields are normalized to numbers at the API boundary
 * (api/kpi.ts) because MySQL DECIMAL arrives as JSON strings.
 */

export type KpiStatus = 'achieved' | 'warning' | 'critical' | 'pending' | 'exceeded'
export type KpiLevel = 'ministry_goal' | 'agency_goal' | 'output_project' | 'activity'
export type KpiIndicatorCategory = 'quantity' | 'quality'
export type KpiPeriodType = 'yearly' | 'quarterly' | 'monthly' | 'weekly'
export type KpiOwnershipRole = 'lead' | 'co_owner'

export interface KpiSource {
  id: number
  code: string
  name_th: string
  name_en: string | null
  description: string | null
  is_system: number
  sort_order: number
  is_active: number
}

export interface KpiDefinition {
  id: number
  kpi_source_id: number
  code: string
  name_th: string
  name_en: string | null
  description: string | null
  metric_type: string
  calculation_method: string | null
  unit: string | null
  has_target: number
  target_type: string
  display_format: string | null
  color_good: string | null
  color_warning: string | null
  color_bad: string | null
  icon: string | null
  fiscal_year: number
  sort_order: number
  is_active: number
  kpi_level: KpiLevel
  indicator_category: KpiIndicatorCategory
  service_goal_text: string | null
  source_code: string
  source_name: string
  created_at?: string | null
  updated_at?: string | null
}

/** Body for POST/PUT /kpi/definitions — CreateKpiDefinitionDto field-for-field. */
export interface KpiDefinitionPayload {
  kpi_source_id: number
  code: string
  name_th: string
  fiscal_year: number
  name_en?: string | null
  description?: string | null
  metric_type?: string
  calculation_method?: string | null
  unit?: string | null
  has_target?: boolean
  target_type?: string
  display_format?: string | null
  color_good?: string | null
  color_warning?: string | null
  color_bad?: string | null
  icon?: string | null
  sort_order?: number
  is_active?: boolean
  kpi_level?: KpiLevel
  indicator_category?: KpiIndicatorCategory
  service_goal_text?: string | null
}

/** One row of kpi_target_organizations joined with the org name. */
export interface KpiOwner {
  kpi_target_id: number
  organization_id: number
  org_name: string
  ownership_role: KpiOwnershipRole
  sub_target_value: number | null
  sub_target_note: string | null
}

export interface KpiActual {
  id: number
  kpi_target_id: number
  actual_value: number
  recorded_date: string
  achievement_rate: number
  variance: number
  status: KpiStatus
  supporting_data: Record<string, unknown> | null
  source_reference: string | null
  remarks: string | null
  verified_by: number | null
  verified_at: string | null
  verification_notes: string | null
  created_by: number | null
  created_at?: string | null
  updated_at?: string | null
  // Joined columns (GET /kpi/actuals)
  fiscal_year?: number
  period_type?: KpiPeriodType
  period_value?: number | null
  target_value?: number
  kpi_code?: string
  kpi_name_th?: string
}

export interface KpiTarget {
  id: number
  kpi_definition_id: number
  budget_line_item_id: number | null
  budget_type_id: number | null
  plan_id: number | null
  project_id: number | null
  activity_id: number | null
  organization_id: number | null
  fiscal_year: number
  period_type: KpiPeriodType
  period_value: number | null
  period_start_date: string | null
  period_end_date: string | null
  target_value: number
  threshold_warning: number | null
  threshold_critical: number | null
  notes: string | null
  is_active: number
  // Definition columns joined by KpiRepository
  kpi_code: string
  kpi_name_th: string
  kpi_name_en: string | null
  metric_type: string
  unit: string | null
  kpi_level: KpiLevel
  indicator_category: KpiIndicatorCategory
  service_goal_text: string | null
  display_format?: string | null
  color_good?: string | null
  color_warning?: string | null
  color_bad?: string | null
  /** Present on list rows only; GET /kpi/targets/{id} omits them. */
  has_target?: number
  kpi_source_id?: number
  /** Present on GET /kpi/targets/{id} and dashboard rows. */
  owners?: KpiOwner[]
  latest_actual?: KpiActual | null
}

/** One owner entry of an UpsertKpiTargetDto payload. */
export interface KpiOwnerPayload {
  organization_id: number
  ownership_role: KpiOwnershipRole
  sub_target_value: string | null
  sub_target_note: string | null
}

/** Body for POST/PUT /kpi/targets — UpsertKpiTargetDto field-for-field. */
export interface KpiTargetPayload {
  kpi_definition_id: number
  fiscal_year: number
  target_value: string
  period_type: KpiPeriodType
  period_value?: number | null
  period_start_date?: string | null
  period_end_date?: string | null
  threshold_warning?: string | null
  threshold_critical?: string | null
  budget_line_item_id?: number | null
  budget_type_id?: number | null
  plan_id?: number | null
  project_id?: number | null
  activity_id?: number | null
  notes?: string | null
  is_active?: boolean
  organization_ids: KpiOwnerPayload[]
}

/** Body for POST /kpi/actuals — RecordKpiActualDto field-for-field. */
export interface KpiActualPayload {
  kpi_target_id: number
  actual_value: string
  recorded_date: string
  supporting_data?: Record<string, unknown> | null
  source_reference?: string | null
  remarks?: string | null
}

/** Body for PUT /kpi/actuals/{id}/verify — VerifyKpiActualDto field-for-field. */
export interface KpiVerifyPayload {
  verified: boolean
  verification_notes?: string | null
}

export interface KpiDashboardSummary {
  on_track: number
  warning: number
  critical: number
  pending: number
  exceeded: number
}

export interface KpiDashboardRow extends KpiTarget {
  owners: KpiOwner[]
  latest_actual: KpiActual | null
  achievement_rate: number | null
  variance: number | null
  status: KpiStatus
  budget_execution_pct: number | null
}

export interface KpiDashboard {
  fiscal_year: number
  scope: 'all' | 'subtree'
  kpi_level: KpiLevel | null
  quarter: number | null
  org_id: number | null
  data_source: 'snapshot' | 'none'
  as_of_date: string | null
  rows: KpiDashboardRow[]
  summary: KpiDashboardSummary
}
