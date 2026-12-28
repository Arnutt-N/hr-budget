// @vitest-environment happy-dom
import { nextTick, ref } from 'vue'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import type { Organization } from '@/types/organization'
import type { MyPermissions } from '@/types/rbac'

const mockRoute = { query: {} as Record<string, string | string[]> }
const routerReplace = vi.fn()

vi.mock('vue-router', () => ({
  useRoute: () => mockRoute,
  useRouter: () => ({ replace: routerReplace }),
}))

import { useOrgHierarchyFilter } from '../useOrgHierarchyFilter'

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
  makeOrg({ id: 5, code: 'MOJ', name_th: 'กระทรวงยุติธรรม', org_type: 'ministry', level: 0 }),
  makeOrg({ id: 6, parent_id: 5, code: 'MOJ-OPS', name_th: 'สำนักงานปลัดกระทรวงยุติธรรม', org_type: 'department', level: 1 }),
  makeOrg({ id: 19, parent_id: 6, code: 'OPS-HR', name_th: 'กองบริหารทรัพยากรบุคคล', org_type: 'division', level: 2 }),
  makeOrg({ id: 8, parent_id: 6, code: 'OPS-STRAT', name_th: 'กองยุทธศาสตร์และแผนงาน', org_type: 'division', level: 2 }),
]

const ADMIN_PERMS: MyPermissions = {
  user_id: 1,
  is_super_admin: true,
  has_all_orgs: true,
  organization_ids: [],
  permissions: ['*'],
  disbursement_record_scope: { has_all_orgs: true, organization_ids: [] },
}

const ALL_ORGS_PERMS: MyPermissions = {
  user_id: 2,
  is_super_admin: false,
  has_all_orgs: true,
  organization_ids: [],
  permissions: ['report.view'],
  disbursement_record_scope: { has_all_orgs: true, organization_ids: [] },
}

const SCOPED_PERMS: MyPermissions = {
  user_id: 3,
  is_super_admin: false,
  has_all_orgs: false,
  organization_ids: [19],
  permissions: ['report.view'],
  disbursement_record_scope: { has_all_orgs: false, organization_ids: [19] },
}

describe('useOrgHierarchyFilter', () => {
  beforeEach(() => {
    mockRoute.query = {}
    routerReplace.mockReset()
  })

  it('hydrates filterSelection from route.query once organizations and permissions load', async () => {
    mockRoute.query = { ministry: '5', dept: '6', orgs: '19,8', tab: 'funds' }
    const organizations = ref<readonly Organization[] | undefined>(undefined)
    const permissions = ref<MyPermissions | undefined>(undefined)

    const filter = useOrgHierarchyFilter(organizations, permissions)
    expect(filter.permissionsLoaded.value).toBe(false)
    expect(filter.filterSelection.value).toEqual({
      ministryId: null,
      departmentId: null,
      divisionIds: [],
    })

    permissions.value = ADMIN_PERMS
    organizations.value = ORGS
    await nextTick()

    expect(filter.permissionsLoaded.value).toBe(true)
    expect(filter.filterSelection.value).toEqual({
      ministryId: 5,
      departmentId: 6,
      divisionIds: [19, 8],
    })
    expect(filter.effectiveOrgIds.value).toEqual([19, 8])
    expect(filter.isExactOrgSelection.value).toBe(true)
  })

  it('updates selection and syncs router query while preserving unrelated params', () => {
    mockRoute.query = { tab: 'funds', ministry: '5', dept: '6', orgs: '19' }
    const organizations = ref<readonly Organization[] | undefined>(ORGS)
    const permissions = ref<MyPermissions | undefined>(ADMIN_PERMS)

    const filter = useOrgHierarchyFilter(organizations, permissions)
    filter.updateFilterSelection({
      ministryId: 5,
      departmentId: 6,
      divisionIds: [8],
    })

    expect(filter.filterSelection.value).toEqual({
      ministryId: 5,
      departmentId: 6,
      divisionIds: [8],
    })
    expect(filter.effectiveOrgIds.value).toEqual([8])
    expect(filter.isExactOrgSelection.value).toBe(true)
    expect(routerReplace).toHaveBeenCalledWith({
      query: { tab: 'funds', ministry: '5', dept: '6', orgs: '8' },
    })

    filter.updateFilterSelection({
      ministryId: 5,
      departmentId: 6,
      divisionIds: [],
    })

    expect(filter.effectiveOrgIds.value).toEqual([6])
    expect(filter.isExactOrgSelection.value).toBe(false)
    expect(routerReplace).toHaveBeenLastCalledWith({
      query: { tab: 'funds', ministry: '5', dept: '6' },
    })
  })

  it('computes allowedOrgIds based on super admin and has_all_orgs flags', () => {
    const organizations = ref<readonly Organization[] | undefined>(ORGS)

    const adminFilter = useOrgHierarchyFilter(organizations, ref(ADMIN_PERMS))
    expect(adminFilter.allowedOrgIds.value).toBeNull()

    const allOrgsFilter = useOrgHierarchyFilter(organizations, ref(ALL_ORGS_PERMS))
    expect(allOrgsFilter.allowedOrgIds.value).toBeNull()

    const scopedFilter = useOrgHierarchyFilter(organizations, ref(SCOPED_PERMS))
    expect(scopedFilter.allowedOrgIds.value).toEqual([19])
  })
})
