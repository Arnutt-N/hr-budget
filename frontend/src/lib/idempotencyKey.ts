const UUID_BYTES = 16

/**
 * `crypto.randomUUID` exists only in secure contexts (HTTPS or localhost), and
 * this app is also served over plain HTTP on an intranet, where
 * `getRandomValues` is still available.
 */
export function newIdempotencyKey(): string {
  if (typeof globalThis.crypto.randomUUID === 'function') {
    return globalThis.crypto.randomUUID()
  }
  const bytes = globalThis.crypto.getRandomValues(new Uint8Array(UUID_BYTES))
  bytes[6] = (bytes[6] & 0x0f) | 0x40
  bytes[8] = (bytes[8] & 0x3f) | 0x80
  const hex = Array.from(bytes, (b) => b.toString(16).padStart(2, '0')).join('')
  return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`
}

/**
 * One key per distinct payload for the life of the form. A payload sent
 * before, even with other attempts in between, gets its first key back, so a
 * create that already landed replays instead of being stored twice.
 */
export function createIdempotencyKeyIssuer(): (payload: unknown) => string {
  const keys = new Map<string, string>()
  return (payload) => {
    const json = JSON.stringify(payload)
    let key = keys.get(json)
    if (key === undefined) {
      key = newIdempotencyKey()
      keys.set(json, key)
    }
    return key
  }
}
