import { describe, expect, test } from 'vitest'
import { canEditRequest, isEditableStatus } from '../requestAccess'

const draft = { created_by: 7, request_status: 'draft' as const }
const creator = { id: 7, role: 'viewer' }
const otherUser = { id: 8, role: 'viewer' }
const admin = { id: 8, role: 'admin' }

describe('canEditRequest', () => {
  test.each([
    ['the creator on a draft', draft, creator, true],
    ['the creator on a saved request', { ...draft, request_status: 'saved' as const }, creator, true],
    ['the creator on a pending request', { ...draft, request_status: 'pending' as const }, creator, false],
    ['another user on a draft', draft, otherUser, false],
    ['an admin on another user draft', draft, admin, true],
    ['an admin on another user pending request', { ...draft, request_status: 'pending' as const }, admin, false],
  ])('returns the expected answer for %s', (_case, req, user, expected) => {
    expect(canEditRequest(req, user)).toBe(expected)
  })

  test('is false without a request', () => {
    expect(canEditRequest(null, creator)).toBe(false)
  })

  test('is false without a user', () => {
    expect(canEditRequest(draft, null)).toBe(false)
  })
})

describe('isEditableStatus', () => {
  test.each([
    ['draft', true],
    ['saved', true],
    ['pending', false],
    ['approved', false],
    ['rejected', false],
  ] as const)('returns %s -> %s', (status, expected) => {
    expect(isEditableStatus(status)).toBe(expected)
  })
})
