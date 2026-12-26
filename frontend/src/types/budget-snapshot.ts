/**
 * Cumulative (YTD) snapshot contracts — mirror BudgetSnapshotService and the
 * ImportBudgetSnapshotDto (snake_case, amounts as JSON numbers on reads).
 */

/** Which read path produced a payroll/aggregate payload. */
export type BudgetDataSource = 'snapshot' | 'tracking' | 'mixed'

/** Org_total summary at the selected close-of-period date. */
export interface SnapshotSummary {
  fiscal_year: number
  allocated: number
  allocated_pba: number | null
  allocated_received: number
  act_returned: number
  transfer: number
  disbursed: number
  pending: number
  po: number
  total_budget: number
  total_used: number
  remaining: number
  used_percent: number
  as_of_date: string | null
  data_source: BudgetDataSource
}

export interface SnapshotQuarter {
  quarter: number
  label: string
  disbursed: number
  budget: number
}

/** Monthly deltas + cumulative YTD series for a snapshot year. */
export interface SnapshotMonthlySeries {
  labels: string[]
  deltas: number[]
  cumulative: number[]
  cumulative_budget: number[]
  quarterly: SnapshotQuarter[]
  has_negative_adjustment: boolean
  data_source: BudgetDataSource
  as_of_date: string | null
}

/** Close-of-period dates (YYYY-MM-DD) that have org_total rows. */
export type SnapshotDates = string[]

/**
 * One import row as posted to /budget-snapshots/import. Values stay loose on
 * purpose: JSON/CSV is untrusted boundary input and the PHP DTO is the only
 * validator. Amounts are decimal strings (or numbers from JSON).
 */
export type ImportRow = Record<string, string | number | null | undefined>

/** One row in the dry-run diff (position in the uploaded file is `index`). */
export interface ImportDiffRow {
  index: number
  organization_id: number | null
  snapshot_scope: string
  snapshot_date: string
  grain_key: string
}

export interface ImportChangedRow extends ImportDiffRow {
  changes: Record<string, { from: string; to: string }>
}

/** Row that failed validation in the dry run (cannot be matched/written). */
export interface ImportUnmatchedRow {
  index: number
  organization_id: number | null
  snapshot_date: string
  errors: Record<string, string>
}

export interface ImportDiff {
  new: ImportDiffRow[]
  changed: ImportChangedRow[]
  unchanged: ImportDiffRow[]
  unmatched: ImportUnmatchedRow[]
}

export interface ImportResult {
  valid_count: number
  errors: ImportError[]
  /** On a dry run: projected new / changed row counts (equal to the real write). */
  inserted: number
  updated: number
  dry_run: boolean
  /** PR-03: sha256 of the canonical rows; also the batch id for rollback. */
  content_hash: string
  batch_id: string | null
  /** PR-03: every row already holds these exact values; re-import is a no-op. */
  unchanged: boolean
  /** Row-level diff computed by the dry run before the user confirms. */
  diff: ImportDiff
}

export interface RollbackResult {
  batch_id: string
  deleted: number
  skipped: number
  restored: number
}

export interface ImportError {
  index?: number
  field?: string
  message: string
}

export interface ImportBody {
  rows: ImportRow[]
  dry_run: boolean
  /** PR-03: client sha256 of the file bytes, echoed back after preview. */
  content_hash?: string
}
