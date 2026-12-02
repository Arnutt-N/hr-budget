export const DEFAULT_ERROR_MESSAGE = 'ไม่สามารถโหลดข้อมูลได้'

export function errorMessage(error: unknown, fallback = DEFAULT_ERROR_MESSAGE): string {
  if (error instanceof Error && error.message) return error.message
  if (typeof error === 'string' && error !== '') return error
  return fallback
}
