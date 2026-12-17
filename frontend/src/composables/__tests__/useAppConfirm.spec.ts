import { beforeEach, describe, expect, test, vi } from 'vitest'
import { useAppConfirm } from '../useAppConfirm'
import { useDeleteConfirm } from '../useDeleteConfirm'

const { requireMock } = vi.hoisted(() => ({ requireMock: vi.fn() }))

vi.mock('primevue/useconfirm', () => ({ useConfirm: () => ({ require: requireMock }) }))

function lastOptions(): Record<string, unknown> {
  return requireMock.mock.calls.at(-1)?.[0] as Record<string, unknown>
}

describe('useAppConfirm', () => {
  beforeEach(() => requireMock.mockReset())

  test.each(['danger', 'primary'] as const)('a %s confirm carries its tone and the Thai default labels', (tone) => {
    useAppConfirm()({ tone, header: 'h', message: 'm', accept: vi.fn() })

    expect(lastOptions()).toMatchObject({ tone, header: 'h', message: 'm', acceptLabel: 'ยืนยัน', rejectLabel: 'ยกเลิก' })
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

    expect(lastOptions()).toMatchObject({ tone: 'danger', header: 'ยืนยันการลบ', acceptLabel: 'ลบ' })
  })

  test('a caller header overrides the default', () => {
    useDeleteConfirm()({ header: 'ยืนยันลบบทบาท', message: 'ลบ?', accept: vi.fn() })

    expect(lastOptions()).toMatchObject({ header: 'ยืนยันลบบทบาท', acceptLabel: 'ลบ' })
  })
})
