import { useQuery, useMutation, useQueryClient } from '@tanstack/vue-query'
import type { MaybeRefOrGetter } from 'vue'
import {
  fetchNotifications,
  fetchUnreadCount,
  markNotificationRead,
  markAllNotificationsRead,
} from '@/api/notifications'
import { requireData, requireOk } from '@/composables/useApi'

const LIST_KEY = ['notifications'] as const
const UNREAD_KEY = ['notifications', 'unread'] as const

/** Unread badge count — polls every 60s (replaces the bell's manual setInterval). */
export function useUnreadCount() {
  return useQuery({
    queryKey: UNREAD_KEY,
    queryFn: async () => {
      const res = await fetchUnreadCount()
      return requireData(res, 'โหลดจำนวนแจ้งเตือนไม่สำเร็จ').unread_count
    },
    refetchInterval: 60_000,
  })
}

/** Notification list. Pass a reactive `enabled` so the bell only fetches when open. */
export function useNotificationList(enabled: MaybeRefOrGetter<boolean> = true) {
  return useQuery({
    queryKey: LIST_KEY,
    queryFn: async () => {
      const res = await fetchNotifications()
      return requireData(res, 'โหลดการแจ้งเตือนไม่สำเร็จ')
    },
    enabled,
  })
}

export function useMarkRead() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async (id: number) => {
      const res = await markNotificationRead(id)
      requireOk(res, 'ไม่สามารถทำเครื่องหมายอ่านได้')
    },
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: LIST_KEY })
      qc.invalidateQueries({ queryKey: UNREAD_KEY })
    },
  })
}

export function useMarkAllRead() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async () => {
      const res = await markAllNotificationsRead()
      requireOk(res, 'ไม่สามารถทำเครื่องหมายอ่านทั้งหมดได้')
    },
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: LIST_KEY })
      qc.invalidateQueries({ queryKey: UNREAD_KEY })
    },
  })
}
