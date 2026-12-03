import { describe, expect, test } from 'vitest'
import { formatApprovalRate } from '../approvalRate'

describe('formatApprovalRate', () => {
  test('renders the API 0-100 value without multiplying it again', () => {
    expect(formatApprovalRate(70)).toBe('70%')
    expect(formatApprovalRate(12.5)).toBe('12.5%')
    expect(formatApprovalRate(0)).toBe('0%')
  })
})
