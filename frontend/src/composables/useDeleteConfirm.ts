import { useConfirm } from 'primevue/useconfirm'

export function useDeleteConfirm() {
  const confirm = useConfirm()
  return function confirmDelete(options: {
    message: string
    accept: () => void | Promise<void>
    header?: string
  }): void {
    confirm.require({
      header: 'ยืนยันการลบ',
      acceptLabel: 'ลบ',
      rejectLabel: 'ยกเลิก',
      acceptClass: 'p-button-danger',
      ...options,
    })
  }
}
