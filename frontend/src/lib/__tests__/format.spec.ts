import { describe, expect, it } from 'vitest'
import { formatShare } from '../format'

describe('formatShare', () => {
  it('keeps two decimals, so a budget that is almost used up does not read 100%', () => {
    expect(formatShare(9996, 10000)).toBe('99.96%')
    expect(formatShare(0, 10000)).toBe('0.00%')
    expect(formatShare(12500, 10000)).toBe('125.00%')
  })

  it('says so when the share is too small to print or has no whole', () => {
    expect(formatShare(1, 1_000_000)).toBe('< 0.01%')
    expect(formatShare(50, 0)).toBe('คำนวณไม่ได้')
    expect(formatShare(50, -100)).toBe('คำนวณไม่ได้')
  })
})
