/**
 * Format a decimal-string amount with Thai grouping and 2 fraction digits.
 * Returns "-" for empty input.
 */
export function formatBaht(amount: string | null): string {
  if (!amount) return '-'
  return parseFloat(amount).toLocaleString('th-TH', { minimumFractionDigits: 2 })
}

/** Human-readable file size — 1 decimal, B/KB/MB. */
export function formatSize(bytes: number): string {
  if (bytes >= 1_048_576) return `${(bytes / 1_048_576).toFixed(1)} MB`
  if (bytes >= 1024) return `${(bytes / 1024).toFixed(1)} KB`
  return `${bytes} B`
}

export const numberFormats = {
  baht: new Intl.NumberFormat('th-TH', { style: 'currency', currency: 'THB' }),
  bahtPlain: new Intl.NumberFormat('th-TH', { minimumFractionDigits: 2, maximumFractionDigits: 2 }),
  count: new Intl.NumberFormat('th-TH'),
  compact: new Intl.NumberFormat('th-TH', { notation: 'compact', maximumFractionDigits: 1 }),
}

export const { baht, bahtPlain, compact } = numberFormats

/** Share of a whole in percent; null when there is no whole. */
export function percentOf(part: number, whole: number): number | null {
  return whole > 0 ? (part / whole) * 100 : null
}

/** Share of a whole with two decimals, the way the monthly reports print it. */
export function formatShare(part: number, whole: number): string {
  const percent = percentOf(part, whole)
  if (percent === null) return 'คำนวณไม่ได้'
  return part > 0 && percent < 0.01 ? '< 0.01%' : `${percent.toFixed(2)}%`
}
