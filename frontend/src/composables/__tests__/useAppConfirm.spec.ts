import { beforeEach, describe, expect, test, vi } from 'vitest'
import { PRIMARY_CONFIRM_GROUP, useAppConfirm } from '../useAppConfirm'
import { useDeleteConfirm } from '../useDeleteConfirm'

const { requireMock } = vi.hoisted(() => ({ requireMock: vi.fn() }))

vi.mock('primevue/useconfirm', () => ({ useConfirm: () => ({ require: requireMock }) }))

function lastOptions(): Record<string, unknown> {
  return requireMock.mock.calls.at(-1)?.[0] as Record<string, unknown>
}

describe('useAppConfirm', () => {
  beforeEach(() => requireMock.mockReset())

  test('danger tone: red accept button, focus on cancel, warning-icon dialog', () => {
    useAppConfirm()({ tone: 'danger', header: 'h', message: 'm', accept: vi.fn() })

    expect(lastOptions()).toMatchObject({
      acceptClass: 'p-button-danger',
      defaultFocus: 'reject',
      acceptLabel: 'ยืนยัน',
      rejectLabel: 'ยกเลิก',
    })
    // No group = the default ConfirmDialog instance, which shows the warning icon.
    expect(lastOptions()).not.toHaveProperty('group')
  })

  test('primary tone: blue accept button on the question-icon dialog', () => {
    useAppConfirm()({ tone: 'primary', header: 'h', message: 'm', accept: vi.fn() })

    expect(lastOptions()).toMatchObject({ group: PRIMARY_CONFIRM_GROUP })
    expect(lastOptions()).not.toHaveProperty('acceptClass')
    expect(lastOptions()).not.toHaveProperty('defaultFocus')
  })

  test('a caller label replaces the Thai default and accept is passed through', () => {
    const accept = vi.fn()
    useAppConfirm()({ tone: 'danger', header: 'h', message: 'm', accept, acceptLabel: 'ถอนสิทธิ์', rejectLabel: 'ทำต่อ' })

    expect(lastOptions()).toMatchObject({ acceptLabel: 'ถอนสิทธิ์', rejectLabel: 'ทำต่อ' })
    ;(lastOptions().accept as () => void)()
    expect(accept).toHaveBeenCalledTimes(1)
  })
})

describe('useDeleteConfirm', () => {
  beforeEach(() => requireMock.mockReset())

  test('is a danger confirm with the delete header and label', () => {
    useDeleteConfirm()({ message: 'ลบ?', accept: vi.fn() })

    expect(lastOptions()).toMatchObject({
      header: 'ยืนยันการลบ',
      acceptLabel: 'ลบ',
      acceptClass: 'p-button-danger',
      defaultFocus: 'reject',
    })
  })

  test('a caller header overrides the default', () => {
    useDeleteConfirm()({ header: 'ยืนยันลบบทบาท', message: 'ลบ?', accept: vi.fn() })

    expect(lastOptions()).toMatchObject({ header: 'ยืนยันลบบทบาท', acceptLabel: 'ลบ' })
  })
})
