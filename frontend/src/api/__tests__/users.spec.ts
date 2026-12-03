import { describe, expect, test } from 'vitest'
import { normalizeUserUpdate } from '../users'

describe('normalizeUserUpdate', () => {
  test('drops an empty password so an edit form cannot reset the hash', () => {
    expect(normalizeUserUpdate({ name: 'ใหม่', password: '' })).toEqual({ name: 'ใหม่' })
  })

  test('keeps a non-empty password', () => {
    expect(normalizeUserUpdate({ password: 'secret' })).toEqual({ password: 'secret' })
  })
})
