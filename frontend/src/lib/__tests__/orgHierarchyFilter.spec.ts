import { describe, expect, it } from 'vitest'
import {
  appendOrgIdsParam,
  buildDivisionGroupItems,
  buildHierarchyModel,
  classifyDivisionGroup,
  matchesOrgSearch,
  orgIdsQueryKey,
  parseOrgFilterQuery,
  resolveEffectiveOrgIds,
  resolveFilterMode,
  serializeOrgFilterQuery,
} from '../orgHierarchyFilter'
import type { Organization } from '@/types/organization'
import type { MyPermissions } from '@/types/rbac'

function makeOrg(overrides: Partial<Organization> & Pick<Organization, 'id' | 'code' | 'name_th'>): Organization {
  return {
    parent_id: null,
    abbreviation: null,
    budget_allocated: null,
    level: 2,
    org_type: 'division',
    province_code: null,
    region: null,
    contact_phone: null,
    contact_email: null,
    address: null,
    sort_order: 1,
    is_active: 1,
    created_at: '',
    updated_at: '',
    ...overrides,
  }
}

const ORGS: Organization[] = [
  makeOrg({ id: 5, code: 'MOJ', name_th: 'กระทรวงยุติธรรม', abbreviation: 'ยธ.', org_type: 'ministry', level: 0 }),
  makeOrg({ id: 6, parent_id: 5, code: 'MOJ-OPS', name_th: 'สำนักงานปลัดกระทรวงยุติธรรม', abbreviation: 'สป.ยธ.', org_type: 'department', level: 1, sort_order: 1 }),
  makeOrg({ id: 16, parent_id: 5, code: 'OPS-MIN', name_th: 'สำนักงานรัฐมนตรี', abbreviation: 'สร.', org_type: 'department', level: 1, sort_order: 2 }),
  makeOrg({ id: 19, parent_id: 6, code: 'OPS-HR', name_th: 'กองบริหารทรัพยากรบุคคล', abbreviation: 'บค.', org_type: 'division', level: 2, sort_order: 1 }),
  makeOrg({ id: 8, parent_id: 6, code: 'OPS-STRAT', name_th: 'กองยุทธศาสตร์และแผนงาน', abbreviation: 'ยผ.', org_type: 'division', level: 2, sort_order: 2 }),
  makeOrg({ id: 49, parent_id: 6, code: 'OPS-JP-CMI', name_th: 'สำนักงานยุติธรรมจังหวัดเชียงใหม่', abbreviation: 'สยจ.ชม', org_type: 'division', level: 2, sort_order: 3 }),
  makeOrg({ id: 99, parent_id: 6, code: 'OPS-OLD', name_th: 'กองปิดใช้งาน', org_type: 'division', level: 2, is_active: 0 }),
]

function makePerms(overrides: Partial<MyPermissions> = {}): MyPermissions {
  return {
    user_id: 1,
    is_super_admin: false,
    has_all_orgs: false,
    permissions: [],
    organization_ids: [],
    disbursement_record_scope: { has_all_orgs: false, organization_ids: [] },
    ...overrides,
  }
}

describe('orgHierarchyFilter helpers', () => {
  it('classifies central vs provincial offices accurately', () => {
    expect(classifyDivisionGroup({ org_type: 'division', province_code: null, code: 'OPS-HR' })).toBe('central')
    expect(classifyDivisionGroup({ org_type: 'division', province_code: null, code: 'OPS-JP-CMI' })).toBe('province')
    expect(classifyDivisionGroup({ org_type: 'province', province_code: null, code: 'JP-50' })).toBe('province')
    expect(classifyDivisionGroup({ org_type: 'division', province_code: '50', code: 'CUSTOM' })).toBe('province')
  })

  it('builds a hierarchy model excluding inactive units and preserving ancestors when scoped', () => {
    const full = buildHierarchyModel(ORGS)
    expect(full.ministries.map((m) => m.id)).toEqual([5])
    expect(full.divisionsByDepartment.get(6)?.map((d) => d.id)).toEqual([19, 8, 49])

    const scoped = buildHierarchyModel(ORGS, [19, 49])
    expect(scoped.ministries.map((m) => m.id)).toEqual([5])
    expect(scoped.departmentsByMinistry.get(5)?.map((d) => d.id)).toEqual([6])
    expect(scoped.divisionsByDepartment.get(6)?.map((d) => d.id)).toEqual([19, 49])
  })

  it('resolves RBAC filter modes correctly', () => {
    const fullModel = buildHierarchyModel(ORGS)
    expect(resolveFilterMode(makePerms({ is_super_admin: true }), fullModel).mode).toBe('full')
    expect(resolveFilterMode(makePerms({ has_all_orgs: true }), fullModel).mode).toBe('full')

    const deptModel = buildHierarchyModel(ORGS, [19, 8])
    const deptMode = resolveFilterMode(makePerms({ organization_ids: [19, 8] }), deptModel)
    expect(deptMode.mode).toBe('department-locked')
    expect(deptMode.lockedMinistryId).toBe(5)
    expect(deptMode.lockedDepartmentId).toBe(6)

    const singleModel = buildHierarchyModel(ORGS, [19])
    const singleMode = resolveFilterMode(makePerms({ organization_ids: [19] }), singleModel)
    expect(singleMode.mode).toBe('single-org')
    expect(singleMode.singleOrg?.id).toBe(19)
  })

  it('resolves effective org IDs from most-specific selected level', () => {
    expect(resolveEffectiveOrgIds({ ministryId: null, departmentId: null, divisionIds: [] })).toEqual([])
    expect(resolveEffectiveOrgIds({ ministryId: 5, departmentId: null, divisionIds: [] })).toEqual([5])
    expect(resolveEffectiveOrgIds({ ministryId: 5, departmentId: 6, divisionIds: [] })).toEqual([6])
    expect(resolveEffectiveOrgIds({ ministryId: 5, departmentId: 6, divisionIds: [19, 8] })).toEqual([19, 8])
  })

  it('searches by Thai name, abbreviation, and code', () => {
    const hr = ORGS.find((o) => o.id === 19)!
    expect(matchesOrgSearch(hr, 'ทรัพยากร')).toBe(true)
    expect(matchesOrgSearch(hr, 'บค.')).toBe(true)
    expect(matchesOrgSearch(hr, 'ops-hr')).toBe(true)
    expect(matchesOrgSearch(hr, 'เชียงใหม่')).toBe(false)
  })

  it('parses and serializes URL query strings safely', () => {
    const model = buildHierarchyModel(ORGS)
    expect(parseOrgFilterQuery({ orgs: '19,49,999,abc' }, model)).toEqual({
      ministryId: null,
      departmentId: null,
      divisionIds: [19, 49],
    })
    expect(parseOrgFilterQuery({ ministry: '5', dept: '6', orgs: '19,49' }, model)).toEqual({
      ministryId: 5,
      departmentId: 6,
      divisionIds: [19, 49],
    })
    expect(parseOrgFilterQuery({ ministry: 'bad', dept: '-1', orgs: '' }, model)).toEqual({
      ministryId: null,
      departmentId: null,
      divisionIds: [],
    })
    expect(serializeOrgFilterQuery({ ministryId: 5, departmentId: 6, divisionIds: [19, 8] })).toEqual({
      ministry: '5',
      dept: '6',
      orgs: '19,8',
    })
  })

  it('appends single org_id or multi org_ids params and exact_orgs flag', () => {
    const single = new URLSearchParams()
    appendOrgIdsParam(single, [19])
    expect(single.toString()).toBe('org_id=19')

    const singleExact = new URLSearchParams()
    appendOrgIdsParam(singleExact, [19], true)
    expect(singleExact.toString()).toBe('org_id=19&exact_orgs=1')

    const multi = new URLSearchParams()
    appendOrgIdsParam(multi, [49, 19], true)
    expect(multi.toString()).toBe('org_ids=49%2C19&exact_orgs=1')

    expect(orgIdsQueryKey([49, 19])).toBe('19,49')
    expect(orgIdsQueryKey([49, 19], true)).toBe('19,49:exact')
    expect(orgIdsQueryKey([])).toBeNull()
  })

  it('builds indented group items with OPS-HR personnel budget first and division budget labeled', () => {
    const withSub = [
      ...ORGS,
      makeOrg({ id: 171, parent_id: 19, code: 'OPS-HR-PERSONNEL', name_th: 'กองบริหารทรัพยากรบุคคล (งบบุคลากร)', org_type: 'section', level: 3 }),
      makeOrg({ id: 39, parent_id: 8, code: 'OPS-STRAT-CENTRAL', name_th: 'กองยุทธศาสตร์และแผนงาน (บริหารส่วนกลาง)', org_type: 'section', level: 3 }),
    ]
    const model = buildHierarchyModel(withSub)
    const hrItems = buildDivisionGroupItems(withSub.find((o) => o.id === 19)!, model)
    expect(hrItems.map((item) => [item.id, item.label])).toEqual([
      [171, 'กองบริหารทรัพยากรบุคคล (งบบุคลากร)'],
      [19, 'กองบริหารทรัพยากรบุคคล (งบกอง)'],
    ])

    const stratItems = buildDivisionGroupItems(withSub.find((o) => o.id === 8)!, model)
    expect(stratItems.map((item) => [item.id, item.label])).toEqual([
      [8, 'กองยุทธศาสตร์และแผนงาน'],
      [39, 'กองยุทธศาสตร์และแผนงาน (บริหารส่วนกลาง)'],
    ])

    expect(parseOrgFilterQuery({ ministry: '5', dept: '6', orgs: '171,19' }, model)).toEqual({
      ministryId: 5,
      departmentId: 6,
      divisionIds: [171, 19],
    })
  })
})
