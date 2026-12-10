import { apiFetch } from '@/composables/useApi'
import { finiteNumber } from '@/lib/number'
import type { ApiResponse } from '@/types/api'
import type { BudgetDataSource } from '@/types/budget-snapshot'
import type {
  BudgetSource,
  Commitment,
  CommitmentFilters,
  CommitmentPayload,
  CommitmentSchedule,
  CommitmentStatus,
  CommitmentSummary,
  ExecutionStatus,
  ExpenditureNature,
  ExpenditureNatureRow,
  ExpenditureNatureTotals,
  FundMetric,
  FundPlan,
  FundPlanList,
  MtefByAgency,
  MtefByAgencyRow,
  MtefRow,
  MtefSummary,
  ProjectionType,
  QuarterlyPlan,
  QuarterlyPlanFilters,
  QuarterlyPlanPayload,
  QuarterlyVsActual,
  QuarterlyVsActualQuarter,
  QuarterlyVsActualTotals,
  ScheduleType,
  StrategicLink,
  StrategicLinks,
  StrategicNode,
  StrategicNodeType,
} from '@/types/budget-document'

type Wire = Record<string, unknown>

const num = (value: unknown): number => finiteNumber(value) ?? 0
const numOrNull = (value: unknown): number | null =>
  value === null || value === undefined ? null : finiteNumber(value)
const text = (value: unknown): string => (typeof value === 'string' ? value : '')
const textOrNull = (value: unknown): string | null =>
  typeof value === 'string' && value !== '' ? value : null

function executionStatus(value: unknown): ExecutionStatus {
  return value === 'warning' || value === 'behind' ? value : 'on_track'
}

function budgetSource(value: unknown): BudgetSource {
  return value === 'non_budgetary' ? 'non_budgetary' : 'budgetary'
}

function commitmentStatus(value: unknown): CommitmentStatus {
  return value === 'new' || value === 'waitlist' ? value : 'ongoing'
}

function scheduleType(value: unknown): ScheduleType {
  return value === 'prior_allocated' || value === 'future_committed'
    ? value
    : 'current_fy'
}

function projectionType(value: unknown): ProjectionType {
  return value === 'actual_prior' || value === 'approved_act'
    ? value
    : 'forward_estimate'
}

function fundMetric(value: unknown): FundMetric {
  const allowed: FundMetric[] = [
    'opening_balance',
    'revenue',
    'expenditure',
    'closing_balance',
    'co_funding',
  ]
  return allowed.includes(value as FundMetric) ? (value as FundMetric) : 'expenditure'
}

function nodeType(value: unknown): StrategicNodeType {
  return value === 'national_strategy' || value === 'master_plan'
    ? value
    : 'allocation_strategy'
}

function toQuarterlyPlan(raw: Wire): QuarterlyPlan {
  return {
    id: num(raw.id),
    fiscal_year: num(raw.fiscal_year),
    organization_id: num(raw.organization_id),
    plan_id: num(raw.plan_id),
    project_id: numOrNull(raw.project_id),
    activity_id: numOrNull(raw.activity_id),
    expense_type_id: numOrNull(raw.expense_type_id),
    q1_amount: num(raw.q1_amount),
    q2_amount: num(raw.q2_amount),
    q3_amount: num(raw.q3_amount),
    q4_amount: num(raw.q4_amount),
    total_amount: num(raw.total_amount),
    source_doc_ref: textOrNull(raw.source_doc_ref),
    org_name: text(raw.org_name),
    plan_name: textOrNull(raw.plan_name),
  }
}

function toVsActualQuarter(raw: Wire): QuarterlyVsActualQuarter {
  return {
    quarter: num(raw.quarter),
    label: text(raw.label),
    plan_amount: num(raw.plan_amount),
    actual_disbursed: num(raw.actual_disbursed),
    budget: num(raw.budget),
    execution_pct: num(raw.execution_pct),
    status: executionStatus(raw.status),
  }
}

function toVsActualTotals(raw: Wire): QuarterlyVsActualTotals {
  return {
    plan_amount: num(raw.plan_amount),
    actual_disbursed: num(raw.actual_disbursed),
    execution_pct: num(raw.execution_pct),
    status: executionStatus(raw.status),
  }
}

function toQuarterlyVsActual(raw: Wire): QuarterlyVsActual {
  const quarters = Array.isArray(raw.quarters) ? (raw.quarters as Wire[]) : []
  return {
    fiscal_year: num(raw.fiscal_year),
    organization_id: numOrNull(raw.organization_id),
    data_source: (raw.data_source === 'snapshot' ? 'snapshot' : 'tracking') as BudgetDataSource,
    as_of_date: textOrNull(raw.as_of_date),
    quarters: quarters.map(toVsActualQuarter),
    totals: toVsActualTotals((raw.totals ?? {}) as Wire),
  }
}

function toSchedule(raw: Wire): CommitmentSchedule {
  return {
    id: num(raw.id),
    schedule_fiscal_year: num(raw.schedule_fiscal_year),
    schedule_type: scheduleType(raw.schedule_type),
    amount: num(raw.amount),
  }
}

function toCommitment(raw: Wire): Commitment {
  const schedules = Array.isArray(raw.schedules) ? (raw.schedules as Wire[]) : []
  return {
    id: num(raw.id),
    fiscal_year: num(raw.fiscal_year),
    organization_id: num(raw.organization_id),
    plan_id: numOrNull(raw.plan_id),
    project_id: numOrNull(raw.project_id),
    activity_id: numOrNull(raw.activity_id),
    expense_type_id: numOrNull(raw.expense_type_id),
    item_name: text(raw.item_name),
    commitment_status: commitmentStatus(raw.commitment_status),
    budget_source: budgetSource(raw.budget_source),
    total_ceiling: num(raw.total_ceiling),
    quantity: numOrNull(raw.quantity),
    unit: textOrNull(raw.unit),
    unit_price: numOrNull(raw.unit_price),
    province_id: numOrNull(raw.province_id),
    district_id: numOrNull(raw.district_id),
    location_detail: textOrNull(raw.location_detail),
    start_fiscal_year: numOrNull(raw.start_fiscal_year),
    end_fiscal_year: numOrNull(raw.end_fiscal_year),
    source_doc_ref: textOrNull(raw.source_doc_ref),
    remarks: textOrNull(raw.remarks),
    org_name: text(raw.org_name),
    plan_name: textOrNull(raw.plan_name),
    schedules: schedules.map(toSchedule),
  }
}

function toCommitmentSummary(raw: Wire): CommitmentSummary {
  const rows = Array.isArray(raw.rows) ? (raw.rows as Wire[]) : []
  return {
    fiscal_year: num(raw.fiscal_year),
    organization_id: numOrNull(raw.organization_id),
    rows: rows.map((row) => ({
      schedule_fiscal_year: num(row.schedule_fiscal_year),
      schedule_type: scheduleType(row.schedule_type),
      commitment_count: num(row.commitment_count),
      total_amount: num(row.total_amount),
    })),
  }
}

function toMtefRow(raw: Wire): MtefRow {
  return {
    target_fiscal_year: num(raw.target_fiscal_year),
    projection_type: projectionType(raw.projection_type),
    budget_source: budgetSource(raw.budget_source),
    row_count: num(raw.row_count),
    total_amount: num(raw.total_amount),
  }
}

function toMtefSummary(raw: Wire): MtefSummary {
  const rows = Array.isArray(raw.rows) ? (raw.rows as Wire[]) : []
  return {
    base_fiscal_year: num(raw.base_fiscal_year),
    organization_id: numOrNull(raw.organization_id),
    rows: rows.map(toMtefRow),
  }
}

function toMtefByAgencyRow(raw: Wire): MtefByAgencyRow {
  return {
    organization_id: num(raw.organization_id),
    org_name: text(raw.org_name),
    target_fiscal_year: num(raw.target_fiscal_year),
    total_amount: num(raw.total_amount),
  }
}

function toMtefByAgency(raw: Wire): MtefByAgency {
  const rows = Array.isArray(raw.rows) ? (raw.rows as Wire[]) : []
  return {
    base_fiscal_year: num(raw.base_fiscal_year),
    rows: rows.map(toMtefByAgencyRow),
  }
}

function toFundPlan(raw: Wire): FundPlan {
  return {
    id: num(raw.id),
    base_fiscal_year: num(raw.base_fiscal_year),
    target_fiscal_year: num(raw.target_fiscal_year),
    organization_id: num(raw.organization_id),
    fund_name: text(raw.fund_name),
    metric_category: fundMetric(raw.metric_category),
    amount: num(raw.amount),
    notes: textOrNull(raw.notes),
    org_name: text(raw.org_name),
  }
}

function toFundPlanList(raw: Wire): FundPlanList {
  const rows = Array.isArray(raw.rows) ? (raw.rows as Wire[]) : []
  return {
    base_fiscal_year: num(raw.base_fiscal_year),
    organization_id: numOrNull(raw.organization_id),
    rows: rows.map(toFundPlan),
  }
}

function toStrategicNode(raw: Wire): StrategicNode {
  return {
    id: num(raw.id),
    parent_id: numOrNull(raw.parent_id),
    node_type: nodeType(raw.node_type),
    code: text(raw.code),
    name_th: text(raw.name_th),
    sort_order: num(raw.sort_order),
    is_active: num(raw.is_active),
  }
}

function toStrategicLink(raw: Wire): StrategicLink {
  return {
    id: num(raw.id),
    fiscal_year: num(raw.fiscal_year),
    organization_id: num(raw.organization_id),
    plan_id: num(raw.plan_id),
    allocation_strategy_id: num(raw.allocation_strategy_id),
    master_plan_id: numOrNull(raw.master_plan_id),
    national_strategy_id: numOrNull(raw.national_strategy_id),
    allocated_amount: num(raw.allocated_amount),
    plan_name: text(raw.plan_name),
    org_name: text(raw.org_name),
    allocation_code: text(raw.allocation_code),
    allocation_name: text(raw.allocation_name),
    master_plan_code: textOrNull(raw.master_plan_code),
    master_plan_name: textOrNull(raw.master_plan_name),
    national_strategy_code: textOrNull(raw.national_strategy_code),
    national_strategy_name: textOrNull(raw.national_strategy_name),
  }
}

function toStrategicLinks(raw: Wire): StrategicLinks {
  const nodes = Array.isArray(raw.nodes) ? (raw.nodes as Wire[]) : []
  const links = Array.isArray(raw.links) ? (raw.links as Wire[]) : []
  return {
    fiscal_year: num(raw.fiscal_year),
    organization_id: numOrNull(raw.organization_id),
    nodes: nodes.map(toStrategicNode),
    links: links.map(toStrategicLink),
  }
}

function toExpenditureNatureRow(raw: Wire): ExpenditureNatureRow {
  return {
    expenditure_nature: raw.expenditure_nature === 'capital' ? 'capital' : 'recurring',
    total_allocated: num(raw.total_allocated),
    manual_allocated: num(raw.manual_allocated),
    computed_allocated: num(raw.computed_allocated),
    line_count: num(raw.line_count),
  }
}

function toExpenditureNatureTotals(raw: Wire): ExpenditureNatureTotals {
  return {
    total_allocated: num(raw.total_allocated),
    manual_allocated: num(raw.manual_allocated),
    computed_allocated: num(raw.computed_allocated),
    line_count: num(raw.line_count),
  }
}

function toExpenditureNature(raw: Wire): ExpenditureNature {
  const rows = Array.isArray(raw.rows) ? (raw.rows as Wire[]) : []
  return {
    fiscal_year: num(raw.fiscal_year),
    organization_id: numOrNull(raw.organization_id),
    rows: rows.map(toExpenditureNatureRow),
    totals: toExpenditureNatureTotals((raw.totals ?? {}) as Wire),
  }
}

interface FiscalOrgParams {
  fiscal_year: number
  org_id?: number | null
}

function fiscalOrgQuery(params: FiscalOrgParams, yearKey = 'fiscal_year'): URLSearchParams {
  const search = new URLSearchParams({ [yearKey]: String(params.fiscal_year) })
  if (params.org_id != null) search.set('org_id', String(params.org_id))
  return search
}

// ---- quarterly plans ------------------------------------------------------

export async function fetchQuarterlyPlans(
  filters: QuarterlyPlanFilters,
): Promise<ApiResponse<QuarterlyPlan[]>> {
  const search = fiscalOrgQuery(filters)
  if (filters.plan_id != null) search.set('plan_id', String(filters.plan_id))
  const res = await apiFetch<Wire[]>(`/quarterly-plans?${search.toString()}`)
  return res.success && Array.isArray(res.data)
    ? { ...res, data: res.data.map(toQuarterlyPlan) }
    : (res as unknown as ApiResponse<QuarterlyPlan[]>)
}

export async function createQuarterlyPlan(
  payload: QuarterlyPlanPayload,
): Promise<ApiResponse<{ id: number }>> {
  return apiFetch<{ id: number }>('/quarterly-plans', {
    method: 'POST',
    body: JSON.stringify(payload),
  })
}

export async function updateQuarterlyPlan(
  id: number,
  payload: QuarterlyPlanPayload,
): Promise<ApiResponse<{ id: number }>> {
  return apiFetch<{ id: number }>(`/quarterly-plans/${id}`, {
    method: 'PUT',
    body: JSON.stringify(payload),
  })
}

export async function deleteQuarterlyPlan(id: number): Promise<ApiResponse<unknown>> {
  return apiFetch<unknown>(`/quarterly-plans/${id}`, { method: 'DELETE' })
}

export async function fetchQuarterlyVsActual(
  fiscalYear: number,
  orgId?: number | null,
): Promise<ApiResponse<QuarterlyVsActual>> {
  const search = fiscalOrgQuery({ fiscal_year: fiscalYear, org_id: orgId })
  const res = await apiFetch<Wire>(`/quarterly-plans/vs-actual?${search.toString()}`)
  return res.success && res.data
    ? { ...res, data: toQuarterlyVsActual(res.data) }
    : (res as unknown as ApiResponse<QuarterlyVsActual>)
}

// ---- commitments ----------------------------------------------------------

export async function fetchCommitments(
  filters: CommitmentFilters,
): Promise<ApiResponse<Commitment[]>> {
  const search = fiscalOrgQuery(filters)
  if (filters.status) search.set('status', filters.status)
  if (filters.budget_source) search.set('budget_source', filters.budget_source)
  if (filters.province_id != null) search.set('province_id', String(filters.province_id))
  const res = await apiFetch<Wire[]>(`/commitments?${search.toString()}`)
  return res.success && Array.isArray(res.data)
    ? { ...res, data: res.data.map(toCommitment) }
    : (res as unknown as ApiResponse<Commitment[]>)
}

export async function fetchCommitment(id: number): Promise<ApiResponse<Commitment>> {
  const res = await apiFetch<Wire>(`/commitments/${id}`)
  return res.success && res.data
    ? { ...res, data: toCommitment(res.data) }
    : (res as unknown as ApiResponse<Commitment>)
}

export async function createCommitment(
  payload: CommitmentPayload,
): Promise<ApiResponse<{ id: number }>> {
  return apiFetch<{ id: number }>('/commitments', {
    method: 'POST',
    body: JSON.stringify(payload),
  })
}

export async function updateCommitment(
  id: number,
  payload: CommitmentPayload,
): Promise<ApiResponse<{ id: number }>> {
  return apiFetch<{ id: number }>(`/commitments/${id}`, {
    method: 'PUT',
    body: JSON.stringify(payload),
  })
}

export async function deleteCommitment(id: number): Promise<ApiResponse<unknown>> {
  return apiFetch<unknown>(`/commitments/${id}`, { method: 'DELETE' })
}

export async function fetchCommitmentSummary(
  fiscalYear: number,
  orgId?: number | null,
): Promise<ApiResponse<CommitmentSummary>> {
  const search = fiscalOrgQuery({ fiscal_year: fiscalYear, org_id: orgId })
  const res = await apiFetch<Wire>(`/commitments/summary?${search.toString()}`)
  return res.success && res.data
    ? { ...res, data: toCommitmentSummary(res.data) }
    : (res as unknown as ApiResponse<CommitmentSummary>)
}

// ---- MTEF + outside-budget funds -----------------------------------------

export async function fetchMtefSummary(
  baseFiscalYear: number,
  orgId?: number | null,
): Promise<ApiResponse<MtefSummary>> {
  const search = fiscalOrgQuery({ fiscal_year: baseFiscalYear, org_id: orgId }, 'base_fiscal_year')
  const res = await apiFetch<Wire>(`/mtef/summary?${search.toString()}`)
  return res.success && res.data
    ? { ...res, data: toMtefSummary(res.data) }
    : (res as unknown as ApiResponse<MtefSummary>)
}

export async function fetchMtefByAgency(
  baseFiscalYear: number,
): Promise<ApiResponse<MtefByAgency>> {
  const search = fiscalOrgQuery({ fiscal_year: baseFiscalYear }, 'base_fiscal_year')
  const res = await apiFetch<Wire>(`/mtef/by-agency?${search.toString()}`)
  return res.success && res.data
    ? { ...res, data: toMtefByAgency(res.data) }
    : (res as unknown as ApiResponse<MtefByAgency>)
}

export async function fetchNonBudgetaryFunds(
  baseFiscalYear: number,
  orgId?: number | null,
): Promise<ApiResponse<FundPlanList>> {
  const search = fiscalOrgQuery({ fiscal_year: baseFiscalYear, org_id: orgId }, 'base_fiscal_year')
  const res = await apiFetch<Wire>(`/non-budgetary-funds?${search.toString()}`)
  return res.success && res.data
    ? { ...res, data: toFundPlanList(res.data) }
    : (res as unknown as ApiResponse<FundPlanList>)
}

// ---- strategic linkage + expenditure nature ------------------------------

export async function fetchStrategicLinks(
  fiscalYear: number,
  orgId?: number | null,
): Promise<ApiResponse<StrategicLinks>> {
  const search = fiscalOrgQuery({ fiscal_year: fiscalYear, org_id: orgId })
  const res = await apiFetch<Wire>(`/strategic-links?${search.toString()}`)
  return res.success && res.data
    ? { ...res, data: toStrategicLinks(res.data) }
    : (res as unknown as ApiResponse<StrategicLinks>)
}

export async function fetchExpenditureNature(
  fiscalYear: number,
  orgId?: number | null,
): Promise<ApiResponse<ExpenditureNature>> {
  const search = fiscalOrgQuery({ fiscal_year: fiscalYear, org_id: orgId })
  const res = await apiFetch<Wire>(`/reports/expenditure-nature?${search.toString()}`)
  return res.success && res.data
    ? { ...res, data: toExpenditureNature(res.data) }
    : (res as unknown as ApiResponse<ExpenditureNature>)
}
