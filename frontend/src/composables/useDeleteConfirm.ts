import { useAppConfirm } from '@/composables/useAppConfirm'

export function useDeleteConfirm() {
  const confirmAction = useAppConfirm()
  return function confirmDelete({
    header = 'ยืนยันการลบ',
    ...options
  }: {
    message: string
    accept: () => void | Promise<void>
    header?: string
  }): void {
    confirmAction({ tone: 'danger', header, acceptLabel: 'ลบ', ...options })
  }
}
