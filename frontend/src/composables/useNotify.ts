import { useToast } from 'primevue/usetoast'
import { errorMessage } from '@/lib/errorMessage'

const TOAST_LIFE_SHORT_MS = 3000
const TOAST_LIFE_LONG_MS = 5000

export const GENERIC_ERROR_MESSAGE = 'เกิดข้อผิดพลาด'

type Severity = 'success' | 'warn' | 'error'

export function useNotify() {
  const toast = useToast()

  function show(severity: Severity, summary: string, detail: string | undefined, life: number): void {
    toast.add({ severity, summary, ...(detail !== undefined && { detail }), life })
  }

  function success(summary: string, detail?: string): void {
    show('success', summary, detail, detail !== undefined ? TOAST_LIFE_LONG_MS : TOAST_LIFE_SHORT_MS)
  }

  function failure(summary: string, cause: unknown, fallback = GENERIC_ERROR_MESSAGE): void {
    show('error', summary, errorMessage(cause, fallback), TOAST_LIFE_LONG_MS)
  }

  return {
    success,

    warn(summary: string, detail?: string): void {
      show('warn', summary, detail, TOAST_LIFE_LONG_MS)
    },

    error(summary: string, detail?: string): void {
      show('error', summary, detail, TOAST_LIFE_LONG_MS)
    },

    failure,

    async run(task: Promise<unknown>, messages: { success: string; error: string }): Promise<boolean> {
      try {
        await task
      } catch (e: unknown) {
        failure(messages.error, e)
        return false
      }
      success(messages.success)
      return true
    },
  }
}
