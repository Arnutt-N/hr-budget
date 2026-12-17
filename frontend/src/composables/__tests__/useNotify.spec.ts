import { beforeEach, describe, expect, expectTypeOf, test, vi } from 'vitest'
import { GENERIC_ERROR_MESSAGE, useNotify } from '../useNotify'

const { addMock } = vi.hoisted(() => ({ addMock: vi.fn() }))

vi.mock('primevue/usetoast', () => ({ useToast: () => ({ add: addMock }) }))

function lastToast(): Record<string, unknown> {
  return addMock.mock.calls.at(-1)?.[0] as Record<string, unknown>
}

describe('useNotify', () => {
  beforeEach(() => addMock.mockReset())

  describe('success', () => {
    test('a bare confirmation is short and has no detail line', () => {
      useNotify().success('บันทึกสำเร็จ')

      expect(lastToast()).toStrictEqual({ severity: 'success', summary: 'บันทึกสำเร็จ', life: 3000 })
    })

    test('a confirmation with a detail line stays longer', () => {
      useNotify().success('สร้างโครงสร้างโฟลเดอร์สำเร็จ', 'เพิ่ม 5 โฟลเดอร์')

      expect(lastToast()).toStrictEqual({
        severity: 'success',
        summary: 'สร้างโครงสร้างโฟลเดอร์สำเร็จ',
        detail: 'เพิ่ม 5 โฟลเดอร์',
        life: 5000,
      })
    })
  })

  describe('warn', () => {
    test('uses the long display time with or without a detail', () => {
      const notify = useNotify()

      notify.warn('ส่งอนุมัติไม่สำเร็จ', 'บันทึกร่างแล้ว')
      expect(lastToast()).toStrictEqual({
        severity: 'warn',
        summary: 'ส่งอนุมัติไม่สำเร็จ',
        detail: 'บันทึกร่างแล้ว',
        life: 5000,
      })

      notify.warn('คำขอนี้ไม่อยู่ในสถานะที่แก้ไขได้')
      expect(lastToast()).toStrictEqual({ severity: 'warn', summary: 'คำขอนี้ไม่อยู่ในสถานะที่แก้ไขได้', life: 5000 })
    })
  })

  describe('error', () => {
    test('shows the detail text as it is', () => {
      useNotify().error('กรุณากรอกข้อมูลให้ครบ', 'ยังขาด: ชื่อ')

      expect(lastToast()).toStrictEqual({
        severity: 'error',
        summary: 'กรุณากรอกข้อมูลให้ครบ',
        detail: 'ยังขาด: ชื่อ',
        life: 5000,
      })
    })

    test('without a detail there is no detail line', () => {
      useNotify().error('อัตราขั้นสูงต้องไม่ต่ำกว่าขั้นต่ำ')

      expect(lastToast()).toStrictEqual({ severity: 'error', summary: 'อัตราขั้นสูงต้องไม่ต่ำกว่าขั้นต่ำ', life: 5000 })
    })

    test('takes detail text only, so a caught error goes through failure()', () => {
      expectTypeOf(useNotify().error).parameter(1).toEqualTypeOf<string | undefined>()
    })
  })

  describe('failure', () => {
    test('shows the message of a caught Error as the detail', () => {
      useNotify().failure('ลบไม่สำเร็จ', new Error('ข้อมูลถูกใช้งานอยู่'))

      expect(lastToast()).toStrictEqual({
        severity: 'error',
        summary: 'ลบไม่สำเร็จ',
        detail: 'ข้อมูลถูกใช้งานอยู่',
        life: 5000,
      })
    })

    test.each([
      ['an Error with an empty message', new Error('')],
      ['a non-Error value', { code: 500 }],
    ])('falls back to the generic text for %s', (_label, cause) => {
      useNotify().failure('บันทึกไม่สำเร็จ', cause)

      expect(lastToast().detail).toBe(GENERIC_ERROR_MESSAGE)
    })

    test('a caller fallback replaces the generic text', () => {
      useNotify().failure('ลบไฟล์ไม่สำเร็จ', new Error(''), 'ลองอีกครั้ง')

      expect(lastToast().detail).toBe('ลองอีกครั้ง')
    })
  })

  describe('run', () => {
    const messages = { success: 'บันทึกสำเร็จ', error: 'บันทึกไม่สำเร็จ' }

    test('a fulfilled task shows only the success toast and reports true', async () => {
      const done = await useNotify().run(Promise.resolve({ id: 1 }), messages)

      expect(done).toBe(true)
      expect(addMock).toHaveBeenCalledOnce()
      expect(lastToast()).toStrictEqual({ severity: 'success', summary: 'บันทึกสำเร็จ', life: 3000 })
    })

    test('a rejected task shows only the failure toast with its message and reports false', async () => {
      const done = await useNotify().run(Promise.reject(new Error('รหัสซ้ำ')), messages)

      expect(done).toBe(false)
      expect(addMock).toHaveBeenCalledOnce()
      expect(lastToast()).toStrictEqual({ severity: 'error', summary: 'บันทึกไม่สำเร็จ', detail: 'รหัสซ้ำ', life: 5000 })
    })
  })
})
