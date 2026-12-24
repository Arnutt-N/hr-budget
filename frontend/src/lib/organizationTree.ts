import type { Organization } from '@/types/organization'

export const ORG_TYPE_LABELS: Record<string, string> = {
  ministry: 'กระทรวง',
  department: 'กรม',
  division: 'สำนัก/กอง',
  province: 'สำนักงานจังหวัด',
  section: 'กลุ่มงาน',
  office: 'สาขา',
}

/** กระทรวง 0, กรม 1, สำนัก/กอง 2, sub-units 3 and 4. */
const MAX_ORG_LEVEL = 4
export const DIVISION_TYPES = ['division', 'province']
export const SUB_UNIT_TYPES = ['section', 'office']
const SUB_UNIT_PARENT_TYPES = [...DIVISION_TYPES, ...SUB_UNIT_TYPES]
/** The levels the หน่วยงาน menu lists; the สำนัก/กอง menu lists everything below. */
export const TOP_TYPES = ['ministry', 'department']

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

/** A กระทรวง is the root; every other level sits under a unit. */
export function needsParent(orgType: string | undefined): boolean {
  return orgType !== 'ministry'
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

/** Parents before children. */
export function flattenUnitTree(nodes: readonly UnitTreeNode[]): UnitTreeNode[] {
  return nodes.flatMap((node) => [node, ...flattenUnitTree(node.children)])
}

/** Every unit under `id` in tree order, closed ones included. */
function unitsBelow(rows: readonly Organization[], id: number): Organization[] {
  return flattenUnitTree(buildUnitTree(rows, id, { includeInactive: true })).map((node) => node.data)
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
  return unitsBelow(rows, id).filter(isActiveOrganization).length
}

/**
 * Units a unit of `orgType` may sit under, never itself or anything below it. A
 * closed unit is listed only when it is the current parent. `departmentId` keeps
 * the parents of a sub-unit inside one กรม.
 */
export function parentOptions(
  rows: readonly Organization[],
  orgType: string,
  {
    unit = null,
    currentParentId = null,
    departmentId = null,
  }: { unit?: Organization | null; currentParentId?: number | null; departmentId?: number | null } = {},
): Array<{ value: number; label: string }> {
  const excluded = new Set(unit ? [unit.id, ...unitsBelow(rows, unit.id).map((row) => row.id)] : [])
  const sorted = [...rows].sort(bySortOrder)

  let candidates: Organization[]
  if (SUB_UNIT_TYPES.includes(orgType)) {
    const roots = departmentId === null ? sorted.filter((row) => row.org_type === 'department').map((row) => row.id) : [departmentId]
    candidates = roots.flatMap((id) => unitsBelow(rows, id)).filter(canHaveSubUnits)
  } else {
    const parentType = orgType === 'department' ? 'ministry' : DIVISION_TYPES.includes(orgType) ? 'department' : null
    candidates = sorted.filter((row) => row.org_type === parentType)
  }

  const names = new Map(rows.map((row) => [row.id, row.name_th]))
  return candidates
    .filter((row) => !excluded.has(row.id) && (row.id === currentParentId || isActiveOrganization(row)))
    .map((row) => ({
      value: row.id,
      // Sub-unit names repeat across กอง, so a sub-unit parent shows its own parent too.
      label: isSubUnit(row) ? `${names.get(row.parent_id ?? 0)} / ${row.name_th}` : row.name_th,
    }))
}

/** The parent to keep after a type change: the current pick if still allowed, else the nearest unit above that is. */
export function parentAfterTypeChange(
  rows: readonly Organization[],
  unit: Organization,
  options: ReadonlyArray<{ value: number }>,
  current: number | null | undefined,
): number | undefined {
  const allowed = new Set(options.map((option) => option.value))
  if (current != null && allowed.has(current)) return current

  const parents = new Map(rows.map((row) => [row.id, row.parent_id]))
  const seen = new Set<number>()
  for (let id = unit.parent_id; id !== null && !seen.has(id); id = parents.get(id) ?? null) {
    if (allowed.has(id)) return id
    seen.add(id)
  }
  return undefined
}
