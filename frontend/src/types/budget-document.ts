/**
 * PR 3D budget-document contracts — mirror the PR 3A services
 * (QuarterlyPlanService, CommitmentService, MtefService, StrategicService).
 *
 * MySQL DECIMAL columns arrive as JSON strings, so every amount is normalized
 * to a number in api/budgetDocuments.ts before it reaches a page (AGENTS.md).
 */

import type { BudgetDataSource } from './budget-snapshot'

export type ExecutionStatus = 'on_track' | 'warning' | 'behind'
export type BudgetSource = 'budgetary' | 'non_budgetary'
export type CommitmentStatus = 'ongoing' | 'new' | 'waitlist'
export type ScheduleType = 'prior_allocated' | 'current_fy' | 'future_committed'
export type ProjectionType = 'actual_prior' | 'approved_act' | 'forward_estimate'
export type FundMetric =
  | 'opening_balance'
  | 'revenue'
  | 'expenditure'
  | 'closing_balance'
  | 'co_funding'
export type StrategicNodeType = 'national_strategy' | 'master_plan' | 'allocation_strategy'

// ---- quarterly plans ------------------------------------------------------

export interface QuarterlyPlan {
  id: number
  fiscal_year: number
  organization_id: number
  plan_id: number
  project_id: number | null
  activity_id: number | null
  expense_type_id: number | null
  q1_amount: number
  q2_amount: number
  q3_amount: number
  q4_amount: number
  total_amount: number
  source_doc_ref: string | null
  org_name: string
  plan_name: string | null
}

export interface QuarterlyPlanPayload {
  fiscal_year: number
  organization_id: number
  plan_id: number
  project_id?: number | null
  activity_id?: number | null
  expense_type_id?: number | null
  q1_amount: number
  q2_amount: number
  q3_amount: number
  q4_amount: number
  total_amount?: number | null
  source_doc_ref?: string | null
}

export interface QuarterlyPlanFilters {
  fiscal_year: number
  org_id?: number | null
  plan_id?: number | null
}

export interface QuarterlyVsActualQuarter {
  quarter: number
  label: string
  plan_amount: number
  actual_disbursed: number
  budget: number
  execution_pct: number
  status: ExecutionStatus
}

export interface QuarterlyVsActualTotals {
  plan_amount: number
  actual_disbursed: number
  execution_pct: number
  status: ExecutionStatus
}

export interface QuarterlyVsActual {
  fiscal_year: number
  organization_id: number | null
  data_source: BudgetDataSource
  as_of_date: string | null
  quarters: QuarterlyVsActualQuarter[]
  totals: QuarterlyVsActualTotals
}

// ---- commitments ----------------------------------------------------------

export interface CommitmentSchedule {
  id: number
  schedule_fiscal_year: number
  schedule_type: ScheduleType
  amount: number
}

export interface CommitmentScheduleInput {
  schedule_fiscal_year: number
  schedule_type: ScheduleType
  amount: number
}

export interface Commitment {
  id: number
  fiscal_year: number
  organization_id: number
  plan_id: number | null
  project_id: number | null
  activity_id: number | null
  expense_type_id: number | null
  item_name: string
  commitment_status: CommitmentStatus
  budget_source: BudgetSource
  total_ceiling: number
  quantity: number | null
  unit: string | null
  unit_price: number | null
  province_id: number | null
  district_id: number | null
  location_detail: string | null
  start_fiscal_year: number | null
  end_fiscal_year: number | null
  source_doc_ref: string | null
  remarks: string | null
  org_name: string
  plan_name: string | null
  schedules: CommitmentSchedule[]
}

export interface CommitmentPayload {
  fiscal_year: number
  organization_id: number
  plan_id?: number | null
  project_id?: number | null
  activity_id?: number | null
  expense_type_id?: number | null
  item_name: string
  commitment_status: CommitmentStatus
  budget_source: BudgetSource
  total_ceiling: number
  quantity?: number | null
  unit?: string | null
  unit_price?: number | null
  province_id?: number | null
  district_id?: number | null
  location_detail?: string | null
  start_fiscal_year?: number | null
  end_fiscal_year?: number | null
  source_doc_ref?: string | null
  remarks?: string | null
  schedules: CommitmentScheduleInput[]
}

export interface CommitmentFilters {
  fiscal_year: number
  org_id?: number | null
  status?: CommitmentStatus | null
  budget_source?: BudgetSource | null
  province_id?: number | null
}

export interface CommitmentSummaryRow {
  schedule_fiscal_year: number
  schedule_type: ScheduleType
  commitment_count: number
  total_amount: number
}

export interface CommitmentSummary {
  fiscal_year: number
  organization_id: number | null
  rows: CommitmentSummaryRow[]
}

// ---- MTEF + outside-budget funds -----------------------------------------

export interface MtefRow {
  target_fiscal_year: number
  projection_type: ProjectionType
  budget_source: BudgetSource
  row_count: number
  total_amount: number
}

export interface MtefSummary {
  base_fiscal_year: number
  organization_id: number | null
  rows: MtefRow[]
}

export interface MtefByAgencyRow {
  organization_id: number
  org_name: string
  target_fiscal_year: number
  total_amount: number
}

export interface MtefByAgency {
  base_fiscal_year: number
  rows: MtefByAgencyRow[]
}

export interface FundPlan {
  id: number
  base_fiscal_year: number
  target_fiscal_year: number
  organization_id: number
  fund_name: string
  metric_category: FundMetric
  amount: number
  notes: string | null
  org_name: string
}

export interface FundPlanList {
  base_fiscal_year: number
  organization_id: number | null
  rows: FundPlan[]
}

// ---- strategic linkage ----------------------------------------------------

export interface StrategicNode {
  id: number
  parent_id: number | null
  node_type: StrategicNodeType
  code: string
  name_th: string
  sort_order: number
  is_active: number
}

export interface StrategicLink {
  id: number
  fiscal_year: number
  organization_id: number
  plan_id: number
  allocation_strategy_id: number
  master_plan_id: number | null
  national_strategy_id: number | null
  allocated_amount: number
  plan_name: string
  org_name: string
  allocation_code: string
  allocation_name: string
  master_plan_code: string | null
  master_plan_name: string | null
  national_strategy_code: string | null
  national_strategy_name: string | null
}

export interface StrategicLinks {
  fiscal_year: number
  organization_id: number | null
  nodes: StrategicNode[]
  links: StrategicLink[]
}

// ---- expenditure nature ---------------------------------------------------

export interface ExpenditureNatureRow {
  expenditure_nature: 'recurring' | 'capital'
  total_allocated: number
  manual_allocated: number
  computed_allocated: number
  line_count: number
}

export interface ExpenditureNatureTotals {
  total_allocated: number
  manual_allocated: number
  computed_allocated: number
  line_count: number
}

export interface ExpenditureNature {
  fiscal_year: number
  organization_id: number | null
  rows: ExpenditureNatureRow[]
  totals: ExpenditureNatureTotals
}
