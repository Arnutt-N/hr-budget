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
  /** Part of total_budget that other units spend: โอนจัดสรร and โอนเบิกแทน. */
  moved_allocate: number
  moved_on_behalf: number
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

export interface ExpenseTypeMoney {
  allocated_pba: number
  total_budget: number
  total_used: number
  remaining: number
  used_percent: number
}

export interface ExpenseTypeRow extends ExpenseTypeMoney {
  id: number
  name: string
  nature: 'recurring' | 'capital'
  /** The part of a recurring type that the year's settings count as capital. */
  is_by_item: boolean
}

export interface IntegratedPlan extends ExpenseTypeMoney {
  name: string
}

/** แผนงานบูรณาการ: part of the same money, never added to the types. */
export interface IntegratedBudget extends ExpenseTypeMoney {
  plans: IntegratedPlan[]
}

/** The year's budget by expense type; the types plus `unspecified` equal the summary. */
export interface ExpenseTypeBreakdown {
  fiscal_year: number
  data_source: BudgetDataSource
  as_of_date: string | null
  /** Empty when the reports of the year have no split. */
  types: ExpenseTypeRow[]
  /** Money the report gives no type; null when there is none. */
  unspecified: ExpenseTypeMoney | null
  /** Null when the reports name no integrated plan. */
  integrated: IntegratedBudget | null
  /** missing = chosen items the latest report no longer names. */
  capital_items: { is_configured: boolean; missing: number }
}
