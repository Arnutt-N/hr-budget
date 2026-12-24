import { describe, expect, test } from 'vitest'
import {
  ORG_TYPE_LABELS,
  buildUnitTree,
  canHaveSubUnits,
  departmentOptions,
  flattenUnitTree,
  countOpenSubUnits,
  isActiveOrganization,
  nextSortOrder,
  siblingOrderUpdates,
  type UnitTreeNode,
} from '../organizationTree'
import type { Organization } from '@/types/organization'

function org(
  id: number,
  parentId: number | null,
  orgType: string,
  level: number,
  extra: Partial<Organization> = {},
): Organization {
  return Object.freeze({
    id,
    parent_id: parentId,
    org_type: orgType,
    level,
    code: `U-${id}`,
    name_th: `หน่วย ${id}`,
    abbreviation: null,
    sort_order: 0,
    is_active: 1,
    ...extra,
  }) as Organization
}

const rows: readonly Organization[] = Object.freeze([
  org(1, null, 'ministry', 0, { name_th: 'กระทรวงยุติธรรม' }),
  org(2, 1, 'department', 1, { name_th: 'กรมหนึ่ง', sort_order: 1 }),
  org(3, 1, 'department', 1, { name_th: 'กรมสอง', sort_order: 2 }),
  org(4, 1, 'department', 1, { name_th: 'กรมปิด', sort_order: 3, is_active: 0 }),
  org(5, null, 'department', 1, { name_th: 'กรมไม่มีสังกัด' }),
  org(10, 2, 'division', 2, { name_th: 'กองกลาง', code: 'OPS-CENTRAL', sort_order: 2 }),
  org(11, 2, 'division', 2, { name_th: 'กองคลัง', abbreviation: 'กค.', sort_order: 1 }),
  org(12, 2, 'province', 2, { name_th: 'สำนักงานยุติธรรมจังหวัดยะลา', sort_order: 3 }),
  org(13, 2, 'division', 2, { name_th: 'กองปิดมีลูกเปิด', sort_order: 4, is_active: 0 }),
  org(14, 2, 'division', 2, { name_th: 'กองปิดล้วน', sort_order: 5, is_active: 0 }),
  org(20, 3, 'division', 2, { name_th: 'กองของกรมสอง' }),
  org(110, 11, 'section', 3, { name_th: 'กลุ่มงานบัญชี' }),
  org(111, 110, 'section', 4, { name_th: 'งานตรวจจ่าย' }),
  org(120, 12, 'office', 3, { name_th: 'สาขาเบตง' }),
  org(130, 13, 'section', 3, { name_th: 'กลุ่มงานใต้กองปิด' }),
  org(140, 14, 'section', 3, { name_th: 'กลุ่มงานที่ปิดแล้ว', is_active: 0 }),
])

function ids(nodes: UnitTreeNode[]): unknown[] {
  return nodes.map((node) => (node.children.length ? [node.data.id, ids(node.children)] : node.data.id))
}

describe('ORG_TYPE_LABELS', () => {
  test('names every org_type in Thai', () => {
    expect(ORG_TYPE_LABELS).toEqual({
      ministry: 'กระทรวง',
      department: 'กรม',
      division: 'กอง/สำนัก',
      province: 'สำนักงานจังหวัด',
      section: 'กลุ่มงาน',
      office: 'สาขา',
    })
  })
})

describe('isActiveOrganization', () => {
  test('treats 0, false and "0" as closed, everything else as open', () => {
    expect([0, false, '0' as unknown as number].map((is_active) => isActiveOrganization({ is_active }))).toEqual([
      false,
      false,
      false,
    ])
    expect([1, true, null, undefined].map((is_active) => isActiveOrganization({ is_active }))).toEqual([
      true,
      true,
      true,
      true,
    ])
  })
})

describe('canHaveSubUnits', () => {
  test('allows กอง/สำนัก and sub-units above level 4', () => {
    for (const type of ['division', 'province']) expect(canHaveSubUnits(org(1, 2, type, 2))).toBe(true)
    for (const type of ['section', 'office']) expect(canHaveSubUnits(org(1, 2, type, 3))).toBe(true)
  })

  test('refuses level 4, กระทรวง, กรม and a missing type', () => {
    expect(canHaveSubUnits(org(1, 2, 'section', 4))).toBe(false)
    expect(canHaveSubUnits(org(1, null, 'ministry', 0))).toBe(false)
    expect(canHaveSubUnits(org(1, 2, 'department', 1))).toBe(false)
    expect(canHaveSubUnits({ org_type: null, level: 2 })).toBe(false)
  })
})

describe('buildUnitTree', () => {
  test("nests one department's open units in sort_order", () => {
    const tree = buildUnitTree(rows, 2)

    expect(ids(tree)).toEqual([[11, [[110, [111]]]], 10, [12, [120]], [13, [130]]])
    expect(tree[0].key).toBe('11')
  })

  test('keeps a closed unit only while it still has something to show', () => {
    const shown = flattenUnitTree(buildUnitTree(rows, 2)).map((node) => node.data.id)

    expect(shown).toContain(13)
    expect(shown).not.toContain(14)
    expect(shown).not.toContain(140)
  })

  test('shows closed units when asked to', () => {
    expect(ids(buildUnitTree(rows, 2, { includeInactive: true })).slice(-2)).toEqual([
      [13, [130]],
      [14, [140]],
    ])
  })

  test('breaks a sort_order tie by id', () => {
    const tied = [org(31, 2, 'division', 2), org(30, 2, 'division', 2)]

    expect(ids(buildUnitTree(tied, 2))).toEqual([30, 31])
  })

  test('keeps the parents of a match and drops unrelated rows', () => {
    expect(ids(buildUnitTree(rows, 2, { search: 'ตรวจจ่าย' }))).toEqual([[11, [[110, [111]]]]])
  })

  test('keeps the whole subtree of a matching row', () => {
    expect(ids(buildUnitTree(rows, 2, { search: 'กองคลัง' }))).toEqual([[11, [[110, [111]]]]])
  })

  test('matches code and abbreviation, ignoring case and surrounding spaces', () => {
    expect(ids(buildUnitTree(rows, 2, { search: '  ops-central ' }))).toEqual([10])
    expect(ids(buildUnitTree(rows, 2, { search: 'กค.' }))).toEqual([[11, [[110, [111]]]]])
  })

  test('does not surface a closed match unless closed units are shown', () => {
    expect(buildUnitTree(rows, 2, { search: 'กองปิดล้วน' })).toEqual([])
    expect(ids(buildUnitTree(rows, 2, { search: 'กองปิดล้วน', includeInactive: true }))).toEqual([[14, [140]]])
  })
})

describe('flattenUnitTree', () => {
  test('lists parents before children and can leave one branch out', () => {
    const tree = buildUnitTree(rows, 2)

    expect(flattenUnitTree(tree).map((node) => node.data.id)).toEqual([11, 110, 111, 10, 12, 120, 13, 130])
    expect(flattenUnitTree(tree, 11).map((node) => node.data.id)).toEqual([10, 12, 120, 13, 130])
  })
})

describe('departmentOptions', () => {
  test('groups กรม under their กระทรวง and keeps the ones without a parent', () => {
    expect(departmentOptions(rows)).toEqual([
      {
        label: 'กระทรวงยุติธรรม',
        items: [
          { label: 'กรมหนึ่ง', value: 2, isActive: true },
          { label: 'กรมสอง', value: 3, isActive: true },
          { label: 'กรมปิด (ปิดใช้งาน)', value: 4, isActive: false },
        ],
      },
      { label: 'ไม่ระบุกระทรวง', items: [{ label: 'กรมไม่มีสังกัด', value: 5, isActive: true }] },
    ])
  })

  test('leaves out a กระทรวง that has no กรม', () => {
    expect(departmentOptions([org(1, null, 'ministry', 0)])).toEqual([])
  })
})

describe('siblingOrderUpdates', () => {
  function reorder(siblings: Organization[], id: number, direction: -1 | 1) {
    const updates = siblingOrderUpdates(siblings, id, direction)
    const order = siblings
      .map((row) => ({
        id: row.id,
        sort_order: updates.find((update) => update.id === row.id)?.sort_order ?? row.sort_order ?? 0,
      }))
      .sort((a, b) => a.sort_order - b.sort_order || a.id - b.id)
      .map((row) => row.id)
    return { updates, order }
  }
  const sibling = (id: number, sort_order: number) => org(id, 2, 'division', 2, { sort_order })

  test('swaps two sort_order values', () => {
    expect(siblingOrderUpdates([sibling(10, 1), sibling(11, 2)], 11, -1)).toEqual([
      { id: 11, sort_order: 1 },
      { id: 10, sort_order: 2 },
    ])
  })

  test('does nothing past either end or for an unknown id', () => {
    const list = [sibling(10, 1), sibling(11, 2)]

    expect(siblingOrderUpdates(list, 10, -1)).toEqual([])
    expect(siblingOrderUpdates(list, 11, 1)).toEqual([])
    expect(siblingOrderUpdates(list, 99, 1)).toEqual([])
  })

  test('separates two zeros upwards without going negative', () => {
    expect(siblingOrderUpdates([sibling(10, 0), sibling(11, 0)], 11, -1)).toEqual([{ id: 10, sort_order: 1 }])
  })

  test('separates a tie downwards', () => {
    expect(siblingOrderUpdates([sibling(10, 5), sibling(11, 5)], 10, 1)).toEqual([{ id: 10, sort_order: 6 }])
  })

  test('moves exactly one step among three or more equal values', () => {
    const tied = [sibling(1, 5), sibling(2, 5), sibling(3, 5), sibling(4, 6)]

    expect(reorder(tied, 3, -1).order).toEqual([1, 3, 2, 4])
    expect(reorder(tied, 1, 1).order).toEqual([2, 1, 3, 4])
    for (const update of reorder(tied, 1, 1).updates) expect(update.sort_order).toBeGreaterThanOrEqual(0)
  })

  test('treats a missing sort_order as zero', () => {
    const list = [org(10, 2, 'division', 2, { sort_order: null }), sibling(11, 0)]

    expect(reorder(list, 11, -1).order).toEqual([11, 10])
  })
})

describe('nextSortOrder', () => {
  test('follows the highest sibling, closed ones included', () => {
    expect(nextSortOrder(rows, 2)).toBe(6)
  })

  test('starts at 1 under a unit with no children', () => {
    expect(nextSortOrder(rows, 111)).toBe(1)
  })
})

describe('countOpenSubUnits', () => {
  test('looks at every level below, past a closed unit', () => {
    expect(countOpenSubUnits(rows, 11)).toBeGreaterThan(0)
    expect(countOpenSubUnits([org(1, 9, 'division', 2), org(2, 1, 'section', 3, { is_active: 0 }), org(3, 2, 'section', 4)], 1)).toBe(1)
    expect(countOpenSubUnits([org(1, 9, 'division', 2), org(2, 1, 'section', 3), org(3, 2, 'section', 4)], 1)).toBe(2)
  })

  test('is zero for a leaf or when everything below is closed', () => {
    expect(countOpenSubUnits(rows, 10)).toBe(0)
    expect(countOpenSubUnits(rows, 14)).toBe(0)
  })
})
