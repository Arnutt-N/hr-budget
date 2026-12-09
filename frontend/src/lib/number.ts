/**
 * Coerce a wire value to a finite number, or null. MySQL DECIMAL columns
 * arrive as JSON strings, so a plain numeric cast renders 0 (see AGENTS.md);
 * boundary code must pass every amount through this first.
 */
export function finiteNumber(value: unknown): number | null {
  if (typeof value === 'number' && Number.isFinite(value)) return value
  if (typeof value === 'string' && value.trim() !== '') {
    const parsed = Number(value)
    if (Number.isFinite(parsed)) return parsed
  }
  return null
}
