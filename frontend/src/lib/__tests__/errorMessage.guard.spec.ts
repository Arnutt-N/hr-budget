// @vitest-environment node
import { readdirSync, readFileSync } from 'node:fs'
import { join, relative } from 'node:path'
import { describe, expect, test } from 'vitest'

const SRC = join(__dirname, '..', '..')
const INLINE_MESSAGE = /instanceof Error \? \w+\.message/g
/** Inline copies left when this guard landed. Lower it as code moves to errorMessage(); never raise it. */
const INLINE_BUDGET = 75

function sourceFiles(dir: string): string[] {
  return readdirSync(dir, { withFileTypes: true }).flatMap((entry) => {
    const path = join(dir, entry.name)
    if (entry.isDirectory()) return entry.name === '__tests__' ? [] : sourceFiles(path)
    return /\.(vue|ts)$/.test(entry.name) ? [path] : []
  })
}

function inlineCounts(): Record<string, number> {
  return Object.fromEntries(
    sourceFiles(SRC)
      .map((path) => [relative(SRC, path).replace(/\\/g, '/'), (readFileSync(path, 'utf8').match(INLINE_MESSAGE) ?? []).length] as const)
      .filter(([, count]) => count > 0),
  )
}

describe('error messages', () => {
  test('the inline "instanceof Error ? e.message" count only goes down', () => {
    const counts = inlineCounts()
    const total = Object.values(counts).reduce((sum, count) => sum + count, 0)

    expect(total, `use errorMessage(e, fallback); per file: ${JSON.stringify(counts)}`).toBe(INLINE_BUDGET)
  })

  test('the budget request pages read errors through errorMessage()', () => {
    const counts = inlineCounts()

    expect(counts['pages/RequestCreatePage.vue'] ?? 0).toBe(0)
    expect(counts['pages/RequestEditPage.vue'] ?? 0).toBe(0)
  })
})
