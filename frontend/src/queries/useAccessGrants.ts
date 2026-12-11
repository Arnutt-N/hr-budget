import { computed, unref, type MaybeRef } from 'vue'
import { useQuery, useMutation, useQueryClient } from '@tanstack/vue-query'
import { fetchUserGrants, createGrant, deleteGrant } from '@/api/rbac'
import type { AssignGrantPayload } from '@/types/rbac'
import { requireData, requireOk } from '@/composables/useApi'

const userGrantsKey = (userId: number) => ['users', userId, 'access-grants'] as const

export function useUserGrants(userId: MaybeRef<number>) {
  const id = computed(() => unref(userId))
  return useQuery({
    queryKey: computed(() => userGrantsKey(id.value)),
    queryFn: async () => {
      const res = await fetchUserGrants(id.value)
      return requireData(res, 'โหลดสิทธิ์ผู้ใช้ไม่สำเร็จ')
    },
    enabled: computed(() => id.value > 0),
  })
}

export function useCreateGrant(userId: MaybeRef<number>) {
  const qc = useQueryClient()
  const id = computed(() => unref(userId))
  return useMutation({
    mutationFn: async (data: AssignGrantPayload) => {
      const res = await createGrant(id.value, data)
      requireOk(res, 'มอบสิทธิ์ไม่สำเร็จ')
      return res.data
    },
    onSuccess: () => {
      void qc.invalidateQueries({ queryKey: userGrantsKey(id.value) })
      void qc.invalidateQueries({ queryKey: ['me', 'permissions'] })
      void qc.invalidateQueries({ queryKey: ['vault', 'capabilities'] })
    },
  })
}

export function useDeleteGrant(userId: MaybeRef<number>) {
  const qc = useQueryClient()
  const id = computed(() => unref(userId))
  return useMutation({
    mutationFn: async (grantId: number) => {
      const res = await deleteGrant(grantId)
      requireOk(res, 'ถอนสิทธิ์ไม่สำเร็จ')
    },
    onSuccess: () => {
      void qc.invalidateQueries({ queryKey: userGrantsKey(id.value) })
      void qc.invalidateQueries({ queryKey: ['me', 'permissions'] })
      void qc.invalidateQueries({ queryKey: ['vault', 'capabilities'] })
    },
  })
}
