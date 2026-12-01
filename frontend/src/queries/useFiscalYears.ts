import { computed } from 'vue'
import { useQuery, useMutation, useQueryClient } from '@tanstack/vue-query'
import type { CreateFiscalYear, FiscalYear, UpdateFiscalYear } from '@/types/fiscal-year'
import {
  fetchFiscalYears,
  createFiscalYear,
  updateFiscalYear,
  deleteFiscalYear,
  setCurrentFiscalYear,
} from '@/api/fiscalYears'

const QUERY_KEY = ['fiscal-years'] as const
const REPORT_YEARS_KEY = ['fiscal-code-report-years'] as const
const REPORTS_KEY = ['fiscal-code-reports'] as const

function invalidateFiscalYearCaches(qc: ReturnType<typeof useQueryClient>): void {
  void qc.invalidateQueries({ queryKey: QUERY_KEY })
  void qc.invalidateQueries({ queryKey: REPORT_YEARS_KEY })
  void qc.invalidateQueries({ queryKey: REPORTS_KEY })
}

export function useFiscalYearList() {
  return useQuery({
    queryKey: QUERY_KEY,
    queryFn: async () => {
      const res = await fetchFiscalYears()
      if (!res.success || !res.data) throw new Error(res.error ?? 'โหลดข้อมูลไม่สำเร็จ')
      return res.data
    },
  })
}

/** Thai label for a fiscal year — "2569 (ปีปัจจุบัน)" when it is the current year. */
export function fiscalYearLabel(fy: Pick<FiscalYear, 'year' | 'is_current'>): string {
  return `${fy.year}${fy.is_current ? ' (ปีปัจจุบัน)' : ''}`
}

/**
 * The current fiscal year as the DB defines it (`is_current = 1`), not from
 * the viewer's OS clock. Falls back to the Oct-1 boundary rule only when the
 * list has no current row (e.g. before seeding).
 */
export function useCurrentFiscalYear() {
  const { data } = useFiscalYearList()
  return computed<number>(() => {
    // The list API returns is_current as 0/1 (see types/fiscal-year.ts).
    const current = (data.value ?? []).find((fy) => Boolean(fy.is_current))
    if (current) return current.year

    const now = new Date()
    const beYear = now.getFullYear() + 543
    return now.getMonth() + 1 >= 10 ? beYear + 1 : beYear
  })
}

/** Select options over the fiscal-year list, marking the current year. */
export function useFiscalYearOptions() {
  const { data } = useFiscalYearList()
  return computed(() =>
    (data.value ?? []).map((fy) => ({
      label: fiscalYearLabel(fy),
      value: fy.year,
    })),
  )
}

export function useCreateFiscalYear() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async (data: CreateFiscalYear) => {
      const res = await createFiscalYear(data)
      if (!res.success) throw new Error(res.error ?? 'ไม่สามารถสร้างปีงบประมาณได้')
      return res.data
    },
    onSuccess: () => invalidateFiscalYearCaches(qc),
  })
}

export function useUpdateFiscalYear() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async ({ id, data }: { id: number; data: UpdateFiscalYear }) => {
      const res = await updateFiscalYear(id, data)
      if (!res.success) throw new Error(res.error ?? 'ไม่สามารถแก้ไขปีงบประมาณได้')
      return res.data
    },
    onSuccess: () => invalidateFiscalYearCaches(qc),
  })
}

export function useDeleteFiscalYear() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async (id: number) => {
      const res = await deleteFiscalYear(id)
      if (!res.success) throw new Error(res.error ?? 'ไม่สามารถลบปีงบประมาณได้')
    },
    onSuccess: () => invalidateFiscalYearCaches(qc),
  })
}

export function useSetCurrentFiscalYear() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async (id: number) => {
      const res = await setCurrentFiscalYear(id)
      if (!res.success) throw new Error(res.error ?? 'ไม่สามารถตั้งเป็นปีปัจจุบันได้')
      return res.data
    },
    onSuccess: () => invalidateFiscalYearCaches(qc),
  })
}
