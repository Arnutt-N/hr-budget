import { isActiveOrganization } from '@/lib/organizationTree'
import type { Organization } from '@/types/organization'
import type { MyPermissions } from '@/types/rbac'

export type DivisionGroup = 'central' | 'province'
export type OrgFilterMode = 'full' | 'department-locked' | 'single-org'

export interface OrgFilterSelection {
  ministryId: number | null
  departmentId: number | null
  divisionIds: number[]
}

export interface OrgHierarchyModel {
  ministries: Organization[]
  allDepartments: Organization[]
  allDivisions: Organization[]
  departmentsByMinistry: Map<number, Organization[]>
  divisionsByDepartment: Map<number, Organization[]>
  subUnitsByDivision: Map<number, Organization[]>
  byId: Map<number, Organization>
}

export interface DivisionGroupItem {
  id: number
  label: string
  abbreviation: string | null
  isDirect: boolean
  org: Organization
}

export interface ResolvedFilterMode {
  mode: OrgFilterMode
  lockedMinistryId: number | null
  lockedDepartmentId: number | null
  singleOrg: Organization | null
}

function bySortOrder(a: Organization, b: Organization): number {
  return (a.sort_order ?? 0) - (b.sort_order ?? 0) || a.id - b.id
}

function isMinistry(org: Organization): boolean {
  return org.org_type === 'ministry' || Number(org.level) === 0
}

function isDepartment(org: Organization): boolean {
  return org.org_type === 'department' || Number(org.level) === 1
}

function isDivision(org: Organization): boolean {
  return org.org_type === 'division' || org.org_type === 'province' || Number(org.level) === 2
}

function isSubUnit(org: Organization): boolean {
  return org.org_type === 'section' || org.org_type === 'office' || Number(org.level) >= 3
}

export function isSelectableUnit(org: Organization): boolean {
  return isDivision(org) || isSubUnit(org)
}

export function divisionDirectLabel(
  org: Pick<Organization, 'code' | 'name_th'>,
  hasChildren: boolean,
): string {
  if (hasChildren && org.code === 'OPS-HR') {
    return `${org.name_th} (งบกอง)`
  }
  return org.name_th
}

export function buildDivisionGroupItems(
  division: Organization,
  model: OrgHierarchyModel,
): DivisionGroupItem[] {
  const children = model.subUnitsByDivision.get(division.id) ?? []
  if (children.length === 0) {
    return [
      {
        id: division.id,
        label: division.name_th,
        abbreviation: division.abbreviation,
        isDirect: true,
        org: division,
      },
    ]
  }

  const directItem: DivisionGroupItem = {
    id: division.id,
    label: divisionDirectLabel(division, true),
    abbreviation: division.abbreviation,
    isDirect: true,
    org: division,
  }
  const childItems: DivisionGroupItem[] = children.map((child) => ({
    id: child.id,
    label: child.name_th,
    abbreviation: child.abbreviation,
    isDirect: false,
    org: child,
  }))

  // OPS-HR places personnel budget first, then division budget (งบกอง) as requested.
  if (division.code === 'OPS-HR') {
    const personnelIdx = childItems.findIndex((item) => item.org.code === 'OPS-HR-PERSONNEL')
    if (personnelIdx >= 0) {
      const [personnel] = childItems.splice(personnelIdx, 1)
      return [personnel, directItem, ...childItems]
    }
  }

  return [directItem, ...childItems]
}

export function classifyDivisionGroup(
  org: Pick<Organization, 'org_type' | 'province_code' | 'code'>,
): DivisionGroup {
  if (org.province_code !== null && org.province_code !== '') return 'province'
  if (org.org_type === 'province') return 'province'
  if (org.code.startsWith('OPS-JP-')) return 'province'
  return 'central'
}

export function emptyOrgFilterSelection(): OrgFilterSelection {
  return { ministryId: null, departmentId: null, divisionIds: [] }
}

export function buildHierarchyModel(
  orgs: readonly Organization[],
  allowedIds?: readonly number[] | null,
): OrgHierarchyModel {
  const active = orgs.filter(isActiveOrganization).sort(bySortOrder)
  const fullById = new Map<number, Organization>(active.map((org) => [org.id, org]))

  let visibleIds: Set<number> | null = null
  if (allowedIds !== undefined && allowedIds !== null) {
    visibleIds = new Set<number>()
    for (const rawId of allowedIds) {
      let current = fullById.get(rawId)
      const visited = new Set<number>()
      while (current && !visited.has(current.id)) {
        visibleIds.add(current.id)
        visited.add(current.id)
        current = current.parent_id !== null ? fullById.get(current.parent_id) : undefined
      }
    }
  }

  const scoped = visibleIds ? active.filter((org) => visibleIds.has(org.id)) : active
  const byId = new Map<number, Organization>(scoped.map((org) => [org.id, org]))
  const ministries = scoped.filter(isMinistry)
  const allDepartments = scoped.filter(isDepartment)
  const divisions = scoped.filter(isDivision)
  const subUnits = scoped.filter(isSubUnit)

  const departmentsByMinistry = new Map<number, Organization[]>()
  for (const dept of allDepartments) {
    if (dept.parent_id === null) continue
    const list = departmentsByMinistry.get(dept.parent_id)
    if (list) list.push(dept)
    else departmentsByMinistry.set(dept.parent_id, [dept])
  }

  const divisionsByDepartment = new Map<number, Organization[]>()
  for (const div of divisions) {
    if (div.parent_id === null) continue
    const list = divisionsByDepartment.get(div.parent_id)
    if (list) list.push(div)
    else divisionsByDepartment.set(div.parent_id, [div])
  }

  const subUnitsByDivision = new Map<number, Organization[]>()
  for (const sub of subUnits) {
    if (sub.parent_id === null) continue
    const list = subUnitsByDivision.get(sub.parent_id)
    if (list) list.push(sub)
    else subUnitsByDivision.set(sub.parent_id, [sub])
  }

  return {
    ministries,
    allDepartments,
    allDivisions: divisions,
    departmentsByMinistry,
    divisionsByDepartment,
    subUnitsByDivision,
    byId,
  }
}

export function resolveFilterMode(
  permissions: MyPermissions | undefined,
  model: OrgHierarchyModel,
): ResolvedFilterMode {
  if (permissions?.is_super_admin === true || permissions?.has_all_orgs === true) {
    return {
      mode: 'full',
      lockedMinistryId: null,
      lockedDepartmentId: null,
      singleOrg: null,
    }
  }

  const allowedIds = permissions?.organization_ids ?? []
  const allowedOrgs = allowedIds
    .map((id) => model.byId.get(id))
    .filter((org): org is Organization => org !== undefined)

  const allowedDivisions = allowedOrgs.filter(isDivision)
  const deptIds = new Set<number>()
  for (const div of allowedDivisions) {
    if (div.parent_id !== null && model.byId.has(div.parent_id)) {
      deptIds.add(div.parent_id)
    }
  }

  // User holding multiple departments keeps the full cascading selector (scoped to allowed orgs).
  const allowedDepts = allowedOrgs.filter(isDepartment)
  if (deptIds.size > 1 || allowedDepts.length > 1) {
    return {
      mode: 'full',
      lockedMinistryId: null,
      lockedDepartmentId: null,
      singleOrg: null,
    }
  }

  if (allowedDivisions.length > 1 && deptIds.size === 1) {
    const lockedDepartmentId = [...deptIds][0]
    const dept = model.byId.get(lockedDepartmentId)
    const lockedMinistryId =
      dept?.parent_id !== null && dept?.parent_id !== undefined && model.byId.has(dept.parent_id)
        ? dept.parent_id
        : null
    return {
      mode: 'department-locked',
      lockedMinistryId,
      lockedDepartmentId,
      singleOrg: null,
    }
  }

  if (allowedDepts.length === 1) {
    const dept = allowedDepts[0]
    const divisions = model.divisionsByDepartment.get(dept.id) ?? []
    if (divisions.length > 1) {
      const lockedMinistryId =
        dept.parent_id !== null && model.byId.has(dept.parent_id) ? dept.parent_id : null
      return {
        mode: 'department-locked',
        lockedMinistryId,
        lockedDepartmentId: dept.id,
        singleOrg: null,
      }
    }
  }

  const topOrg = [...allowedOrgs].sort((a, b) => Number(a.level) - Number(b.level) || a.id - b.id)[0] ?? null
  return {
    mode: 'single-org',
    lockedMinistryId: null,
    lockedDepartmentId: null,
    singleOrg: topOrg,
  }
}

export function resolveEffectiveOrgIds(selection: OrgFilterSelection): number[] {
  if (selection.divisionIds.length > 0) return [...new Set(selection.divisionIds)]
  if (selection.departmentId !== null) return [selection.departmentId]
  if (selection.ministryId !== null) return [selection.ministryId]
  return []
}

export function matchesOrgSearch(
  org: Pick<Organization, 'name_th' | 'abbreviation' | 'code'>,
  term: string,
): boolean {
  const needle = term.trim().toLowerCase()
  if (!needle) return true
  return (
    org.name_th.toLowerCase().includes(needle) ||
    (org.abbreviation ?? '').toLowerCase().includes(needle) ||
    org.code.toLowerCase().includes(needle)
  )
}

function parsePositiveInt(raw: unknown): number | null {
  const value = Array.isArray(raw) ? raw[0] : raw
  if (typeof value !== 'string') return null
  const trimmed = value.trim()
  if (!/^\d+$/.test(trimmed)) return null
  const num = Number(trimmed)
  return Number.isSafeInteger(num) && num > 0 ? num : null
}

function parsePositiveIntList(raw: unknown): number[] {
  const value = Array.isArray(raw) ? raw[0] : raw
  if (typeof value !== 'string') return []
  const ids: number[] = []
  for (const part of value.split(',')) {
    const id = parsePositiveInt(part)
    if (id !== null && !ids.includes(id)) ids.push(id)
  }
  return ids
}

export function parseOrgFilterQuery(
  query: Record<string, unknown>,
  model: OrgHierarchyModel,
): OrgFilterSelection {
  const rawMinistry = parsePositiveInt(query.ministry)
  const rawDept = parsePositiveInt(query.dept)
  const rawDivs = parsePositiveIntList(query.orgs)

  const ministryOrg = rawMinistry !== null ? model.byId.get(rawMinistry) : undefined
  let ministryId = ministryOrg && isMinistry(ministryOrg) ? ministryOrg.id : null

  const deptOrg = rawDept !== null ? model.byId.get(rawDept) : undefined
  let departmentId: number | null = null
  if (deptOrg && isDepartment(deptOrg)) {
    if (ministryId === null || deptOrg.parent_id === ministryId) {
      departmentId = deptOrg.id
      if (ministryId === null && deptOrg.parent_id !== null && model.byId.has(deptOrg.parent_id)) {
        ministryId = deptOrg.parent_id
      }
    }
  }

  const findAncestorOfType = (
    org: Organization,
    predicate: (candidate: Organization) => boolean,
  ): Organization | undefined => {
    let current: Organization | undefined = org
    const seen = new Set<number>()
    while (current && !seen.has(current.id)) {
      if (predicate(current)) return current
      seen.add(current.id)
      current = current.parent_id !== null ? model.byId.get(current.parent_id) : undefined
    }
    return undefined
  }

  const divisionIds: number[] = []
  for (const id of rawDivs) {
    const unit = model.byId.get(id)
    if (!unit || !isSelectableUnit(unit)) continue
    if (departmentId !== null) {
      const ancestorDept = findAncestorOfType(unit, isDepartment)
      if (ancestorDept?.id === departmentId) divisionIds.push(unit.id)
    } else if (ministryId !== null) {
      const ancestorMinistry = findAncestorOfType(unit, isMinistry)
      if (ancestorMinistry?.id === ministryId) divisionIds.push(unit.id)
    } else {
      divisionIds.push(unit.id)
    }
  }

  return { ministryId, departmentId, divisionIds }
}

export function serializeOrgFilterQuery(selection: OrgFilterSelection): Record<string, string> {
  const out: Record<string, string> = {}
  if (selection.ministryId !== null) out.ministry = String(selection.ministryId)
  if (selection.departmentId !== null) out.dept = String(selection.departmentId)
  if (selection.divisionIds.length > 0) out.orgs = selection.divisionIds.join(',')
  return out
}

export type OrgIdsInput = number[] | number | null | undefined

export function normalizeOrgIds(orgIds?: OrgIdsInput): number[] {
  if (Array.isArray(orgIds)) {
    return [...new Set(orgIds.filter((id) => Number.isInteger(id) && id > 0))]
  }
  if (typeof orgIds === 'number' && Number.isInteger(orgIds) && orgIds > 0) {
    return [orgIds]
  }
  return []
}

export function orgIdsQueryKey(orgIds?: OrgIdsInput, exactOrgs = false): string | null {
  const normalized = normalizeOrgIds(orgIds).sort((a, b) => a - b)
  if (normalized.length === 0) return null
  return exactOrgs ? `${normalized.join(',')}:exact` : normalized.join(',')
}

export function appendOrgIdsParam(
  params: URLSearchParams,
  orgIds?: OrgIdsInput,
  exactOrgs = false,
): void {
  const normalized = normalizeOrgIds(orgIds)
  if (normalized.length === 1) {
    params.set('org_id', String(normalized[0]))
  } else if (normalized.length > 1) {
    params.set('org_ids', normalized.join(','))
  }
  if (exactOrgs && normalized.length > 0) {
    params.set('exact_orgs', '1')
  }
}
