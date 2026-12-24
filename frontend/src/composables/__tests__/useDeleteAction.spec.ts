import { beforeEach, describe, expect, test, vi } from 'vitest'
import { useDeleteAction } from '../useDeleteAction'

const { requireMock, addMock } = vi.hoisted(() => ({ requireMock: vi.fn(), addMock: vi.fn() }))

vi.mock('primevue/useconfirm', () => ({ useConfirm: () => ({ require: requireMock }) }))
vi.mock('primevue/usetoast', () => ({ useToast: () => ({ add: addMock }) }))

function confirmation(): { header: string; message: string; acceptLabel: string; accept: () => Promise<void> } {
  return requireMock.mock.calls.at(-1)?.[0]
}

describe('useDeleteAction', () => {
  beforeEach(() => {
    requireMock.mockReset()
    addMock.mockReset()
  })

  test('asks with the delete confirm and deletes nothing until accepted', () => {
    const mutateAsync = vi.fn().mockResolvedValue(undefined)

    useDeleteAction({ mutateAsync }, { success: 'ลบสำนัก/กองสำเร็จ' })('ยืนยันลบสำนัก/กอง "กองแผน"?', 10)

    expect(confirmation()).toMatchObject({ header: 'ยืนยันการลบ', message: 'ยืนยันลบสำนัก/กอง "กองแผน"?', acceptLabel: 'ลบ' })
    expect(mutateAsync).not.toHaveBeenCalled()
    expect(addMock).not.toHaveBeenCalled()
  })

  test('accepting deletes the row and shows the success toast', async () => {
    const mutateAsync = vi.fn().mockResolvedValue(undefined)
    const onDeleted = vi.fn()

    useDeleteAction({ mutateAsync }, { success: 'ลบสำนัก/กองสำเร็จ', onDeleted })('ลบ?', 10)
    await confirmation().accept()

    expect(mutateAsync).toHaveBeenCalledWith(10)
    expect(addMock).toHaveBeenCalledOnce()
    expect(addMock).toHaveBeenCalledWith({ severity: 'success', summary: 'ลบสำนัก/กองสำเร็จ', life: 3000 })
    expect(onDeleted).toHaveBeenCalledOnce()
  })

  test('a failed delete shows ลบไม่สำเร็จ with the server message and skips onDeleted', async () => {
    const mutateAsync = vi.fn().mockRejectedValue(new Error('ข้อมูลถูกใช้งานอยู่'))
    const onDeleted = vi.fn()

    useDeleteAction({ mutateAsync }, { success: 'ลบสำนัก/กองสำเร็จ', onDeleted })('ลบ?', 10)
    await confirmation().accept()

    expect(addMock).toHaveBeenCalledOnce()
    expect(addMock).toHaveBeenCalledWith({
      severity: 'error',
      summary: 'ลบไม่สำเร็จ',
      detail: 'ข้อมูลถูกใช้งานอยู่',
      life: 5000,
    })
    expect(onDeleted).not.toHaveBeenCalled()
  })

  test('a caller header replaces the default and the delete label stays', () => {
    useDeleteAction({ mutateAsync: vi.fn() }, { success: 'ลบบทบาทสำเร็จ', header: 'ยืนยันลบบทบาท' })('ลบ?', 1)

    expect(confirmation()).toMatchObject({ header: 'ยืนยันลบบทบาท', acceptLabel: 'ลบ' })
  })
})
