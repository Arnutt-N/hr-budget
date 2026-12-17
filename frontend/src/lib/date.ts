import dayjs, { type Dayjs } from 'dayjs'
import buddhistEra from 'dayjs/plugin/buddhistEra'
import 'dayjs/locale/th'

dayjs.extend(buddhistEra)
dayjs.locale('th')

const DATE_PATTERN = 'D MMM BBBB'
const DATE_TIME_PATTERN = 'D MMM BBBB HH:mm'
const ISO_PATTERN = 'YYYY-MM-DD'
const INPUT_PATTERN = 'DD/MM/BBBB'

const ISO_DATE = /^(\d{4})-(\d{2})-(\d{2})$/
const THAI_DATE_INPUT = /^(\d{1,2})[/.-](\d{1,2})[/.-](\d{4})$/
const BE_OFFSET = 543
const MIN_BE_YEAR = 2399
const MAX_BE_YEAR = 2700
const MIN_INPUT_ISO = `${MIN_BE_YEAR - BE_OFFSET}-01-01`
const MAX_INPUT_ISO = `${MAX_BE_YEAR - BE_OFFSET}-12-31`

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

/** A timestamp without a zone is read as local time. */
export function formatThaiDateTime(value: string | Date | null | undefined): string {
  return formatBuddhist(value, DATE_TIME_PATTERN)
}

export type ThaiDateParse =
  | { kind: 'empty' }
  | { kind: 'valid'; iso: string }
  | { kind: 'invalid'; message: string }

/** Inclusive ISO `YYYY-MM-DD` limits. */
export interface DateBounds {
  min?: string
  max?: string
}

/** A local calendar day, or null when the parts roll over (31/02 is not 03/03). */
function calendarDay(year: number, month: number, day: number): Dayjs | null {
  const date = dayjs(new Date(year, month - 1, day))
  const exact = date.year() === year && date.month() === month - 1 && date.date() === day
  return exact ? date : null
}

function isoDay(iso: string | null | undefined): Dayjs | null {
  const match = iso ? ISO_DATE.exec(iso) : null
  return match ? calendarDay(Number(match[1]), Number(match[2]), Number(match[3])) : null
}

export function isWithinBounds(iso: string, { min, max }: DateBounds): boolean {
  return iso >= MIN_INPUT_ISO && iso <= MAX_INPUT_ISO && (!min || iso >= min) && (!max || iso <= max)
}

function boundsMessage({ min, max }: DateBounds): string {
  const from = formatThaiDateInput(min)
  const to = formatThaiDateInput(max)
  if (from && to) return `วันที่ต้องอยู่ระหว่าง ${from} ถึง ${to}`
  return from ? `วันที่ต้องไม่ก่อน ${from}` : `วันที่ต้องไม่หลัง ${to}`
}

/** ISO `YYYY-MM-DD` → "17/12/2569"; '' for an empty or impossible value. */
export function formatThaiDateInput(iso: string | null | undefined): string {
  return isoDay(iso)?.format(INPUT_PATTERN) ?? ''
}

/**
 * Read a typed "dd/mm/yyyy" Buddhist-era date into ISO `YYYY-MM-DD` (CE).
 * A year that is a plausible CE year (within the supported range minus 543) is rejected with
 * the BE year to type instead, never converted silently.
 */
export function parseThaiDateInput(text: string, bounds: DateBounds = {}): ThaiDateParse {
  const trimmed = text.trim()
  if (trimmed === '') return { kind: 'empty' }

  const match = THAI_DATE_INPUT.exec(trimmed)
  if (!match) {
    return { kind: 'invalid', message: 'กรุณากรอกวันที่เป็น วว/ดด/ปปปป (พ.ศ.) เช่น 31/12/2569' }
  }
  const [day, month, year] = match.slice(1).map(Number)

  const asBuddhist = year + BE_OFFSET
  if (asBuddhist >= MIN_BE_YEAR && asBuddhist <= MAX_BE_YEAR) {
    return { kind: 'invalid', message: `ปี ${year} เป็นปี ค.ศ. กรุณากรอกปี พ.ศ. ${asBuddhist}` }
  }
  if (year < MIN_BE_YEAR || year > MAX_BE_YEAR) {
    return { kind: 'invalid', message: `ปี พ.ศ. ต้องอยู่ระหว่าง ${MIN_BE_YEAR} ถึง ${MAX_BE_YEAR}` }
  }

  const date = calendarDay(year - BE_OFFSET, month, day)
  if (!date) return { kind: 'invalid', message: `ไม่มีวันที่ ${trimmed} ในปฏิทิน` }

  const iso = date.format(ISO_PATTERN)
  if (!isWithinBounds(iso, bounds)) return { kind: 'invalid', message: boundsMessage(bounds) }
  return { kind: 'valid', iso }
}

// Calendar helpers for ThaiDateInput. Every `iso` argument below is an
// already-valid `YYYY-MM-DD`; dayjs reads that form as a local date.

export type CalendarUnit = 'day' | 'month' | 'year'

export interface CalendarMonth {
  /** "ธันวาคม 2569" */
  title: string
  /** Sunday-first weeks of ISO days; null pads the cells outside the month. */
  weeks: Array<Array<string | null>>
}

/** Sunday first, as dayjs numbers weekdays. */
export const THAI_WEEKDAYS: ReadonlyArray<{ short: string; long: string }> = Array.from(
  { length: 7 },
  (_, weekday) => {
    const day = dayjs().day(weekday)
    return { short: day.format('dd'), long: day.format('dddd') }
  },
)

export function todayIsoDate(): string {
  return dayjs().format(ISO_PATTERN)
}

export function isIsoDate(value: string | null | undefined): value is string {
  return isoDay(value) !== null
}

/** Month and year steps clamp to the last day of a shorter month. */
export function shiftIsoDate(iso: string, amount: number, unit: CalendarUnit): string {
  return dayjs(iso).add(amount, unit).format(ISO_PATTERN)
}

/** 0 = Sunday … 6 = Saturday. */
export function weekdayOf(iso: string): number {
  return dayjs(iso).day()
}

/** "17 ธันวาคม 2569" */
export function formatThaiDateLong(iso: string): string {
  return dayjs(iso).format('D MMMM BBBB')
}

export function calendarMonth(iso: string): CalendarMonth {
  const first = dayjs(iso).startOf('month')
  const cells: Array<string | null> = Array.from({ length: first.day() }, () => null)
  for (let offset = 0; offset < first.daysInMonth(); offset += 1) {
    cells.push(first.add(offset, 'day').format(ISO_PATTERN))
  }
  while (cells.length % 7 !== 0) cells.push(null)

  const weeks: Array<Array<string | null>> = []
  for (let start = 0; start < cells.length; start += 7) weeks.push(cells.slice(start, start + 7))
  return { title: first.format('MMMM BBBB'), weeks }
}
