/** The compulsory KPI "การเบิกจ่ายงบประมาณ" of the OCSC. */
export interface DisbursementKpiTargets {
  /** Cumulative percent at the end of each quarter. */
  spending: number[]
  disbursement: number[]
  /** Whether money returned under a transfer act leaves the budget that is measured. */
  deduct_act_returned: boolean
}

export interface SaveDisbursementKpi extends DisbursementKpiTargets {
  fiscal_year: number
}

export interface DisbursementKpiSettings {
  fiscal_year: number
  /** Null when the year has no targets yet. */
  spending: number[] | null
  disbursement: number[] | null
  deduct_act_returned: boolean
  /** False while the published targets of `source` are shown. */
  is_saved: boolean
  source: string | null
  act_budget: number
  /** Zero or negative. */
  act_returned: number
  as_of_date: string | null
}

export interface DisbursementKpiScore {
  key: 'spending' | 'disbursement'
  amount: number
  percent: number
  /** 0 below level 1, else 1 to 5 with decimals. */
  level: number
  /** Percent of levels 1 to 5. */
  targets: number[]
  /** Baht still missing. */
  to_level_1: number
  to_level_5: number
}

export interface DisbursementKpiRound {
  round: 1 | 2
  as_of_date: string
  /** The budget the rates are measured against. */
  base: number
  act_returned: number
  indicators: DisbursementKpiScore[]
}

export interface DisbursementKpiResult {
  fiscal_year: number
  is_configured: boolean
  deduct_act_returned: boolean
  rounds: DisbursementKpiRound[]
}
