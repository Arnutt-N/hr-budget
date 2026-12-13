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

export function createIdempotencyKeyIssuer(): (payload: unknown) => string {
  let last: { json: string; key: string } | null = null
  return (payload) => {
    const json = JSON.stringify(payload)
    if (last?.json !== json) last = { json, key: newIdempotencyKey() }
    return last.key
  }
}
