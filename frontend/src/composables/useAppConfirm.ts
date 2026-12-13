import { useConfirm } from 'primevue/useconfirm'
import type { ConfirmationOptions } from 'primevue/confirmationoptions'

/**
 * 'danger' destroys or discards data: red accept button, focus on cancel.
 * 'primary' is a plain yes/no: blue accept button, question icon.
 */
export type ConfirmTone = 'danger' | 'primary'

/** The AppLayout ConfirmDialog instance that renders the question icon. */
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

/**
 * The one way to open a confirm box, so every box shares labels, accept button
 * colour, default focus and icon. Needs the ConfirmDialog instances in AppLayout.
 */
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
