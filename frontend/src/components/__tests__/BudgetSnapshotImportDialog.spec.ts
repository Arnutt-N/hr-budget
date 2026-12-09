// @vitest-environment happy-dom
import { beforeEach, describe, expect, test, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'

const { importMock } = vi.hoisted(() => ({ importMock: vi.fn() }))

vi.mock('@/api/budgetSnapshots', () => ({
  importSnapshots: (body: unknown) => importMock(body),
}))

import BudgetSnapshotImportDialog from '../BudgetSnapshotImportDialog.vue'

const CSV = `organization_id,fiscal_year,snapshot_date,allocated_pba,transfer,disbursed
7,2568,2025-09-30,246684200.00,-2905649.94,247771011.08
8,2568,2025-09-30,1000.00,0,500.00`

const PARSED_ROWS = [
  {
    organization_id: '7',
    fiscal_year: '2568',
    snapshot_date: '2025-09-30',
    allocated_pba: '246684200.00',
    transfer: '-2905649.94',
    disbursed: '247771011.08',
  },
  {
    organization_id: '8',
    fiscal_year: '2568',
    snapshot_date: '2025-09-30',
    allocated_pba: '1000.00',
    transfer: '0',
    disbursed: '500.00',
  },
]

function mountDialog() {
  return mount(BudgetSnapshotImportDialog, {
    props: { visible: true },
    global: {
      stubs: {
        Dialog: { template: '<div><slot /><slot name="footer" /></div>' },
        Button: {
          props: ['label', 'disabled', 'loading'],
          emits: ['click'],
          template:
            '<button type="button" :disabled="disabled || loading" @click="$emit(\'click\')">{{ label }}</button>',
        },
        Message: { template: '<div><slot /></div>' },
      },
    },
  })
}

async function pickFile(
  wrapper: ReturnType<typeof mountDialog>,
  name: string,
  text: string,
): Promise<void> {
  const input = wrapper.find('input[type="file"]')
  const file = { name, text: () => Promise.resolve(text) }
  Object.defineProperty(input.element, 'files', { value: [file], configurable: true })
  await input.trigger('change')
  await flushPromises()
}

function confirmButton(wrapper: ReturnType<typeof mountDialog>) {
  return wrapper.findAll('button').find((button) => button.text().includes('ยืนยันบันทึก'))
}

describe('BudgetSnapshotImportDialog', () => {
  beforeEach(() => {
    importMock.mockReset()
  })

  test('parses a CSV file and previews it with a dry run', async () => {
    importMock.mockResolvedValueOnce({
      success: true,
      data: { valid_count: 2, errors: [], inserted: 0, updated: 0, dry_run: true },
    })
    const wrapper = mountDialog()

    await pickFile(wrapper, 'rows.csv', CSV)

    expect(importMock).toHaveBeenCalledWith({ rows: PARSED_ROWS, dry_run: true })
    expect(wrapper.text()).toContain('ตรวจพบ 2 รายการถูกต้อง')
    expect(wrapper.text()).toContain('ทั้งหมด 2 รายการ')
    expect(confirmButton(wrapper)?.attributes('disabled')).toBeUndefined()
  })

  test('confirms with dry_run false, shows counts and emits imported', async () => {
    importMock
      .mockResolvedValueOnce({
        success: true,
        data: { valid_count: 2, errors: [], inserted: 0, updated: 0, dry_run: true },
      })
      .mockResolvedValueOnce({
        success: true,
        data: { valid_count: 2, errors: [], inserted: 1, updated: 1, dry_run: false },
      })
    const wrapper = mountDialog()

    await pickFile(wrapper, 'rows.csv', CSV)
    await confirmButton(wrapper)!.trigger('click')
    await flushPromises()

    expect(importMock).toHaveBeenLastCalledWith({ rows: PARSED_ROWS, dry_run: false })
    expect(wrapper.text()).toContain('เพิ่ม 1 รายการ')
    expect(wrapper.text()).toContain('อัปเดต 1 รายการ')
    expect(wrapper.emitted('imported')).toHaveLength(1)
  })

  test('blocks confirmation when the dry run reports errors', async () => {
    importMock.mockResolvedValueOnce({
      success: false,
      error: 'Validation failed',
      details: [{ index: 1, field: 'disbursed', message: 'ยอดต้องเป็นตัวเลข' }],
    })
    const wrapper = mountDialog()

    await pickFile(wrapper, 'rows.csv', CSV)

    expect(wrapper.text()).toContain('ยอดต้องเป็นตัวเลข')
    expect(wrapper.text()).toContain('แถวที่ 2')
    expect(confirmButton(wrapper)?.attributes('disabled')).toBeDefined()
  })

  test('accepts a JSON array file', async () => {
    importMock.mockResolvedValueOnce({
      success: true,
      data: { valid_count: 1, errors: [], inserted: 0, updated: 0, dry_run: true },
    })
    const wrapper = mountDialog()
    const rows = [{ ...PARSED_ROWS[0] }]

    await pickFile(wrapper, 'rows.json', JSON.stringify(rows))

    expect(importMock).toHaveBeenCalledWith({ rows, dry_run: true })
  })
})
