import { useMutation, useQuery, useQueryClient } from '@tanstack/vue-query'
import { computed, type Ref } from 'vue'
import {
  fetchDisbursementKpi, fetchDisbursementKpiSettings, saveDisbursementKpiSettings,
} from '@/api/disbursementKpi'
import { requireData } from '@/composables/useApi'
import { orgIdsQueryKey, type OrgIdsInput } from '@/lib/orgHierarchyFilter'
import type { SaveDisbursementKpi } from '@/types/disbursement-kpi'

const SETTINGS_KEY = ['disbursement-kpi'] as const
const RESULT_KEY = ['dashboard', 'disbursement-kpi'] as const

export function useDisbursementKpiSettings(year: Ref<number | undefined>) {
  return useQuery({
    queryKey: computed(() => [...SETTINGS_KEY, year.value ?? null]),
    queryFn: async () => {
      const res = await fetchDisbursementKpiSettings(year.value as number)
      return requireData(res, 'โหลดเป้าหมายการเบิกจ่ายไม่สำเร็จ')
    },
    enabled: computed(() => (year.value ?? 0) > 0),
  })
}

export function useSaveDisbursementKpiSettings() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async (data: SaveDisbursementKpi) => {
      const res = await saveDisbursementKpiSettings(data)
      return requireData(res, 'บันทึกเป้าหมายการเบิกจ่ายไม่สำเร็จ')
    },
    onSuccess: (settings) => {
      qc.setQueryData([...SETTINGS_KEY, settings.fiscal_year], settings)
      void qc.invalidateQueries({ queryKey: RESULT_KEY })
    },
  })
}

export function useDisbursementKpi(
  year: Ref<number | undefined>,
  orgIds: Ref<OrgIdsInput>,
  exactOrgs?: Ref<boolean>,
) {
  return useQuery({
    queryKey: computed(() => [
      ...RESULT_KEY,
      year.value ?? null,
      orgIdsQueryKey(orgIds.value, exactOrgs?.value ?? false),
    ]),
    queryFn: async () => {
      const res = await fetchDisbursementKpi(
        year.value as number,
        orgIds.value,
        exactOrgs?.value ?? false,
      )
      return requireData(res, 'โหลดตัวชี้วัดการเบิกจ่ายไม่สำเร็จ')
    },
    enabled: computed(() => (year.value ?? 0) > 0),
  })
}
