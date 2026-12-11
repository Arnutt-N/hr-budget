import { useQuery, useMutation, useQueryClient } from '@tanstack/vue-query'
import { fetchRoles, createRole, updateRole, deleteRole } from '@/api/rbac'
import type { CreateRolePayload, UpdateRolePayload } from '@/types/rbac'
import { requireData, requireOk } from '@/composables/useApi'

const QUERY_KEY = ['roles'] as const

export function useRoleList() {
  return useQuery({
    queryKey: QUERY_KEY,
    queryFn: async () => {
      const res = await fetchRoles()
      return requireData(res, 'โหลดบทบาทไม่สำเร็จ')
    },
    staleTime: 5 * 60 * 1000,
  })
}

export function useCreateRole() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async (data: CreateRolePayload) => {
      const res = await createRole(data)
      requireOk(res, 'สร้างบทบาทไม่สำเร็จ')
      return res.data
    },
    onSuccess: () => qc.invalidateQueries({ queryKey: QUERY_KEY }),
  })
}

export function useUpdateRole() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async ({ id, data }: { id: number; data: UpdateRolePayload }) => {
      const res = await updateRole(id, data)
      requireOk(res, 'แก้ไขบทบาทไม่สำเร็จ')
      return res.data
    },
    onSuccess: () => {
      void qc.invalidateQueries({ queryKey: QUERY_KEY })
      void qc.invalidateQueries({ queryKey: ['me', 'permissions'] })
      void qc.invalidateQueries({ queryKey: ['vault', 'capabilities'] })
    },
  })
}

export function useDeleteRole() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async (id: number) => {
      const res = await deleteRole(id)
      requireOk(res, 'ลบบทบาทไม่สำเร็จ')
    },
    onSuccess: () => {
      void qc.invalidateQueries({ queryKey: QUERY_KEY })
      void qc.invalidateQueries({ queryKey: ['me', 'permissions'] })
      void qc.invalidateQueries({ queryKey: ['vault', 'capabilities'] })
    },
  })
}
