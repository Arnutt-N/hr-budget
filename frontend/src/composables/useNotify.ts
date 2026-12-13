import { useToast } from 'primevue/usetoast'
import { errorMessage } from '@/lib/errorMessage'

/** How long a toast stays, in ms. One that carries a detail line needs longer to read. */
const TOAST_LIFE_SHORT_MS = 3000
const TOAST_LIFE_LONG_MS = 5000

/** Shown when a failure has no message of its own. */
export const GENERIC_ERROR_MESSAGE = 'เกิดข้อผิดพลาด'

type Severity = 'success' | 'warn' | 'error'

/**
 * The one way to raise a toast, so every page shares the severity, the display
 * time and the fallback text. Call it from `setup`, like `useToast`.
 */
export function useNotify() {
  const toast = useToast()

  function show(severity: Severity, summary: string, detail: string | undefined, life: number): void {
    toast.add({ severity, summary, ...(detail !== undefined && { detail }), life })
  }

  return {
    /** A confirmation. Pass `detail` for a second line (it stays longer). */
    success(summary: string, detail?: string): void {
      show('success', summary, detail, detail !== undefined ? TOAST_LIFE_LONG_MS : TOAST_LIFE_SHORT_MS)
    },

    /** The action went through only in part, or needs a follow-up. */
    warn(summary: string, detail?: string): void {
      show('warn', summary, detail, TOAST_LIFE_LONG_MS)
    },

    /**
     * A failure. `cause` is whatever was caught (or a ready-made detail string);
     * its message becomes the detail line. With neither `cause` nor `fallback`
     * there is no detail line. `fallback` replaces the generic text when the
     * cause has no message of its own.
     */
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
