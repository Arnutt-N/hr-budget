/**
 * Plan-vs-Actual report contracts — mirror PlanVsActualService's decorated
 * output (snake_case, amounts as JSON numbers). The row shape is the canonical
 * grain (fiscal_year, organization_id, plan_id, project_id, activity_id,
 * expense_type_id) merged from budget_line_items and budget_monthly_snapshots.
 */

export interface PlanVsActualQueryParams {
  fiscal_year: number
  org_id?: number | null
  org_ids?: readonly number[] | null
  exact_orgs?: boolean
  plan_id?: number | null
  as_of_date?: string | null
}

/** Money and derived figures shared by summary, rows and tree nodes. */
export type PercentStatus = 'ok' | 'unavailable' | 'below_threshold'

export interface PlanVsActualTotals {
  plan_allocated_pba: number
  plan_computed_pba: number
  plan_manual_pba: number
  allocated_received: number
  /** พ.ร.บ. โอนกลับงบประมาณ — zero or negative. */
  act_returned: number
  transfer: number
  disbursed: number
  po_commitment: number
  pending: number
  remaining: number
  actual_total_used: number
  plan_vs_received_diff: number
  remaining_negative?: boolean
  rate_suppressed?: boolean
  plan_execution_pct: number
  net_execution_pct: number
  plan_execution_pct_status?: PercentStatus
  net_execution_pct_status?: PercentStatus
}

export interface PlanVsActualSummaryTotals extends PlanVsActualTotals {
  /** report = the line items carry no amounts yet, so the monthly report supplied it. */
  plan_pba_source?: 'plan' | 'report'
  unmatched_plan_count: number
  unmatched_actual_count: number
  row_count: number
}

export interface PlanVsActualRow extends PlanVsActualTotals {
  organization_id: number | null
  plan_id: number | null
  project_id: number | null
  activity_id: number | null
  expense_type_id: number | null
  org_name: string
  plan_name: string
  plan_activity_code: string
  project_name: string
  project_fiscal_code: string
  activity_name: string
  expense_type_name: string
  expense_type_fiscal_code: string
  has_plan: boolean
  has_actual: boolean
  as_of_date: string | null
}

export interface PlanVsActualNodeTotals extends PlanVsActualTotals {
  has_plan: boolean
  has_actual: boolean
}

export interface PlanVsActualPlanNode extends PlanVsActualNodeTotals {
  plan_id: number | null
  plan_name: string
  plan_activity_code: string
  projects: PlanVsActualProjectNode[]
}

export interface PlanVsActualProjectNode extends PlanVsActualNodeTotals {
  project_id: number | null
  project_name: string
  project_fiscal_code: string
  activities: PlanVsActualActivityNode[]
}

export interface PlanVsActualActivityNode extends PlanVsActualNodeTotals {
  activity_id: number | null
  activity_name: string
  /** Leaf keeps the full grain (organization included). */
  expense_types: PlanVsActualRow[]
}

export interface PlanVsActualEnvelope {
  fiscal_year: number
  organization_id: number | null
  organization_ids?: number[] | null
  organization_label?: string
  grain?: string
  scope: 'all' | 'subtree'
  data_source: 'snapshot' | 'none'
  /** activity = per-grain actuals exist; org_only = org-level fallback year. */
  granularity: 'activity' | 'org_only'
  as_of_date: string | null
  summary: PlanVsActualSummaryTotals
}

export interface PlanVsActualSummary extends PlanVsActualEnvelope {
  rows: PlanVsActualRow[]
}

export interface PlanVsActualHierarchy extends PlanVsActualEnvelope {
  plan_id: number | null
  plans: PlanVsActualPlanNode[]
}
