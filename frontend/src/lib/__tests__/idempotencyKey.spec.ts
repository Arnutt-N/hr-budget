import { afterEach, describe, expect, test, vi } from 'vitest'
import { createIdempotencyKeyIssuer, newIdempotencyKey } from '../idempotencyKey'

const MAX_KEY_LENGTH = 191
const UUID_V4 = /^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/

afterEach(() => {
  vi.unstubAllGlobals()
})

describe('newIdempotencyKey', () => {
  test('returns distinct keys inside the backend length limit', () => {
    const keys = new Set(Array.from({ length: 50 }, () => newIdempotencyKey()))

    expect(keys.size).toBe(50)
    for (const key of keys) {
      expect(key.length).toBeGreaterThan(0)
      expect(key.length).toBeLessThanOrEqual(MAX_KEY_LENGTH)
    }
  })

  test('still returns a v4 UUID in a non-secure context without crypto.randomUUID', () => {
    const real = globalThis.crypto
    vi.stubGlobal('crypto', { getRandomValues: real.getRandomValues.bind(real) })

    const first = newIdempotencyKey()
    const second = newIdempotencyKey()

    expect(first).toMatch(UUID_V4)
    expect(second).toMatch(UUID_V4)
    expect(second).not.toBe(first)
  })
})

describe('createIdempotencyKeyIssuer', () => {
  const payload = { request_title: 'A', items: [{ item_name: 'x', quantity: '1' }] }

  test('hands out the same key for a payload with identical JSON', () => {
    const keyFor = createIdempotencyKeyIssuer()

    const first = keyFor(payload)
    const again = keyFor(structuredClone(payload))

    expect(again).toBe(first)
  })

  test('hands out a new key once the payload JSON differs from the last attempt', () => {
    const keyFor = createIdempotencyKeyIssuer()
    const first = keyFor(payload)

    const changed = keyFor({ ...payload, request_title: 'B' })

    expect(changed).not.toBe(first)
    expect(keyFor({ ...payload, request_title: 'B' })).toBe(changed)
  })

  test('gives a payload its first key back after the form changed in between', () => {
    const keyFor = createIdempotencyKeyIssuer()
    const first = keyFor(payload)
    keyFor({ ...payload, request_title: 'B' })

    expect(keyFor(structuredClone(payload))).toBe(first)
  })

  test('keeps issuers independent so two forms never share a key', () => {
    const a = createIdempotencyKeyIssuer()
    const b = createIdempotencyKeyIssuer()

    expect(a(payload)).not.toBe(b(payload))
  })
})
