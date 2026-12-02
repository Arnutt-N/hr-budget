const percent = new Intl.NumberFormat('th-TH', { style: 'percent', maximumFractionDigits: 1 })

/** The API reports approval_rate on a 0 to 100 scale. */
export function formatApprovalRate(rate: number): string {
  return percent.format(rate / 100)
}
