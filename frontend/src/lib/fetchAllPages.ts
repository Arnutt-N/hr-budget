import { requireData, HttpError } from '@/composables/useApi'
import type { ApiResponse } from '@/types/api'
import { collectPages } from '@/lib/collectPages'

export async function fetchAllPages<T>(
  fetchPage: (page: number, perPage: number) => Promise<ApiResponse<T[]>>,
): Promise<T[]> {
  const perPage = 100
  const first = await fetchPage(1, perPage)
  const rows = requireData(first, 'โหลดข้อมูลไม่สำเร็จ')
  const { total_pages: totalPages, total } = first.meta ?? {}
  if (totalPages === 0 && total === 0 && Array.isArray(rows) && rows.length === 0) {
    return []
  }
  if (typeof totalPages !== 'number' || !Number.isInteger(totalPages) || totalPages < 1) {
    throw new HttpError('meta.total_pages ต้องเป็นจำนวนเต็มบวก')
  }
  const allRows = await collectPages(rows, totalPages, async (page) =>
    requireData(await fetchPage(page, perPage), 'โหลดข้อมูลไม่สำเร็จ'),
  )
  if (typeof total === 'number' && total !== allRows.length) {
    throw new HttpError('จำนวนแถวไม่ตรงกับ meta.total')
  }
  return allRows
}
