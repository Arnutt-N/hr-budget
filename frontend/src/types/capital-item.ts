export interface CapitalItemRef {
  organization_id: number
  expense_type_id: number
  line_name: string
}

/** One budget item of the latest reports of a year, or an earlier choice they no longer name. */
export interface CapitalItem extends CapitalItemRef {
  key: string
  /** The item it is printed under; choosing that one already counts this one. */
  group_key: string | null
  organization_name: string
  expense_type_name: string
  line_group: string
  allocated_pba: number
  is_capital: boolean
  is_missing: boolean
}

export interface CapitalItemSettings {
  fiscal_year: number
  /** Capital spending as the plan book of the year prints it; null = not entered. */
  plan_capital: number | null
  act_budget: number
  /** Types that are capital as a whole (งบลงทุน). */
  capital_types: number
  items: CapitalItem[]
}

export interface SaveCapitalItems {
  fiscal_year: number
  plan_capital: number | null
  items: CapitalItemRef[]
}
