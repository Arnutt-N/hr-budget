import { computed, ref } from 'vue'
import { useQuery, useMutation, useQueryClient } from '@tanstack/vue-query'
import type { CreateFiscalYear, FiscalYear, UpdateFiscalYear } from '@/types/fiscal-year'
import {
  fetchFiscalYears,
  createFiscalYear,
  updateFiscalYear,
  deleteFiscalYear,
  setCurrentFiscalYear,
} from '@/api/fiscalYears'
import { requireData, requireOk } from '@/composables/useApi'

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
      return requireData(res, 'โหลดข้อมูลไม่สำเร็จ')
    },
    staleTime: 5 * 60 * 1000,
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
      requireOk(res, 'ไม่สามารถสร้างปีงบประมาณได้')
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
      requireOk(res, 'ไม่สามารถแก้ไขปีงบประมาณได้')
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
      requireOk(res, 'ไม่สามารถลบปีงบประมาณได้')
    },
    onSuccess: () => invalidateFiscalYearCaches(qc),
  })
}

export function useSetCurrentFiscalYear() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async (id: number) => {
      const res = await setCurrentFiscalYear(id)
      requireOk(res, 'ไม่สามารถตั้งเป็นปีปัจจุบันได้')
      return res.data
    },
    onSuccess: () => invalidateFiscalYearCaches(qc),
  })
}

/** The year a page shows: follows the DB current year until the user picks another. */
export function useSelectedFiscalYear() {
  const current = useCurrentFiscalYear()
  const picked = ref<number | null>(null)
  const selected = computed<number>({
    get: () => picked.value ?? current.value,
    set: (value) => {
      picked.value = value
    },
  })
  return { current, selected }
}
