// @vitest-environment happy-dom
import { describe, expect, test } from 'vitest'
import { createPinia, setActivePinia } from 'pinia'
import { useDisbursementWizard } from '../disbursementWizard'
import type { DisbursementRecord, DisbursementSession, SaveTrackingItem } from '@/types/disbursement'

setActivePinia(createPinia())

const session = {
  id: 1,
  organization_id: 1,
  fiscal_year: 2569,
  record_month: 11,
  record_date: '2026-12-01',
  created_by: 1,
  created_at: '2026-12-01',
  updated_at: '2026-12-01',
} satisfies DisbursementSession

const recordA = {
  id: 10,
  session_id: 1,
  activity_id: 100,
  status: 'draft',
  revision: 0,
  created_at: '2026-12-01',
  updated_at: '2026-12-01',
} satisfies DisbursementRecord

const recordB = {
  id: 20,
  session_id: 1,
  activity_id: 200,
  status: 'draft',
  revision: 0,
  created_at: '2026-12-01',
  updated_at: '2026-12-01',
} satisfies DisbursementRecord

const item = (id: number): SaveTrackingItem => ({
  expense_item_id: id,
  allocated: '0',
  transfer: '0',
  disbursed: '0',
  pending: '0',
  po: '0',
})

describe('disbursementWizard store draft binding (H1)', () => {
  test('setRecord clears the previous record draft so switching records cannot save stale amounts', () => {
    const w = useDisbursementWizard()
    w.setSession(session)
    w.setRecord(recordA)
    // Simulate user-entered amounts for record A.
    w.setAmounts({ 7: item(7), 8: item(8) })

    // Switch to record B (new activity).
    w.setRecord(recordB)

    expect(Object.keys(w.amounts)).toHaveLength(0)
  })

  test('setAmounts/setAmount still seed and update for a single record', () => {
    const w = useDisbursementWizard()
    w.setSession(session)
    w.setRecord(recordA)
    w.setAmounts({ 7: item(7) })
    expect(w.amounts[7]).toBeDefined()

    w.setAmount(7, { ...item(7), allocated: '5' })
    expect(w.amounts[7].allocated).toBe('5')
  })
})
