import { describe, expect, test } from 'vitest'
import { collectPages } from '../collectPages'

describe('collectPages', () => {
  test('returns the first page untouched when there is a single page', async () => {
    const calls: number[] = []
    const rows = await collectPages([1], 1, async (p) => { calls.push(p); return [p] })
    expect(rows).toEqual([1])
    expect(calls).toEqual([])
  })

  test('keeps page order and never runs more than batchSize fetches at once', async () => {
    let active = 0
    let peak = 0
    const rows = await collectPages([10], 8, async (page) => {
      active += 1
      peak = Math.max(peak, active)
      await new Promise((resolve) => setTimeout(resolve, 5))
      active -= 1
      return [page]
    }, 3)
    expect(rows).toEqual([10, 2, 3, 4, 5, 6, 7, 8])
    expect(peak).toBe(3)
  })
})
