import { useConfirm } from 'primevue/useconfirm'
import type { ConfirmationOptions } from 'primevue/confirmationoptions'

export type ConfirmTone = 'danger' | 'primary'

export const PRIMARY_CONFIRM_GROUP = 'primary'

export interface AppConfirmOptions {
  tone: ConfirmTone
  header: string
  message: string
  accept: () => void | Promise<void>
  acceptLabel?: string
  rejectLabel?: string
}

const TONE_OPTIONS: Record<ConfirmTone, Partial<ConfirmationOptions>> = {
  danger: { acceptClass: 'p-button-danger', defaultFocus: 'reject' },
  primary: { group: PRIMARY_CONFIRM_GROUP },
}

export function useAppConfirm() {
  const confirm = useConfirm()
  return function confirmAction({
    tone,
    acceptLabel = 'ยืนยัน',
    rejectLabel = 'ยกเลิก',
    ...options
  }: AppConfirmOptions): void {
    confirm.require({ ...TONE_OPTIONS[tone], acceptLabel, rejectLabel, ...options })
  }
}
