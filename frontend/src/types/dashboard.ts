import type { BudgetDataSource } from './budget-snapshot'

/** Aggregated budget figures for one fiscal year (Buddhist era). */
export interface DashboardSummary {
  fiscal_year: number
  allocated: number
  /** งบตาม พ.ร.บ. — null on the tracking path. */
  allocated_pba: number | null
  allocated_received: number
  /** พ.ร.บ. โอนกลับงบประมาณ — zero or negative. */
  act_returned: number
  transfer: number
  total_budget: number
  disbursed: number
  pending: number
  po: number
  total_used: number
  remaining: number
  used_percent: number
  as_of_date: string | null
  data_source: BudgetDataSource
}

/** 12-month expenditure series, fiscal-year order (Oct → Sep). */
export interface MonthlyChart {
  labels: string[]
  data: number[]
  unclassified_amount: number
  unclassified_count: number
  /** Running YTD total per month (Sum of data up to that month). */
  cumulative_data: number[]
  /** A month-over-month delta went negative (transfer back / cancelled claim). */
  has_negative_adjustment?: boolean
  data_source: BudgetDataSource
  as_of_date: string | null
}
