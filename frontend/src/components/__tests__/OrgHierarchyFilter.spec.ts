// @vitest-environment happy-dom
import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import OrgHierarchyFilter from '../OrgHierarchyFilter.vue'
import type { OrgFilterSelection } from '@/lib/orgHierarchyFilter'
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
  makeOrg({ id: 6, parent_id: 5, code: 'MOJ-OPS', name_th: 'สำนักงานปลัดกระทรวงยุติธรรม', abbreviation: 'สป.ยธ.', org_type: 'department', level: 1 }),
  makeOrg({ id: 19, parent_id: 6, code: 'OPS-HR', name_th: 'กองบริหารทรัพยากรบุคคล', abbreviation: 'บค.', org_type: 'division', level: 2, sort_order: 1 }),
  makeOrg({ id: 8, parent_id: 6, code: 'OPS-STRAT', name_th: 'กองยุทธศาสตร์และแผนงาน', abbreviation: 'ยผ.', org_type: 'division', level: 2, sort_order: 2 }),
  makeOrg({ id: 49, parent_id: 6, code: 'OPS-JP-CMI', name_th: 'สำนักงานยุติธรรมจังหวัดเชียงใหม่', abbreviation: 'สยจ.ชม', org_type: 'division', level: 2, sort_order: 3 }),
]

const ADMIN_PERMS: MyPermissions = {
  user_id: 1,
  is_super_admin: true,
  has_all_orgs: true,
  permissions: [],
  organization_ids: [],
  disbursement_record_scope: { has_all_orgs: true, organization_ids: [] },
}

function mountFilter(modelValue: OrgFilterSelection, permissions: MyPermissions = ADMIN_PERMS) {
  return mount(OrgHierarchyFilter, {
    props: { organizations: ORGS, permissions, modelValue },
    attachTo: document.body,
  })
}

describe('OrgHierarchyFilter', () => {
  it('filters divisions by abbreviation/code and group tabs inside the popover', async () => {
    const wrapper = mountFilter({ ministryId: 5, departmentId: 6, divisionIds: [] })

    await wrapper.get('[data-test="trigger-division"]').trigger('click')
    expect(wrapper.find('[data-test="popover-division"]').exists()).toBe(true)

    await wrapper.get('[data-test="search-division"]').setValue('บค.')
    expect(wrapper.findAll('[data-test^="division-option-"]').map((el) => el.attributes('data-test'))).toEqual([
      'division-option-19',
    ])

    await wrapper.get('[data-test="clear-search-division"]').trigger('click')
    expect(wrapper.find('[data-test="popover-division"]').exists()).toBe(true)
    await wrapper.get('[data-test="tab-province"]').trigger('click')
    expect(wrapper.findAll('[data-test^="division-option-"]').map((el) => el.attributes('data-test'))).toEqual([
      'division-option-49',
    ])

    await wrapper.get('[data-test="select-visible-divisions"]').trigger('click')
    expect(wrapper.emitted('update:modelValue')?.at(-1)?.[0]).toEqual({
      ministryId: 5,
      departmentId: 6,
      divisionIds: [49],
    })
    wrapper.unmount()
  })

  it('removes chips individually and resets all filters', async () => {
    const wrapper = mountFilter({ ministryId: 5, departmentId: 6, divisionIds: [19, 8] })

    expect(wrapper.findAll('[data-test^="selected-chip-"]')).toHaveLength(2)
    await wrapper.get('[data-test="remove-chip-19"]').trigger('click')
    expect(wrapper.emitted('update:modelValue')?.at(-1)?.[0]).toEqual({
      ministryId: 5,
      departmentId: 6,
      divisionIds: [8],
    })

    await wrapper.get('[data-test="reset-org-filter"]').trigger('click')
    expect(wrapper.emitted('update:modelValue')?.at(-1)?.[0]).toEqual({
      ministryId: null,
      departmentId: null,
      divisionIds: [],
    })
    wrapper.unmount()
  })

  it('allows selecting any division without picking a department and shows only name and abbreviation', async () => {
    const wrapper = mountFilter({ ministryId: null, departmentId: null, divisionIds: [] })
    const trigger = wrapper.get('[data-test="trigger-division"]')
    expect((trigger.element as HTMLButtonElement).disabled).toBe(false)

    await trigger.trigger('click')
    const listText = wrapper.get('#org-filter-division-list').text()
    expect(listText).toContain('กองบริหารทรัพยากรบุคคล')
    expect(listText).toContain('บค.')
    expect(listText).toContain('สำนักงานยุติธรรมจังหวัดเชียงใหม่')
    expect(listText).not.toContain('ส่วนกลาง')
    expect(listText).not.toContain('ยุติธรรมจังหวัด |')
    expect(listText).not.toContain('OPS-HR')

    await wrapper.get('[data-test="division-option-19"]').trigger('click')
    expect(wrapper.emitted('update:modelValue')?.at(-1)?.[0]).toEqual({
      ministryId: null,
      departmentId: null,
      divisionIds: [19],
    })
    wrapper.unmount()
  })

  it('closes an open popover with Escape key', async () => {
    const wrapper = mountFilter({ ministryId: 5, departmentId: 6, divisionIds: [] })
    await wrapper.get('[data-test="trigger-division"]').trigger('click')
    expect(wrapper.find('[data-test="popover-division"]').exists()).toBe(true)

    document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }))
    await wrapper.vm.$nextTick()
    expect(wrapper.find('[data-test="popover-division"]').exists()).toBe(false)
    wrapper.unmount()
  })

  it('renders read-only banner for single-org users and locks ministry/dept for department-scoped users', () => {
    const singlePerms: MyPermissions = {
      ...ADMIN_PERMS,
      is_super_admin: false,
      has_all_orgs: false,
      organization_ids: [19],
    }
    const singleWrapper = mountFilter({ ministryId: null, departmentId: null, divisionIds: [] }, singlePerms)
    expect(singleWrapper.text()).toContain('ขอบเขตหน่วยงานของคุณ')
    expect(singleWrapper.text()).toContain('กองบริหารทรัพยากรบุคคล')
    expect(singleWrapper.find('[data-test="trigger-division"]').exists()).toBe(false)
    singleWrapper.unmount()

    const deptPerms: MyPermissions = {
      ...ADMIN_PERMS,
      is_super_admin: false,
      has_all_orgs: false,
      organization_ids: [19, 8],
    }
    const deptWrapper = mountFilter({ ministryId: 5, departmentId: 6, divisionIds: [] }, deptPerms)
    expect((deptWrapper.get('[data-test="trigger-ministry"]').element as HTMLButtonElement).disabled).toBe(true)
    expect((deptWrapper.get('[data-test="trigger-department"]').element as HTMLButtonElement).disabled).toBe(true)
    expect((deptWrapper.get('[data-test="trigger-division"]').element as HTMLButtonElement).disabled).toBe(false)
    deptWrapper.unmount()
  })

  it('collapses level-3 sub-units by default, expands on toggle or search, and collapses parent chip', async () => {
    const orgsWithSub: Organization[] = [
      ...ORGS,
      makeOrg({ id: 171, parent_id: 19, code: 'OPS-HR-PERSONNEL', name_th: 'กองบริหารทรัพยากรบุคคล (งบบุคลากร)', org_type: 'section', level: 3 }),
    ]
    const wrapper = mount(OrgHierarchyFilter, {
      props: { organizations: orgsWithSub, permissions: ADMIN_PERMS, modelValue: { ministryId: 5, departmentId: 6, divisionIds: [] } },
      attachTo: document.body,
    })

    await wrapper.get('[data-test="trigger-division"]').trigger('click')
    expect(wrapper.find('[data-test="division-group-19"]').exists()).toBe(true)
    expect(wrapper.get('[data-test="toggle-group-19"]').attributes('aria-expanded')).toBe('false')
    expect(wrapper.find('[data-test="division-option-171"]').exists()).toBe(false)

    // Click parent group while collapsed to select all children together
    await wrapper.get('[data-test="division-group-19"]').trigger('click')
    expect(wrapper.emitted('update:modelValue')?.at(-1)?.[0]).toEqual({
      ministryId: 5,
      departmentId: 6,
      divisionIds: [171, 19],
    })

    // Toggle expand button reveals sub-units
    await wrapper.get('[data-test="toggle-group-19"]').trigger('click')
    expect(wrapper.get('[data-test="toggle-group-19"]').attributes('aria-expanded')).toBe('true')
    expect(wrapper.get('[data-test="division-option-171"]').text()).toContain('กองบริหารทรัพยากรบุคคล (งบบุคลากร)')
    expect(wrapper.get('[data-test="division-option-19"]').text()).toContain('กองบริหารทรัพยากรบุคคล (งบกอง)')

    // Collapse again, then verify search auto-expands matched sub-unit
    await wrapper.get('[data-test="toggle-group-19"]').trigger('click')
    expect(wrapper.find('[data-test="division-option-171"]').exists()).toBe(false)
    await wrapper.get('[data-test="search-division"]').setValue('งบบุคลากร')
    expect(wrapper.find('[data-test="division-group-19"]').exists()).toBe(true)
    expect(wrapper.find('[data-test="division-option-171"]').exists()).toBe(true)
    expect(wrapper.find('[data-test="division-option-19"]').exists()).toBe(false)

    // Selecting all children of parent division collapses into a single summary chip
    await wrapper.setProps({ modelValue: { ministryId: 5, departmentId: 6, divisionIds: [171, 19] } })
    expect(wrapper.find('[data-test="selected-chip-group-19"]').exists()).toBe(true)
    expect(wrapper.get('[data-test="selected-chip-group-19"]').text()).toContain('กองบริหารทรัพยากรบุคคล (ทั้งหมด)')
    await wrapper.get('[data-test="remove-chip-group-19"]').trigger('click')
    expect(wrapper.emitted('update:modelValue')?.at(-1)?.[0]).toEqual({
      ministryId: 5,
      departmentId: 6,
      divisionIds: [],
    })
    wrapper.unmount()
  })

  it('caps visible chips at 4 and exposes remaining items in an overflow popover', async () => {
    const manyOrgs: Organization[] = [
      makeOrg({ id: 5, code: 'MOJ', name_th: 'กระทรวงยุติธรรม', abbreviation: 'ยธ.', org_type: 'ministry', level: 0 }),
      makeOrg({ id: 6, parent_id: 5, code: 'MOJ-OPS', name_th: 'สำนักงานปลัดกระทรวงยุติธรรม', abbreviation: 'สป.ยธ.', org_type: 'department', level: 1 }),
      makeOrg({ id: 101, parent_id: 6, code: 'OPS-A', name_th: 'กองเอ', abbreviation: 'กอ.' }),
      makeOrg({ id: 102, parent_id: 6, code: 'OPS-B', name_th: 'กองบี', abbreviation: 'กบ.' }),
      makeOrg({ id: 103, parent_id: 6, code: 'OPS-C', name_th: 'กองซี', abbreviation: 'กซ.' }),
      makeOrg({ id: 104, parent_id: 6, code: 'OPS-D', name_th: 'กองดี', abbreviation: 'กด.' }),
      makeOrg({ id: 105, parent_id: 6, code: 'OPS-E', name_th: 'กองอี', abbreviation: 'กอ.' }),
      makeOrg({ id: 106, parent_id: 6, code: 'OPS-F', name_th: 'กองเอฟ', abbreviation: 'กฟ.' }),
      makeOrg({ id: 107, parent_id: 6, code: 'OPS-G', name_th: 'กองจี', abbreviation: 'กจ.' }),
    ]
    const wrapper = mount(OrgHierarchyFilter, {
      props: {
        organizations: manyOrgs,
        permissions: ADMIN_PERMS,
        modelValue: { ministryId: 5, departmentId: 6, divisionIds: [101, 102, 103, 104, 105, 106] },
      },
      attachTo: document.body,
    })

    // 4 visible chips + "+อีก 2 รายการ"
    expect(wrapper.findAll('[data-test="selected-chips-row"] > [data-test^="selected-chip-"]')).toHaveLength(4)
    expect(wrapper.get('[data-test="chips-overflow-trigger"]').text()).toContain('+อีก 2 รายการ')
    expect(wrapper.find('[data-test="chips-overflow-popover"]').exists()).toBe(false)

    await wrapper.get('[data-test="chips-overflow-trigger"]').trigger('click')
    expect(wrapper.find('[data-test="chips-overflow-popover"]').exists()).toBe(true)
    expect(wrapper.find('[data-test="chips-overflow-popover"] [data-test="selected-chip-105"]').exists()).toBe(true)
    expect(wrapper.find('[data-test="chips-overflow-popover"] [data-test="selected-chip-106"]').exists()).toBe(true)

    await wrapper.get('[data-test="remove-chip-105"]').trigger('click')
    expect(wrapper.emitted('update:modelValue')?.at(-1)?.[0]).toEqual({
      ministryId: 5,
      departmentId: 6,
      divisionIds: [101, 102, 103, 104, 106],
    })

    // Selecting all 7 divisions collapses into a single summary chip
    await wrapper.setProps({
      modelValue: { ministryId: 5, departmentId: 6, divisionIds: [101, 102, 103, 104, 105, 106, 107] },
    })
    expect(wrapper.find('[data-test="selected-chip-all"]').exists()).toBe(true)
    expect(wrapper.get('[data-test="selected-chip-all"]').text()).toContain('ทุกสำนัก/กอง (7 หน่วยงาน)')

    // Overflow popover auto-closes when overflow drops to 0
    await wrapper.setProps({
      modelValue: { ministryId: 5, departmentId: 6, divisionIds: [101, 102, 103, 104, 105] },
    })
    await wrapper.get('[data-test="chips-overflow-trigger"]').trigger('click')
    expect(wrapper.find('[data-test="chips-overflow-popover"]').exists()).toBe(true)
    await wrapper.setProps({
      modelValue: { ministryId: 5, departmentId: 6, divisionIds: [101, 102, 103, 104] },
    })
    expect(wrapper.find('[data-test="chips-overflow-popover"]').exists()).toBe(false)
    // Adding a 5th item back should NOT reopen the closed popover
    await wrapper.setProps({
      modelValue: { ministryId: 5, departmentId: 6, divisionIds: [101, 102, 103, 104, 105] },
    })
    expect(wrapper.find('[data-test="chips-overflow-popover"]').exists()).toBe(false)
    wrapper.unmount()
  })

  it('shows clean department trigger label and supports keyboard highlight + ArrowRight/ArrowLeft group toggle', async () => {
    const orgsWithSub: Organization[] = [
      ...ORGS,
      makeOrg({ id: 171, parent_id: 19, code: 'OPS-HR-PERSONNEL', name_th: 'กองบริหารทรัพยากรบุคคล (งบบุคลากร)', org_type: 'section', level: 3 }),
    ]
    const wrapper = mount(OrgHierarchyFilter, {
      props: { organizations: orgsWithSub, permissions: ADMIN_PERMS, modelValue: { ministryId: null, departmentId: null, divisionIds: [] } },
      attachTo: document.body,
    })

    expect(wrapper.get('[data-test="trigger-department"]').text().trim()).toBe('ทุกกรม')

    await wrapper.get('[data-test="trigger-division"]').trigger('click')
    document.dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowDown' }))
    await wrapper.vm.$nextTick()
    expect(wrapper.get('[data-test="division-group-19"]').classes()).toContain('ring-1')

    document.dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowRight' }))
    await wrapper.vm.$nextTick()
    expect(wrapper.get('[data-test="toggle-group-19"]').attributes('aria-expanded')).toBe('true')
    expect(wrapper.find('[data-test="division-option-171"]').exists()).toBe(true)

    document.dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowLeft' }))
    await wrapper.vm.$nextTick()
    expect(wrapper.get('[data-test="toggle-group-19"]').attributes('aria-expanded')).toBe('false')
    expect(wrapper.find('[data-test="division-option-171"]').exists()).toBe(false)
    wrapper.unmount()
  })
})
