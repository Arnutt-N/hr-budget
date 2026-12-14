import { useAppConfirm } from '@/composables/useAppConfirm'

export function useDeleteConfirm() {
  const confirmAction = useAppConfirm()
  return function confirmDelete(options: {
    message: string
    accept: () => void | Promise<void>
    header?: string
  }): void {
    confirmAction({
      tone: 'danger',
      header: 'ยืนยันการลบ',
      acceptLabel: 'ลบ',
      ...options,
    })
  }
}
