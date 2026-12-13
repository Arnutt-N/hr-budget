// @vitest-environment node
import { describe, expect, test } from 'vitest'
import { formatThaiDate, formatThaiDateTime } from '../date'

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
    // A zone-less timestamp is read as local time, so the result does not depend on the machine's zone.
    expect(formatThaiDateTime('2026-12-12 14:05:00')).toBe('12 ธ.ค. 2569 14:05')
  })

  test('returns "-" for empty and unparseable input', () => {
    expect(formatThaiDateTime(null)).toBe('-')
    expect(formatThaiDateTime(undefined)).toBe('-')
    expect(formatThaiDateTime('')).toBe('-')
    expect(formatThaiDateTime('not-a-date')).toBe('-')
  })
})
