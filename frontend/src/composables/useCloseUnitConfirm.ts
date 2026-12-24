import { useAppConfirm } from '@/composables/useAppConfirm'

export function useCloseUnitConfirm() {
  const confirmAction = useAppConfirm()
  return (name: string, openSubUnits: number, accept: () => void | Promise<void>): void =>
    confirmAction({
      tone: 'danger',
      header: 'ยืนยันการปิดใช้งาน',
      message: openSubUnits
        ? `ปิด "${name}" และหน่วยย่อยที่เปิดอยู่อีก ${openSubUnits} หน่วย การเปิดกลับจะไม่เปิดหน่วยย่อยให้ ต้องเปิดเองทีละหน่วย`
        : `ยืนยันปิดใช้งาน "${name}"?`,
      acceptLabel: 'ปิดใช้งาน',
      accept,
    })
}
