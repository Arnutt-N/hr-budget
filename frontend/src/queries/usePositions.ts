import { useQuery, useMutation, useQueryClient } from '@tanstack/vue-query'
import type { CreatePosition, UpdatePosition, CreatePositionVersion } from '@/types/position'
import {
  fetchPositions,
  createPosition,
  updatePosition,
  deletePosition,
  fetchPositionVersions,
  createPositionVersion,
  type PositionFilters,
} from '@/api/positions'
import type { Ref } from 'vue'
import { computed, toValue, type MaybeRef } from 'vue'
import { requireData, requireOk } from '@/composables/useApi'
import { collectPages } from '@/lib/collectPages'

const QUERY_KEY = ['positions'] as const

export function usePositionList(filters: Ref<PositionFilters>) {
  return useQuery({
    queryKey: computed(() => [...QUERY_KEY, filters.value]),
    staleTime: 5 * 60 * 1000,
    queryFn: async () => {
      const snapshot = { ...filters.value }
      const first = await fetchPositions(snapshot)
      const firstRows = requireData(first, 'โหลดข้อมูลไม่สำเร็จ')
      // The server caps per_page at 100, so later pages are fetched in small
      // batches to keep every position in the table and selects.
      const totalPages = Number(first.meta?.total_pages ?? 1)
      return collectPages(firstRows, totalPages, async (page) =>
        requireData(await fetchPositions(snapshot, page), 'โหลดข้อมูลไม่สำเร็จ'),
      )
    },
  })
}

export function usePositionPage(filters: Ref<PositionFilters>, page: MaybeRef<number>, perPage = 10) {
  return useQuery({
    queryKey: computed(() => [...QUERY_KEY, 'page', filters.value, toValue(page), perPage]),
    staleTime: 5 * 60 * 1000,
    queryFn: async () => {
      const res = await fetchPositions({ ...filters.value }, toValue(page), perPage)
      return {
        rows: requireData(res, 'โหลดข้อมูลไม่สำเร็จ'),
        total: Number(res.meta?.total ?? 0),
      }
    },
  })
}

export function useCreatePosition() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async (data: CreatePosition) => {
      const res = await createPosition(data)
      requireOk(res, 'ไม่สามารถสร้างอัตรากำลังได้')
      return res.data
    },
    onSuccess: () => qc.invalidateQueries({ queryKey: QUERY_KEY }),
  })
}

export function useUpdatePosition() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async ({ id, data }: { id: number; data: UpdatePosition }) => {
      const res = await updatePosition(id, data)
      requireOk(res, 'ไม่สามารถแก้ไขอัตรากำลังได้')
      return res.data
    },
    onSuccess: () => qc.invalidateQueries({ queryKey: QUERY_KEY }),
  })
}

export function useDeletePosition() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async (id: number) => {
      const res = await deletePosition(id)
      requireOk(res, 'ไม่สามารถลบอัตรากำลังได้')
    },
    onSuccess: () => qc.invalidateQueries({ queryKey: QUERY_KEY }),
  })
}

export function usePositionVersions(id: Ref<number | null>) {
  return useQuery({
    queryKey: computed(() => ['position-versions', id.value]),
    enabled: computed(() => id.value !== null),
    staleTime: 5 * 60 * 1000,
    queryFn: async () => {
      const res = await fetchPositionVersions(id.value!)
      return requireData(res, 'โหลดข้อมูลไม่สำเร็จ')
    },
  })
}

export function useCreatePositionVersion() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async ({ id, data }: { id: number; data: CreatePositionVersion }) => {
      const res = await createPositionVersion(id, data)
      requireOk(res, 'ไม่สามารถเพิ่มเวอร์ชันได้')
      return res.data
    },
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: QUERY_KEY })
      qc.invalidateQueries({ queryKey: ['position-versions'] })
    },
  })
}
