// @vitest-environment node
import { describe, expect, test } from 'vitest'
import {
  formatThaiDate,
  formatThaiDateInput,
  formatThaiDateTime,
  parseThaiDateInput,
} from '../date'

describe('formatThaiDate', () => {
  test('renders Buddhist-era year (2026 CE → 2569 BE)', () => {
    // Arrange
    const iso = '2026-06-12'

    // Act
    const result = formatThaiDate(iso)

    // Assert
    expect(result).toContain('2569')
    expect(result).toContain('12')
  })

  test('returns "-" for empty input', () => {
    expect(formatThaiDate('')).toBe('-')
    expect(formatThaiDate(null)).toBe('-')
    expect(formatThaiDate(undefined)).toBe('-')
  })

  test('returns "-" for unparseable input without throwing', () => {
    expect(formatThaiDate('not-a-date')).toBe('-')
  })
})

describe('formatThaiDateTime', () => {
  test('renders the Buddhist-era date and a 24-hour time', () => {
    expect(formatThaiDateTime('2026-12-12 14:05:00')).toBe('12 ธ.ค. 2569 14:05')
  })

  test('returns "-" for empty and unparseable input', () => {
    expect(formatThaiDateTime(null)).toBe('-')
    expect(formatThaiDateTime(undefined)).toBe('-')
    expect(formatThaiDateTime('')).toBe('-')
    expect(formatThaiDateTime('not-a-date')).toBe('-')
  })
})

describe('formatThaiDateInput', () => {
  test('renders an ISO date as dd/mm/BBBB with a Buddhist-era year', () => {
    expect(formatThaiDateInput('2026-12-17')).toBe('17/12/2569')
    expect(formatThaiDateInput('2026-01-05')).toBe('05/01/2569')
  })

  test('returns an empty string for empty, malformed and impossible values', () => {
    expect(formatThaiDateInput('')).toBe('')
    expect(formatThaiDateInput(null)).toBe('')
    expect(formatThaiDateInput(undefined)).toBe('')
    expect(formatThaiDateInput('not-a-date')).toBe('')
    expect(formatThaiDateInput('2026-02-31')).toBe('')
  })
})

describe('parseThaiDateInput', () => {
  test('blank text is empty, not invalid', () => {
    expect(parseThaiDateInput('')).toEqual({ kind: 'empty' })
    expect(parseThaiDateInput('   ')).toEqual({ kind: 'empty' })
  })

  test('dd/mm/BBBB becomes the CE ISO date', () => {
    expect(parseThaiDateInput('17/12/2569')).toEqual({ kind: 'valid', iso: '2026-12-17' })
  })

  test('accepts one-digit day and month, "-" or "." separators, and surrounding spaces', () => {
    expect(parseThaiDateInput('1/2/2569')).toEqual({ kind: 'valid', iso: '2026-02-01' })
    expect(parseThaiDateInput('17-12-2569')).toEqual({ kind: 'valid', iso: '2026-12-17' })
    expect(parseThaiDateInput('17.12.2569')).toEqual({ kind: 'valid', iso: '2026-12-17' })
    expect(parseThaiDateInput(' 17/12/2569 ')).toEqual({ kind: 'valid', iso: '2026-12-17' })
  })

  test('29 February exists only in a leap year (BE 2567 = CE 2024)', () => {
    expect(parseThaiDateInput('29/02/2567')).toEqual({ kind: 'valid', iso: '2024-02-29' })
    expect(parseThaiDateInput('29/02/2569').kind).toBe('invalid')
  })

  test('rejects impossible calendar dates instead of rolling them over', () => {
    expect(parseThaiDateInput('31/02/2569').kind).toBe('invalid')
    expect(parseThaiDateInput('31/04/2569').kind).toBe('invalid')
    expect(parseThaiDateInput('00/12/2569').kind).toBe('invalid')
    expect(parseThaiDateInput('17/13/2569').kind).toBe('invalid')
  })

  test('rejects text that is not dd/mm/yyyy, including a pasted ISO date and a 2-digit year', () => {
    expect(parseThaiDateInput('abc').kind).toBe('invalid')
    expect(parseThaiDateInput('2569-12-17').kind).toBe('invalid')
    expect(parseThaiDateInput('17/12/69').kind).toBe('invalid')
    expect(parseThaiDateInput('17122569').kind).toBe('invalid')
  })

  test('rejects a CE year typed by mistake (2026) and names the BE year to type, never converting silently', () => {
    const result = parseThaiDateInput('17/12/2026')

    expect(result.kind).toBe('invalid')
    expect(result.kind === 'invalid' && result.message).toContain('2569')
  })

  test('accepts BE years 2399 to 2700, including the start of fiscal year 2400, and rejects years outside that window', () => {
    expect(parseThaiDateInput('01/10/2399')).toEqual({ kind: 'valid', iso: '1856-10-01' })
    expect(parseThaiDateInput('31/12/2700')).toEqual({ kind: 'valid', iso: '2157-12-31' })
    expect(parseThaiDateInput('31/12/2398').kind).toBe('invalid')
    expect(parseThaiDateInput('01/01/2701').kind).toBe('invalid')
  })

  test('rejects a date before min or after max, and accepts the bounds themselves', () => {
    const bounds = { min: '2026-12-01', max: '2026-12-31' }

    expect(parseThaiDateInput('01/12/2569', bounds)).toEqual({ kind: 'valid', iso: '2026-12-01' })
    expect(parseThaiDateInput('31/12/2569', bounds)).toEqual({ kind: 'valid', iso: '2026-12-31' })
    expect(parseThaiDateInput('30/11/2569', bounds).kind).toBe('invalid')
    expect(parseThaiDateInput('01/01/2570', bounds).kind).toBe('invalid')
  })

  test('format then parse returns the same ISO date for every day of a leap year', () => {
    const start = new Date(2024, 0, 1)
    for (let offset = 0; offset < 366; offset += 1) {
      const day = new Date(start.getFullYear(), start.getMonth(), start.getDate() + offset)
      const iso = [
        day.getFullYear(),
        String(day.getMonth() + 1).padStart(2, '0'),
        String(day.getDate()).padStart(2, '0'),
      ].join('-')

      expect(parseThaiDateInput(formatThaiDateInput(iso))).toEqual({ kind: 'valid', iso })
    }
  })

  test('a date is not shifted by the time zone (UTC-5 and UTC+14 round-trip unchanged)', () => {
    const original = process.env.TZ
    try {
      for (const zone of ['America/New_York', 'Pacific/Kiritimati']) {
        process.env.TZ = zone
        expect(formatThaiDateInput('2026-01-01')).toBe('01/01/2569')
        expect(parseThaiDateInput('01/01/2569')).toEqual({ kind: 'valid', iso: '2026-01-01' })
      }
    } finally {
      if (original === undefined) delete process.env.TZ
      else process.env.TZ = original
    }
  })
})
