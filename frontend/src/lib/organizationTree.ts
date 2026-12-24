import type { Organization } from '@/types/organization'

export const ORG_TYPE_LABELS: Record<string, string> = {
  ministry: 'กระทรวง',
  department: 'กรม',
  division: 'กอง/สำนัก',
  province: 'สำนักงานจังหวัด',
  section: 'กลุ่มงาน',
  office: 'สาขา',
}

/** กระทรวง 0, กรม 1, กอง/สำนัก 2, sub-units 3 and 4. */
const MAX_ORG_LEVEL = 4
export const DIVISION_TYPES = ['division', 'province']
export const SUB_UNIT_TYPES = ['section', 'office']
const SUB_UNIT_PARENT_TYPES = [...DIVISION_TYPES, ...SUB_UNIT_TYPES]

export interface UnitTreeNode {
  key: string
  data: Organization
  children: UnitTreeNode[]
}

export interface DepartmentOptionGroup {
  label: string
  items: Array<{ label: string; value: number; isActive: boolean }>
}

export function isActiveOrganization(org: { is_active?: number | boolean | null }): boolean {
  return org.is_active !== 0 && org.is_active !== false && String(org.is_active ?? '1') !== '0'
}

export function canHaveSubUnits(org: Pick<Organization, 'org_type' | 'level'>): boolean {
  return SUB_UNIT_PARENT_TYPES.includes(org.org_type ?? '') && Number(org.level) < MAX_ORG_LEVEL
}

export function isSubUnit(org: Pick<Organization, 'level'>): boolean {
  return Number(org.level) > 2
}

function bySortOrder(a: Organization, b: Organization): number {
  return (a.sort_order ?? 0) - (b.sort_order ?? 0) || a.id - b.id
}

function childrenByParent(rows: readonly Organization[]): Map<number, Organization[]> {
  const children = new Map<number, Organization[]>()
  for (const row of [...rows].sort(bySortOrder)) {
    if (row.parent_id === null) continue
    const siblings = children.get(row.parent_id)
    if (siblings) siblings.push(row)
    else children.set(row.parent_id, [row])
  }
  return children
}

export function buildUnitTree(
  rows: readonly Organization[],
  rootId: number,
  { search = '', includeInactive = false }: { search?: string; includeInactive?: boolean } = {},
): UnitTreeNode[] {
  const children = childrenByParent(rows.filter((row) => row.id !== rootId))
  const term = search.trim().toLowerCase()
  const matches = (row: Organization): boolean =>
    !term || [row.name_th, row.code, row.abbreviation].some((text) => text?.toLowerCase().includes(term))

  function build(row: Organization, ancestorMatched: boolean): UnitTreeNode[] {
    const matched = ancestorMatched || matches(row)
    const shown = (children.get(row.id) ?? []).flatMap((child) => build(child, matched))
    const selfShown = matched && (includeInactive || isActiveOrganization(row))
    return selfShown || shown.length > 0 ? [{ key: String(row.id), data: row, children: shown }] : []
  }

  return (children.get(rootId) ?? []).flatMap((row) => build(row, !term))
}

/** Parents before children; `skipId` leaves that unit and everything under it out. */
export function flattenUnitTree(nodes: readonly UnitTreeNode[], skipId?: number): UnitTreeNode[] {
  return nodes.flatMap((node) =>
    node.data.id === skipId ? [] : [node, ...flattenUnitTree(node.children, skipId)],
  )
}

/** Each unit's siblings, itself included, in display order. */
export function siblingsById(nodes: readonly UnitTreeNode[]): Map<number, Organization[]> {
  const groups = new Map<number, Organization[]>()
  const visit = (list: readonly UnitTreeNode[]): void => {
    const siblings = list.map((node) => node.data)
    for (const node of list) {
      groups.set(node.data.id, siblings)
      visit(node.children)
    }
  }
  visit(nodes)
  return groups
}

export function departmentOptions(rows: readonly Organization[]): DepartmentOptionGroup[] {
  const sorted = [...rows].sort(bySortOrder)
  const ministries = sorted.filter((row) => row.org_type === 'ministry')
  const departments = sorted.filter((row) => row.org_type === 'department')
  const toItem = (row: Organization) => {
    const isActive = isActiveOrganization(row)
    return { label: isActive ? row.name_th : `${row.name_th} (ปิดใช้งาน)`, value: row.id, isActive }
  }

  const groups = ministries.map((ministry) => ({
    label: ministry.name_th,
    items: departments.filter((row) => row.parent_id === ministry.id).map(toItem),
  }))
  const ministryIds = new Set(ministries.map((row) => row.id))
  const orphans = departments.filter((row) => row.parent_id === null || !ministryIds.has(row.parent_id))

  return [...groups, { label: 'ไม่ระบุกระทรวง', items: orphans.map(toItem) }].filter((group) => group.items.length > 0)
}

/**
 * sort_order writes that move `id` one step among its siblings, given in display
 * order. The siblings keep the same ascending values; only ties are pushed up, so
 * the result is never negative and (sort_order, id) still lists them as intended.
 */
export function siblingOrderUpdates(
  siblings: ReadonlyArray<Pick<Organization, 'id' | 'sort_order'>>,
  id: number,
  direction: -1 | 1,
): Array<{ id: number; sort_order: number }> {
  const from = siblings.findIndex((row) => row.id === id)
  const to = from + direction
  if (from < 0 || to < 0 || to >= siblings.length) return []

  const values = siblings.map((row) => row.sort_order ?? 0)
  const reordered = siblings.map((row, index) => (index === from ? siblings[to] : index === to ? siblings[from] : row))

  let previous = { order: 0, id: 0 }
  return reordered.flatMap((row, index) => {
    let order = Math.max(values[index], previous.order)
    if (order === previous.order && row.id < previous.id) order += 1
    previous = { order, id: row.id }
    return order === (row.sort_order ?? 0) ? [] : [{ id: row.id, sort_order: order }]
  })
}

export function nextSortOrder(rows: readonly Organization[], parentId: number): number {
  const orders = rows.filter((row) => row.parent_id === parentId).map((row) => row.sort_order ?? 0)
  return Math.max(0, ...orders) + 1
}

/** Open units at any depth below `id`, including those under a closed one. */
export function countOpenSubUnits(rows: readonly Organization[], id: number): number {
  const below = flattenUnitTree(buildUnitTree(rows, id, { includeInactive: true }))
  return below.filter((node) => isActiveOrganization(node.data)).length
}
