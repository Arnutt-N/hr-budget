import { useMutation, useQuery, useQueryClient } from '@tanstack/vue-query'
import { computed, type Ref } from 'vue'
import { fetchCapitalItems, saveCapitalItems } from '@/api/capitalItems'
import { requireData } from '@/composables/useApi'
import type { SaveCapitalItems } from '@/types/capital-item'

const QUERY_KEY = ['capital-items'] as const

export function useCapitalItems(year: Ref<number | undefined>) {
  return useQuery({
    queryKey: computed(() => [...QUERY_KEY, year.value ?? null]),
    queryFn: async () => {
      const res = await fetchCapitalItems(year.value as number)
      return requireData(res, 'โหลดรายการรายจ่ายลงทุนไม่สำเร็จ')
    },
    enabled: computed(() => (year.value ?? 0) > 0),
  })
}

export function useSaveCapitalItems() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async (data: SaveCapitalItems) => {
      const res = await saveCapitalItems(data)
      return requireData(res, 'บันทึกรายการรายจ่ายลงทุนไม่สำเร็จ')
    },
    onSuccess: (settings) => {
      qc.setQueryData([...QUERY_KEY, settings.fiscal_year], settings)
      void qc.invalidateQueries({ queryKey: ['dashboard', 'expense-types'] })
    },
  })
}
