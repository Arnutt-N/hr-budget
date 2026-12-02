import { useQuery, useMutation, useQueryClient } from '@tanstack/vue-query'
import type { CreateUser, UpdateUser } from '@/types/user'
import { fetchUsers, createUser, updateUser, deleteUser } from '@/api/users'
import { requireData, requireOk } from '@/composables/useApi'

const QUERY_KEY = ['users'] as const

export function useUserList() {
  return useQuery({
    queryKey: QUERY_KEY,
    queryFn: async () => {
      const res = await fetchUsers()
      return requireData(res, 'โหลดข้อมูลไม่สำเร็จ')
    },
  })
}

export function useCreateUser() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async (data: CreateUser) => {
      const res = await createUser(data)
      requireOk(res, 'ไม่สามารถสร้างผู้ใช้ได้')
      return res.data
    },
    onSuccess: () => qc.invalidateQueries({ queryKey: QUERY_KEY }),
  })
}

export function useUpdateUser() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async ({ id, data }: { id: number; data: UpdateUser }) => {
      const res = await updateUser(id, data)
      requireOk(res, 'ไม่สามารถแก้ไขผู้ใช้ได้')
      return res.data
    },
    onSuccess: () => qc.invalidateQueries({ queryKey: QUERY_KEY }),
  })
}

export function useDeleteUser() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async (id: number) => {
      const res = await deleteUser(id)
      requireOk(res, 'ไม่สามารถลบผู้ใช้ได้')
    },
    onSuccess: () => qc.invalidateQueries({ queryKey: QUERY_KEY }),
  })
}
