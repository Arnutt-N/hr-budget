// @vitest-environment node
import { readdirSync, readFileSync } from 'node:fs'
import { join, relative } from 'node:path'
import { describe, expect, test } from 'vitest'

const SRC = join(__dirname, '..', '..')
const DATE_MODULE = join('lib', 'date.ts')

function sourceFiles(dir: string): string[] {
  return readdirSync(dir, { withFileTypes: true }).flatMap((entry) => {
    const path = join(dir, entry.name)
    if (entry.isDirectory()) return entry.name === '__tests__' ? [] : sourceFiles(path)
    return /\.(vue|ts)$/.test(entry.name) ? [path] : []
  })
}

/** Files (relative to src) whose text matches `pattern`, except the date module itself. */
function filesMatching(pattern: RegExp): string[] {
  return sourceFiles(SRC)
    .map((path) => relative(SRC, path))
    .filter((rel) => rel !== DATE_MODULE)
    .filter((rel) => pattern.test(readFileSync(join(SRC, rel), 'utf8')))
}

// Dates are shown in the Buddhist era through lib/date.ts only. The browser's own
// formatters depend on the machine's locale, and a raw ISO value is a CE year.
describe('Thai date display', () => {
  test('no page formats a date with the browser locale formatters', () => {
    expect(filesMatching(/toLocale(Date|Time)String\(|dateStyle|timeStyle/)).toEqual([])
  })

  test('an as-of date is never printed as a raw value', () => {
    expect(filesMatching(/\{\{\s*[\w.]*as_?[oO]f_?[dD]ate\s*\}\}/)).toEqual([])
    expect(filesMatching(/\$\{\s*[\w.]*as_?[oO]f_?[dD]ate\s*\}/)).toEqual([])
  })

  test('a date option is never labelled with its raw value', () => {
    expect(filesMatching(/label:\s*date\b/)).toEqual([])
  })
})
