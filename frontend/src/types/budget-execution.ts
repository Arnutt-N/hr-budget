import type { BudgetDataSource } from './budget-snapshot'

export type PercentStatus = 'ok' | 'unavailable' | 'below_threshold'

/** Money + quarter figures shared by execution projects and activities. */
export interface ExecutionMoney {
  allocated: number
  /** งบตาม พ.ร.บ. — null on tracking activity rows. */
  allocated_pba: number | null
  transfer: number
  disbursed: number
  po: number
  pending: number
  q1: number
  q2: number
  q3: number
  q4: number
  net_budget: number
  total_used: number
  balance: number
  balance_negative?: boolean
  remaining_negative?: boolean
  used_percent: number
  used_percent_status?: PercentStatus
}

export interface ExecutionActivity extends ExecutionMoney {
  activity_id: number
  activity_name: string
  /** The organization that recorded this activity's money. */
  organization_id: number
  org_name: string
  /** Close-of-period date for snapshot rows; null on tracking rows. */
  as_of_date: string | null
}

export interface ExecutionProject extends ExecutionMoney {
  project_id: number
  project_name: string
  /** Single org name, or the comma-joined list when the project spans several. */
  org_name: string
  /** The single org's id; null when the project spans several organizations. */
  organization_id: number | null
  activities: ExecutionActivity[]
}

/** Grand-total KPI figures for the fiscal year (Σ of all project rows). */
export interface ExecutionStats {
  allocated: number
  allocated_pba: number
  transfer: number
  total_budget: number
  disbursed: number
  pending: number
  po: number
  total_used: number
  remaining: number
  remaining_negative?: boolean
  used_percent: number
  used_percent_status?: PercentStatus
}

/** Ranked name → amount series for a chart. */
export interface RankedChart {
  labels: string[]
  values: number[]
}

export interface ExecutionReport {
  fiscal_year: number
  organization_id: number | null
  organization_label?: string
  grain?: string
  data_source: BudgetDataSource
  as_of_date: string | null
  stats: ExecutionStats
  projects: ExecutionProject[]
  category_chart: RankedChart
  org_chart: RankedChart
}

export interface ExecutionYear {
  fiscal_year: number
}
