import { describe, expect, it, vi } from 'vitest'
import { fetchAllPages } from '../fetchAllPages'

describe('fetchAllPages', () => {
  const firstPage = Array.from({ length: 100 }, (_, i) => i + 1)

  it('returns all rows when the declared total spans two pages', async () => {
    const fetchPage = vi.fn(async (page: number, _perPage: number) => ({
      success: true,
      data: page === 1 ? firstPage : [101, 102],
      meta: { total_pages: 2, total: 102 },
    }))
    await expect(fetchAllPages(fetchPage)).resolves.toEqual([...firstPage, 101, 102])
    expect(fetchPage).toHaveBeenCalledWith(2, 100)
  })

  it('returns an empty list when the server declares zero rows and pages', async () => {
    const fetchPage = vi.fn(async () => ({
      success: true,
      data: [],
      meta: { total: 0, page: 1, per_page: 100, total_pages: 0 },
    }))
    await expect(fetchAllPages(fetchPage)).resolves.toEqual([])
    expect(fetchPage).toHaveBeenCalledTimes(1)
  })

  it('rejects zero pages without an explicit zero total and empty data', async () => {
    for (const { data, meta } of [
      { data: [], meta: { total_pages: 0 } },
      { data: [], meta: { total_pages: 0, total: 1 } },
      { data: [1], meta: { total_pages: 0, total: 0 } },
    ]) {
      const fetchPage = vi.fn(async () => ({ success: true, data, meta }))
      await expect(fetchAllPages<number>(fetchPage)).rejects.toThrow()
    }
  })

  it('rejects an incomplete result after fetching every declared page', async () => {
    const fetchPage = vi.fn(async (page: number) => ({
      success: true,
      data: page === 1 ? firstPage : [101],
      meta: { total_pages: 2, total: 102 },
    }))
    await expect(fetchAllPages(fetchPage)).rejects.toThrow()
    expect(fetchPage).toHaveBeenCalledWith(2, 100)
  })

  it('rejects when a later page fails', async () => {
    const fetchPage = vi.fn(async (page: number) => page === 1
      ? { success: true, data: [1], meta: { total_pages: 2 } }
      : { success: false, error: 'failed' })
    await expect(fetchAllPages(fetchPage)).rejects.toThrow()
  })

  it('rejects when total_pages is missing', async () => {
    const fetchPage = vi.fn(async (page: number) => ({
      success: true,
      data: [1],
      meta: {},
    }))
    await expect(fetchAllPages(fetchPage)).rejects.toThrow()
  })

  it('rejects negative, non-integer, and non-numeric page counts', async () => {
    for (const totalPages of [-1, NaN, 2.5, 'x']) {
      const meta = { total_pages: totalPages }
      const fetchPage = vi.fn(async () => ({
        success: true,
        data: [1],
        meta,
      }))
      await expect(fetchAllPages(fetchPage)).rejects.toThrow()
    }
  })

  it('rejects when total_pages understates the real page count', async () => {
    const fetchPage = vi.fn(async (page: number) => ({
      success: true,
      data: page === 1 ? [1] : [2],
      meta: { total_pages: 1, total: 2 },
    }))
    await expect(fetchAllPages(fetchPage)).rejects.toThrow()
  })
})
