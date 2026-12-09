import { apiFetch } from '@/composables/useApi'
import type { ApiResponse } from '@/types/api'
import type {
  ImportBody,
  ImportResult,
  SnapshotDates,
  SnapshotMonthlySeries,
  SnapshotSummary,
} from '@/types/budget-snapshot'

export interface LatestSnapshot {
  summary: SnapshotSummary
  monthly_series: SnapshotMonthlySeries
}

export async function fetchSnapshotDates(
  fiscalYear: number,
): Promise<ApiResponse<SnapshotDates>> {
  const params = new URLSearchParams({ fiscal_year: String(fiscalYear) })
  return apiFetch<SnapshotDates>(`/budget-snapshots/dates?${params.toString()}`)
}

export async function fetchLatestSnapshot(
  fiscalYear: number,
  asOfDate?: string | null,
): Promise<ApiResponse<LatestSnapshot>> {
  const params = new URLSearchParams({ fiscal_year: String(fiscalYear) })
  if (asOfDate) params.set('as_of_date', asOfDate)
  return apiFetch<LatestSnapshot>(`/budget-snapshots/latest?${params.toString()}`)
}

export async function importSnapshots(body: ImportBody): Promise<ApiResponse<ImportResult>> {
  return apiFetch<ImportResult>('/budget-snapshots/import', {
    method: 'POST',
    body: JSON.stringify(body),
  })
}
