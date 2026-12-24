// @vitest-environment happy-dom
import { describe, expect, test, vi, beforeEach } from 'vitest'
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import PrimeVue from 'primevue/config'
import UnitFormDialog from '../UnitFormDialog.vue'
import { DialogStub, SelectStub } from './primeStubs'
import type { Organization } from '@/types/organization'

const create = vi.fn()
const update = vi.fn()
const toastAdd = vi.fn()
const confirmAction = vi.fn()

vi.mock('@/queries/useOrganizations', () => ({
  useCreateOrganization: () => ({ mutateAsync: create, isPending: { value: false } }),
  useUpdateOrganization: () => ({ mutateAsync: update, isPending: { value: false } }),
}))

vi.mock('primevue/usetoast', () => ({ useToast: () => ({ add: toastAdd }) }))
vi.mock('@/composables/useAppConfirm', () => ({ useAppConfirm: () => confirmAction }))

function org(
  id: number,
  parentId: number | null,
  orgType: string,
  level: number,
  extra: Partial<Organization> = {},
): Organization {
  return {
    id,
    parent_id: parentId,
    org_type: orgType,
    level,
    code: `U-${id}`,
    name_th: `หน่วย ${id}`,
    abbreviation: null,
    sort_order: 1,
    is_active: 1,
    ...extra,
  } as Organization
}

const rows: Organization[] = [
  org(1, null, 'ministry', 0, { name_th: 'กระทรวงหนึ่ง' }),
  org(2, 1, 'department', 1, { name_th: 'กรมหนึ่ง' }),
  org(3, 1, 'department', 1, { name_th: 'กรมสอง' }),
  org(10, 2, 'division', 2, { name_th: 'กองหนึ่ง', sort_order: 4 }),
  org(12, 2, 'division', 2, { name_th: 'สำนักงานจังหวัด', province_code: '50' }),
  org(13, 2, 'division', 2, { name_th: 'กองปิด', is_active: 0 }),
  org(110, 10, 'section', 3, { name_th: 'กลุ่มงานเอ', sort_order: 7 }),
  org(111, 110, 'section', 4, { name_th: 'งานลึกสุด' }),
  org(112, 10, 'section', 3, { name_th: 'กลุ่มงานบี' }),
]

const byId = (id: number): Organization => rows.find((row) => row.id === id) as Organization

function open(props: { unit?: Organization; parentId?: number }): VueWrapper {
  return mount(UnitFormDialog, {
    props: { visible: true, rows, departmentId: 2, unit: props.unit ?? null, parentId: props.parentId ?? null },
    global: { plugins: [PrimeVue], stubs: { Dialog: DialogStub, Select: SelectStub } },
  })
}

const value = (wrapper: VueWrapper, selector: string): string =>
  (wrapper.get(selector).element as HTMLInputElement | HTMLSelectElement).value

const optionLabels = (wrapper: VueWrapper, selector: string): string[] =>
  wrapper.get(selector).findAll('option').map((option) => option.text())

async function submit(wrapper: VueWrapper): Promise<void> {
  await wrapper.get('form').trigger('submit')
  await flushPromises()
}

describe('UnitFormDialog', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    create.mockResolvedValue({})
    update.mockResolvedValue({})
  })

  test('a new สำนัก/กอง starts under the department, after its last sibling', async () => {
    const wrapper = open({ parentId: 2 })
    await flushPromises()

    expect(wrapper.get('h2').text()).toBe('เพิ่มสำนัก/กอง')
    expect(value(wrapper, '#unit-parent')).toBe('2')
    expect(value(wrapper, '#unit-type')).toBe('division')
    expect(value(wrapper, '#unit-sort-order')).toBe('5')
    expect(optionLabels(wrapper, '#unit-parent')).toEqual(['กรมหนึ่ง', 'กรมสอง'])
    expect(optionLabels(wrapper, '#unit-type')).toEqual(['สำนัก/กอง', 'สำนักงานจังหวัด'])
    expect(wrapper.find('#unit-is-active').exists()).toBe(false)
  })

  test('a sub-unit of a สำนักงานจังหวัด starts as a สาขา', async () => {
    const wrapper = open({ parentId: 12 })
    await flushPromises()

    expect(wrapper.get('h2').text()).toBe('เพิ่มหน่วยย่อย')
    expect(value(wrapper, '#unit-type')).toBe('office')
    expect(value(wrapper, '#unit-sort-order')).toBe('1')
    expect(optionLabels(wrapper, '#unit-type')).toEqual(['กลุ่มงาน', 'สาขา'])
  })

  test('offers only open units that can still take a sub-unit as its parent', async () => {
    const wrapper = open({ parentId: 12 })
    await flushPromises()

    expect(optionLabels(wrapper, '#unit-parent')).toEqual([
      'สำนักงานจังหวัด',
      'กองหนึ่ง',
      'กองหนึ่ง / กลุ่มงานบี',
      'กองหนึ่ง / กลุ่มงานเอ',
    ])
  })

  test('keeps a closed unit as an option when it is the parent in question', async () => {
    const wrapper = open({ parentId: 13 })
    await flushPromises()

    expect(value(wrapper, '#unit-parent')).toBe('13')
  })

  test('changing the parent of a new sub-unit moves the order and default type with it', async () => {
    const wrapper = open({ parentId: 12 })
    await flushPromises()

    await wrapper.get('#unit-parent').setValue('10')
    await flushPromises()

    expect(value(wrapper, '#unit-type')).toBe('section')
    expect(value(wrapper, '#unit-sort-order')).toBe('8')
  })

  test('does not offer a unit or its own sub-units as its parent', async () => {
    const wrapper = open({ unit: byId(110) })
    await flushPromises()

    expect(wrapper.get('h2').text()).toBe('แก้ไขหน่วยย่อย')
    expect(optionLabels(wrapper, '#unit-parent')).toEqual(['สำนักงานจังหวัด', 'กองหนึ่ง', 'กองหนึ่ง / กลุ่มงานบี'])
  })

  async function pickType(wrapper: VueWrapper, type: string): Promise<void> {
    await wrapper.get('#unit-type').setValue(type)
    await flushPromises()
  }

  test('an edit offers every level, so a กลุ่มงาน can become a สำนัก/กอง under its กรม', async () => {
    const wrapper = open({ unit: byId(112) })
    await flushPromises()
    expect(optionLabels(wrapper, '#unit-type')).toEqual(['กระทรวง', 'กรม', 'สำนัก/กอง', 'สำนักงานจังหวัด', 'กลุ่มงาน', 'สาขา'])

    await pickType(wrapper, 'division')

    expect(value(wrapper, '#unit-parent')).toBe('2')
    expect(optionLabels(wrapper, '#unit-parent')).toEqual(['กรมหนึ่ง', 'กรมสอง'])
    await submit(wrapper)
    await vi.waitFor(() => expect(update).toHaveBeenCalled())
    expect(update.mock.calls[0][0].data).toMatchObject({ org_type: 'division', parent_id: 2 })
    await flushPromises()
    expect(wrapper.emitted('saved')).toEqual([[2]])
  })

  test('going back to the first level brings back the first parent', async () => {
    const wrapper = open({ unit: byId(112) })
    await flushPromises()

    await pickType(wrapper, 'division')
    await pickType(wrapper, 'section')

    expect(value(wrapper, '#unit-parent')).toBe('10')
  })

  test('asks for a parent when nothing above the unit fits the new level', async () => {
    const wrapper = open({ unit: byId(10) })
    await flushPromises()

    await pickType(wrapper, 'section')
    expect(optionLabels(wrapper, '#unit-parent')).toEqual(['สำนักงานจังหวัด'])
    await submit(wrapper)

    await vi.waitFor(() => expect(wrapper.text()).toContain('กรุณาเลือกต้นสังกัด'))
    expect(update).not.toHaveBeenCalled()
  })

  test('says where a unit went when it becomes a กรม', async () => {
    const wrapper = open({ unit: byId(112) })
    await flushPromises()

    await pickType(wrapper, 'department')
    expect(value(wrapper, '#unit-parent')).toBe('1')
    await submit(wrapper)

    await vi.waitFor(() => expect(update).toHaveBeenCalled())
    await flushPromises()
    expect(toastAdd).toHaveBeenCalledWith(expect.objectContaining({ detail: 'ย้ายไปอยู่ในเมนูหน่วยงานแล้ว' }))
  })

  test('a กระทรวง has no parent field and sends none', async () => {
    const wrapper = open({ unit: byId(112) })
    await flushPromises()

    await pickType(wrapper, 'ministry')
    expect(wrapper.find('#unit-parent').exists()).toBe(false)
    await submit(wrapper)

    await vi.waitFor(() => expect(update).toHaveBeenCalled())
    expect(update.mock.calls[0][0].data.parent_id).toBeNull()
    await flushPromises()
    expect(wrapper.emitted('saved')).toBeUndefined()
  })

  test('shows Thai errors and saves nothing when empty', async () => {
    const wrapper = open({ parentId: 2 })
    await flushPromises()

    await submit(wrapper)

    await vi.waitFor(() => expect(wrapper.text()).toContain('กรุณาระบุรหัส'))
    expect(wrapper.text()).toContain('กรุณาระบุชื่อหน่วยงาน')
    expect(create).not.toHaveBeenCalled()
  })

  test('creates with the chosen parent, type and order, then closes', async () => {
    const wrapper = open({ parentId: 2 })
    await flushPromises()

    await wrapper.get('#unit-code').setValue(' NEW-1 ')
    await wrapper.get('#unit-name').setValue('กองใหม่')
    await submit(wrapper)

    await vi.waitFor(() =>
      expect(create).toHaveBeenCalledWith({
        code: 'NEW-1',
        name_th: 'กองใหม่',
        abbreviation: undefined,
        org_type: 'division',
        parent_id: 2,
        sort_order: 5,
      }),
    )
    await flushPromises()
    expect(toastAdd).toHaveBeenCalledWith(expect.objectContaining({ summary: 'เพิ่มสำนัก/กองสำเร็จ' }))
    expect(wrapper.emitted('update:visible')).toEqual([[false]])
    expect(wrapper.emitted('saved')).toEqual([[2]])
  })

  test('saves an edit with the active flag', async () => {
    const wrapper = open({ unit: byId(112) })
    await flushPromises()

    await wrapper.get('#unit-abbr').setValue('กบ.')
    await submit(wrapper)

    await vi.waitFor(() =>
      expect(update).toHaveBeenCalledWith({
        id: 112,
        data: {
          code: 'U-112',
          name_th: 'กลุ่มงานบี',
          abbreviation: 'กบ.',
          org_type: 'section',
          parent_id: 10,
          sort_order: 1,
          is_active: true,
        },
      }),
    )
    await flushPromises()
    expect(toastAdd).toHaveBeenCalledWith(expect.objectContaining({ summary: 'แก้ไขสำนัก/กองสำเร็จ' }))
  })

  test('says the sub-units were closed too when an edit closes a unit that had open ones', async () => {
    const wrapper = open({ unit: byId(10) })
    await flushPromises()

    await wrapper.get('#unit-is-active').trigger('change')
    await submit(wrapper)

    await vi.waitFor(() => expect(confirmAction).toHaveBeenCalled())
    expect(update).not.toHaveBeenCalled()
    await confirmAction.mock.calls[0][0].accept()
    await flushPromises()
    expect(update.mock.calls[0][0].data.is_active).toBe(false)
    expect(toastAdd).toHaveBeenCalledWith(
      expect.objectContaining({ summary: 'แก้ไขสำนัก/กองสำเร็จ', detail: 'ปิดหน่วยย่อยที่อยู่ใต้ลงไปทั้งหมดด้วยแล้ว' }),
    )
    expect(wrapper.emitted('update:visible')).toEqual([[false]])
  })

  test('saves nothing and stays open when closing a unit is not confirmed', async () => {
    const wrapper = open({ unit: byId(10) })
    await flushPromises()

    await wrapper.get('#unit-is-active').trigger('change')
    await submit(wrapper)

    await vi.waitFor(() => expect(confirmAction).toHaveBeenCalled())
    await flushPromises()
    expect(update).not.toHaveBeenCalled()
    expect(wrapper.emitted('update:visible')).toBeUndefined()
  })

  test('shows the server message and stays open when saving fails', async () => {
    create.mockRejectedValueOnce(new Error('สำนัก/กองต้องอยู่ภายใต้กรม'))
    const wrapper = open({ parentId: 2 })
    await flushPromises()

    await wrapper.get('#unit-code').setValue('NEW-2')
    await wrapper.get('#unit-name').setValue('กองใหม่')
    await submit(wrapper)

    await vi.waitFor(() =>
      expect(toastAdd).toHaveBeenCalledWith(
        expect.objectContaining({ summary: 'บันทึกไม่สำเร็จ', detail: 'สำนัก/กองต้องอยู่ภายใต้กรม' }),
      ),
    )
    expect(wrapper.emitted('update:visible')).toBeUndefined()
  })
})
