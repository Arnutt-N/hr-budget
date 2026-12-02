import { describe, expect, test } from 'vitest'
import { DEFAULT_ERROR_MESSAGE, errorMessage } from '../errorMessage'

describe('errorMessage', () => {
  test('uses the message of an Error and a non-empty string as given', () => {
    expect(errorMessage(new Error('boom'))).toBe('boom')
    expect(errorMessage('submit failed')).toBe('submit failed')
  })

  test('falls back for empty or unknown values', () => {
    expect(errorMessage('')).toBe(DEFAULT_ERROR_MESSAGE)
    expect(errorMessage(undefined)).toBe(DEFAULT_ERROR_MESSAGE)
    expect(errorMessage({ status: 500 }, 'x')).toBe('x')
  })
})
