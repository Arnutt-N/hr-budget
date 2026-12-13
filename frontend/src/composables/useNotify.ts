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

  return {
    success(summary: string, detail?: string): void {
      show('success', summary, detail, detail !== undefined ? TOAST_LIFE_LONG_MS : TOAST_LIFE_SHORT_MS)
    },

    warn(summary: string, detail?: string): void {
      show('warn', summary, detail, TOAST_LIFE_LONG_MS)
    },

    error(summary: string, cause?: unknown, fallback?: string): void {
      const hasDetail = cause !== undefined || fallback !== undefined
      show(
        'error',
        summary,
        hasDetail ? errorMessage(cause, fallback ?? GENERIC_ERROR_MESSAGE) : undefined,
        TOAST_LIFE_LONG_MS,
      )
    },
  }
}
