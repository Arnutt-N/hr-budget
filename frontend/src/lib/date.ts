import dayjs from 'dayjs'
import buddhistEra from 'dayjs/plugin/buddhistEra'
import 'dayjs/locale/th'

dayjs.extend(buddhistEra)
dayjs.locale('th')

const DATE_PATTERN = 'D MMM BBBB'
const DATE_TIME_PATTERN = 'D MMM BBBB HH:mm'

function formatBuddhist(value: string | Date | null | undefined, pattern: string): string {
  if (!value) return '-'
  const d = dayjs(value)
  if (!d.isValid()) return '-'
  return d.format(pattern)
}

/**
 * Format a date in Thai with Buddhist-era year, e.g. "12 มิ.ย. 2569".
 * Returns "-" for empty or unparseable input.
 */
export function formatThaiDate(value: string | Date | null | undefined): string {
  return formatBuddhist(value, DATE_PATTERN)
}

/**
 * Same as formatThaiDate with a 24-hour time, e.g. "12 มิ.ย. 2569 14:30".
 * A timestamp without a zone is read as local time.
 */
export function formatThaiDateTime(value: string | Date | null | undefined): string {
  return formatBuddhist(value, DATE_TIME_PATTERN)
}
