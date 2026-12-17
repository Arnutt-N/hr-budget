import { useConfirm } from 'primevue/useconfirm'
import type { ConfirmationOptions } from 'primevue/confirmationoptions'

export type ConfirmTone = 'danger' | 'primary'

export interface AppConfirmOptions {
  tone: ConfirmTone
  header: string
  message: string
  accept: () => void | Promise<void>
  acceptLabel?: string
  rejectLabel?: string
}

export interface AppConfirmation extends ConfirmationOptions {
  tone: ConfirmTone
}

export function useAppConfirm() {
  const confirm = useConfirm()
  return function confirmAction({ acceptLabel = 'ยืนยัน', rejectLabel = 'ยกเลิก', ...options }: AppConfirmOptions): void {
    const confirmation: AppConfirmation = { acceptLabel, rejectLabel, ...options }
    confirm.require(confirmation)
  }
}
