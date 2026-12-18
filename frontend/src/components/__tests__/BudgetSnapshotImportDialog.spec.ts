// @vitest-environment happy-dom
import { beforeEach, describe, expect, test, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'

const { importMock, rollbackMock } = vi.hoisted(() => ({
  importMock: vi.fn(),
  rollbackMock: vi.fn(),
}))

vi.mock('@/api/budgetSnapshots', () => ({
  importSnapshots: (body: unknown) => importMock(body),
  importSnapshotsRollback: (batchId: string) => rollbackMock(batchId),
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

const HASH = 'a'.repeat(64)

function diffData(overrides: Record<string, unknown> = {}) {
  return { new: [], changed: [], unchanged: [], unmatched: [], ...overrides }
}

function rowDiff(index: number, overrides: Record<string, unknown> = {}) {
  return {
    index,
    organization_id: 7 + index,
    snapshot_scope: 'org_total',
    snapshot_date: '2025-09-30',
    grain_key: `2568|org_total|${7 + index}|2025-09-30`,
    ...overrides,
  }
}

function okData(overrides: Record<string, unknown> = {}) {
  return {
    valid_count: 2, errors: [], inserted: 0, updated: 0, dry_run: true,
    content_hash: HASH, batch_id: null, unchanged: false, diff: diffData(),
    ...overrides,
  }
}

describe('BudgetSnapshotImportDialog', () => {
  beforeEach(() => {
    importMock.mockReset()
    rollbackMock.mockReset()
  })

  test('parses a CSV file and previews it with a dry run', async () => {
    importMock.mockResolvedValueOnce({ success: true, data: okData() })
    const wrapper = mountDialog()

    await pickFile(wrapper, 'rows.csv', CSV)

    expect(importMock).toHaveBeenCalledWith({ rows: PARSED_ROWS, dry_run: true, content_hash: undefined })
    expect(wrapper.text()).toContain('ตรวจพบ 2 รายการถูกต้อง')
    expect(wrapper.text()).toContain('ทั้งหมด 2 รายการ')
    expect(confirmButton(wrapper)?.attributes('disabled')).toBeUndefined()
  })

  test('confirms with dry_run false, shows counts and emits imported', async () => {
    importMock
      .mockResolvedValueOnce({ success: true, data: okData() })
      .mockResolvedValueOnce({
        success: true,
        data: okData({ inserted: 1, updated: 1, dry_run: false, batch_id: HASH }),
      })
    const wrapper = mountDialog()

    await pickFile(wrapper, 'rows.csv', CSV)
    await confirmButton(wrapper)!.trigger('click')
    await flushPromises()

    expect(importMock).toHaveBeenLastCalledWith({ rows: PARSED_ROWS, dry_run: false, content_hash: undefined })
    expect(wrapper.text()).toContain('เพิ่ม 1 รายการ')
    expect(wrapper.text()).toContain('อัปเดต 1 รายการ')
    expect(wrapper.emitted('imported')).toHaveLength(1)
  })

  test('shows unchanged notice and rollback after a no-op re-import', async () => {
    importMock
      .mockResolvedValueOnce({ success: true, data: okData() })
      .mockResolvedValueOnce({
        success: true,
        data: okData({ dry_run: false, batch_id: HASH, unchanged: true }),
      })
    rollbackMock.mockResolvedValueOnce({
      success: true,
      data: { batch_id: HASH, deleted: 1, skipped: 1, restored: 0 },
    })
    const wrapper = mountDialog()

    await pickFile(wrapper, 'rows.csv', CSV)
    await confirmButton(wrapper)!.trigger('click')
    await flushPromises()

    expect(wrapper.text()).toContain('เคยนำเข้าแล้วด้วยค่าเดิม')
    const rollbackBtn = wrapper.findAll('button').find((b) => b.text().includes('ย้อนชุดนี้'))
    await rollbackBtn!.trigger('click')
    await flushPromises()

    expect(rollbackMock).toHaveBeenCalledWith(HASH)
    expect(wrapper.text()).toContain('ลบ 1 รายการ')
    expect(wrapper.text()).toContain('คงค่าใหม่ที่แก้ภายหลัง 1 รายการ')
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

  test('maps keyed DTO errors (rows.N.field) to a row number and a valid count', async () => {
    // The PHP DTO answers 422 with details keyed "rows.0.fiscal_year"; the
    // dialog must count the other row as valid and name the failing row.
    importMock.mockResolvedValueOnce({
      success: false,
      error: 'Validation failed',
      details: { 'rows.0.fiscal_year': 'ปีงบประมาณไม่ถูกต้อง' },
    })
    const wrapper = mountDialog()

    await pickFile(wrapper, 'rows.csv', CSV)

    expect(wrapper.text()).toContain('ปีงบประมาณไม่ถูกต้อง')
    expect(wrapper.text()).toContain('แถวที่ 1')
    expect(wrapper.text()).toContain('ถูกต้อง 1')
    expect(confirmButton(wrapper)?.attributes('disabled')).toBeDefined()
  })

  test('shows the row-level dry-run diff before confirming', async () => {
    importMock.mockResolvedValueOnce({
      success: true,
      data: okData({
        inserted: 1,
        updated: 1,
        diff: diffData({
          new: [rowDiff(0)],
          changed: [
            rowDiff(1, {
              changes: { disbursed: { from: '100.00', to: '101.00' } },
            }),
          ],
          unchanged: [rowDiff(2)],
        }),
      }),
    })
    const wrapper = mountDialog()

    await pickFile(wrapper, 'rows.csv', CSV)

    const text = wrapper.text()
    expect(text).toContain('ผลต่างก่อนยืนยัน')
    expect(text).toContain('แถวใหม่ 1')
    expect(text).toContain('แถวที่ค่าเปลี่ยน 1')
    expect(text).toContain('แถวที่เหมือนเดิม 1')
    expect(text).toContain('แถวที่จับคู่ไม่ได้ 0')
    expect(text).toContain('disbursed: 100.00 → 101.00')
    expect(confirmButton(wrapper)?.attributes('disabled')).toBeUndefined()
  })

  test('shows unmatched rows in the diff and blocks confirmation', async () => {
    importMock.mockResolvedValueOnce({
      success: true,
      data: okData({
        valid_count: 1,
        errors: [{ index: 1, field: 'organization_id', message: 'ไม่พบหน่วยงานนี้ในระบบ' }],
        diff: diffData({
          new: [rowDiff(0)],
          unmatched: [
            {
              index: 1,
              organization_id: 999,
              snapshot_date: '2025-09-30',
              errors: { organization_id: 'ไม่พบหน่วยงานนี้ในระบบ' },
            },
          ],
        }),
      }),
    })
    const wrapper = mountDialog()

    await pickFile(wrapper, 'rows.csv', CSV)

    const text = wrapper.text()
    expect(text).toContain('แถวที่จับคู่ไม่ได้ 1')
    expect(text).toContain('หน่วยงาน 999')
    expect(confirmButton(wrapper)?.attributes('disabled')).toBeDefined()
  })

  test('accepts a JSON array file', async () => {
    importMock.mockResolvedValueOnce({
      success: true,
      data: okData({ valid_count: 1 }),
    })
    const wrapper = mountDialog()
    const rows = [{ ...PARSED_ROWS[0] }]

    await pickFile(wrapper, 'rows.json', JSON.stringify(rows))

    expect(importMock).toHaveBeenCalledWith({ rows, dry_run: true, content_hash: undefined })
  })
})
