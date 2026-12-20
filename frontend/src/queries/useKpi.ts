import { useQuery, useMutation, useQueryClient } from '@tanstack/vue-query'
import { computed, type Ref } from 'vue'
import {
  createKpiActual,
  createKpiDefinition,
  createKpiTarget,
  deleteKpiDefinition,
  deleteKpiTarget,
  fetchKpiActuals,
  fetchKpiDashboard,
  fetchKpiDefinitions,
  fetchKpiSources,
  fetchKpiTarget,
  fetchKpiTargets,
  verifyKpiActual,
  updateKpiDefinition,
  updateKpiTarget,
  type KpiTargetFilters,
} from '@/api/kpi'
import { requireData, requireOk } from '@/composables/useApi'
import type {
  KpiActualPayload,
  KpiDefinitionPayload,
  KpiLevel,
  KpiTargetPayload,
  KpiVerifyPayload,
} from '@/types/kpi'

const KEY = ['kpi'] as const
const DEFINITIONS_KEY = [...KEY, 'definitions'] as const
const TARGETS_KEY = [...KEY, 'targets'] as const
const ACTUALS_KEY = [...KEY, 'actuals'] as const
const DASHBOARD_KEY = [...KEY, 'dashboard'] as const

export function useKpiSources() {
  return useQuery({
    queryKey: [...KEY, 'sources'],
    queryFn: async () => {
      const res = await fetchKpiSources()
      return requireData(res, 'โหลดแหล่งข้อมูล KPI ไม่สำเร็จ')
    },
    staleTime: 10 * 60 * 1000,
  })
}

export function useKpiDefinitions(
  fiscalYear: Ref<number | undefined>,
  kpiLevel?: Ref<KpiLevel | null>,
  kpiSourceId?: Ref<number | null>,
) {
  return useQuery({
    queryKey: computed(() => [
      ...DEFINITIONS_KEY,
      fiscalYear.value,
      kpiLevel?.value ?? null,
      kpiSourceId?.value ?? null,
    ]),
    queryFn: async () => {
      const res = await fetchKpiDefinitions({
        fiscalYear: fiscalYear.value as number,
        kpiLevel: kpiLevel?.value,
        kpiSourceId: kpiSourceId?.value,
      })
      return requireData(res, 'โหลดนิยาม KPI ไม่สำเร็จ')
    },
    enabled: computed(() => (fiscalYear.value ?? 0) > 0),
  })
}

export function useKpiTargets(filters: Ref<KpiTargetFilters>) {
  return useQuery({
    queryKey: computed(() => [
      ...TARGETS_KEY,
      filters.value.fiscalYear ?? null,
      filters.value.kpiLevel ?? null,
      filters.value.kpiDefinitionId ?? null,
      filters.value.orgId ?? null,
    ]),
    queryFn: async () => {
      const res = await fetchKpiTargets(filters.value)
      return requireData(res, 'โหลดเป้าหมาย KPI ไม่สำเร็จ')
    },
    enabled: computed(() => (filters.value.fiscalYear ?? 0) > 0),
  })
}

/** Full target detail incl. owners — the list endpoint omits them. */
export function useKpiTargetDetail(id: Ref<number | null>) {
  return useQuery({
    queryKey: computed(() => [...TARGETS_KEY, 'detail', id.value]),
    queryFn: async () => {
      const res = await fetchKpiTarget(id.value as number)
      return requireData(res, 'โหลดรายละเอียดเป้าหมาย KPI ไม่สำเร็จ')
    },
    enabled: computed(() => (id.value ?? 0) > 0),
  })
}

export function useKpiDashboard(
  fiscalYear: Ref<number | undefined>,
  kpiLevel: Ref<KpiLevel>,
  quarter: Ref<number | null>,
) {
  return useQuery({
    queryKey: computed(() => [
      ...DASHBOARD_KEY,
      fiscalYear.value,
      kpiLevel.value,
      quarter.value,
    ]),
    queryFn: async () => {
      const res = await fetchKpiDashboard({
        fiscalYear: fiscalYear.value as number,
        kpiLevel: kpiLevel.value,
        quarter: quarter.value,
      })
      return requireData(res, 'โหลดข้อมูล KPI ไม่สำเร็จ')
    },
    enabled: computed(() => (fiscalYear.value ?? 0) > 0),
  })
}

export function useKpiActuals(fiscalYear: Ref<number>, kpiTargetId?: Ref<number | null>) {
  return useQuery({
    queryKey: computed(() => [...ACTUALS_KEY, fiscalYear.value, kpiTargetId?.value ?? null]),
    queryFn: async () => {
      const res = await fetchKpiActuals({
        fiscalYear: fiscalYear.value,
        kpiTargetId: kpiTargetId?.value ?? undefined,
      })
      return requireData(res, 'โหลดผลการดำเนินงาน KPI ไม่สำเร็จ')
    },
    enabled: computed(() => fiscalYear.value > 0),
  })
}

function useInvalidate(keys: readonly (readonly unknown[])[]) {
  const qc = useQueryClient()
  return () => {
    for (const queryKey of keys) void qc.invalidateQueries({ queryKey })
  }
}

export function useCreateKpiDefinition() {
  const invalidate = useInvalidate([DEFINITIONS_KEY, DASHBOARD_KEY])
  return useMutation({
    mutationFn: async (payload: KpiDefinitionPayload) => {
      const res = await createKpiDefinition(payload)
      requireOk(res, 'ไม่สามารถสร้างนิยาม KPI ได้')
      return res.data
    },
    onSuccess: invalidate,
  })
}

export function useUpdateKpiDefinition() {
  const invalidate = useInvalidate([DEFINITIONS_KEY, TARGETS_KEY, DASHBOARD_KEY])
  return useMutation({
    mutationFn: async ({ id, payload }: { id: number; payload: KpiDefinitionPayload }) => {
      const res = await updateKpiDefinition(id, payload)
      requireOk(res, 'ไม่สามารถแก้ไขนิยาม KPI ได้')
      return res.data
    },
    onSuccess: invalidate,
  })
}

export function useDeleteKpiDefinition() {
  const invalidate = useInvalidate([DEFINITIONS_KEY, TARGETS_KEY, DASHBOARD_KEY])
  return useMutation({
    mutationFn: async (id: number) => {
      const res = await deleteKpiDefinition(id)
      requireOk(res, 'ไม่สามารถลบนิยาม KPI ได้')
    },
    onSuccess: invalidate,
  })
}

export function useCreateKpiTarget() {
  const invalidate = useInvalidate([TARGETS_KEY, DASHBOARD_KEY])
  return useMutation({
    mutationFn: async (payload: KpiTargetPayload) => {
      const res = await createKpiTarget(payload)
      requireOk(res, 'ไม่สามารถสร้างเป้าหมาย KPI ได้')
      return res.data
    },
    onSuccess: invalidate,
  })
}

export function useUpdateKpiTarget() {
  const invalidate = useInvalidate([TARGETS_KEY, DASHBOARD_KEY])
  return useMutation({
    mutationFn: async ({ id, payload }: { id: number; payload: KpiTargetPayload }) => {
      const res = await updateKpiTarget(id, payload)
      requireOk(res, 'ไม่สามารถแก้ไขเป้าหมาย KPI ได้')
      return res.data
    },
    onSuccess: invalidate,
  })
}

export function useDeleteKpiTarget() {
  const invalidate = useInvalidate([TARGETS_KEY, DASHBOARD_KEY])
  return useMutation({
    mutationFn: async (id: number) => {
      const res = await deleteKpiTarget(id)
      requireOk(res, 'ไม่สามารถลบเป้าหมาย KPI ได้')
    },
    onSuccess: invalidate,
  })
}

export function useRecordKpiActual() {
  const invalidate = useInvalidate([ACTUALS_KEY, TARGETS_KEY, DASHBOARD_KEY])
  return useMutation({
    mutationFn: async (payload: KpiActualPayload) => {
      const res = await createKpiActual(payload)
      requireOk(res, 'ไม่สามารถบันทึกผลการดำเนินงาน KPI ได้')
      return res.data
    },
    onSuccess: invalidate,
  })
}

export function useVerifyKpiActual() {
  const invalidate = useInvalidate([ACTUALS_KEY, TARGETS_KEY, DASHBOARD_KEY])
  return useMutation({
    mutationFn: async ({ id, payload }: { id: number; payload: KpiVerifyPayload }) => {
      const res = await verifyKpiActual(id, payload)
      requireOk(res, 'ไม่สามารถตรวจสอบผลการดำเนินงาน KPI ได้')
      return res.data
    },
    onSuccess: invalidate,
  })
}
