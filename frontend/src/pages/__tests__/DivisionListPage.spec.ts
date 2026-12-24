// @vitest-environment happy-dom
import { describe, expect, test, vi, beforeEach } from 'vitest'
import { flushPromises, mount, type DOMWrapper, type VueWrapper } from '@vue/test-utils'
import { ref } from 'vue'
import PrimeVue from 'primevue/config'
import DivisionListPage from '../DivisionListPage.vue'
import { DialogStub, SelectStub } from '@/components/__tests__/primeStubs'
import type { Organization } from '@/types/organization'

const create = vi.fn()
const update = vi.fn()
const remove = vi.fn()
const reorder = vi.fn()
const toastAdd = vi.fn()
const confirmDelete = vi.fn()
const confirmAction = vi.fn()
const rows = ref<Organization[]>([])

vi.mock('@/queries/useOrganizations', () => ({
  useAllOrganizations: () => ({ data: rows, isLoading: ref(false), isError: ref(false), error: ref(null) }),
  useCreateOrganization: () => ({ mutateAsync: create, isPending: ref(false) }),
  useUpdateOrganization: () => ({ mutateAsync: update, isPending: ref(false) }),
  useDeleteOrganization: () => ({ mutateAsync: remove, isPending: ref(false) }),
  useReorderOrganizations: () => ({ mutateAsync: reorder, isPending: ref(false) }),
}))

vi.mock('primevue/usetoast', () => ({ useToast: () => ({ add: toastAdd }) }))
vi.mock('@/composables/useDeleteConfirm', () => ({ useDeleteConfirm: () => confirmDelete }))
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

function sampleRows(): Organization[] {
  return [
    org(1, null, 'ministry', 0, { name_th: 'กระทรวงตัวอย่าง' }),
    org(2, 1, 'department', 1, { name_th: 'กรมหนึ่ง', sort_order: 1 }),
    org(3, 1, 'department', 1, { name_th: 'กรมสอง', sort_order: 2 }),
    org(10, 2, 'division', 2, { name_th: 'กองแรก', sort_order: 1, abbreviation: 'กร.' }),
    org(11, 2, 'division', 2, { name_th: 'กองถัดไป', sort_order: 2 }),
    org(12, 2, 'province', 2, { name_th: 'สำนักงานจังหวัดตัวอย่าง', sort_order: 3 }),
    org(13, 2, 'division', 2, { name_th: 'กองที่ปิดแล้ว', sort_order: 4, is_active: 0 }),
    org(20, 3, 'division', 2, { name_th: 'กองของกรมสอง' }),
    org(110, 10, 'section', 3, { name_th: 'กลุ่มงานเอ' }),
    org(111, 110, 'section', 4, { name_th: 'งานลึกสุด' }),
  ]
}

function mountPage(stubs: Record<string, boolean> = {}): VueWrapper {
  return mount(DivisionListPage, {
    global: { plugins: [PrimeVue], stubs: { Dialog: DialogStub, Select: SelectStub, ...stubs } },
  })
}

const bodyRows = (wrapper: VueWrapper): DOMWrapper<Element>[] => wrapper.findAll('tbody tr')

function row(wrapper: VueWrapper, name: string): DOMWrapper<Element> {
  const found = bodyRows(wrapper).find((tr) => tr.find(`[aria-label="สลับสถานะ ${name}"]`).exists())
  if (!found) throw new Error(`no row for ${name}`)
  return found
}

const hasRow = (wrapper: VueWrapper, name: string): boolean =>
  wrapper.find(`[aria-label="สลับสถานะ ${name}"]`).exists()

const button = (scope: DOMWrapper<Element> | VueWrapper, label: string) =>
  scope.findAll('button').find((b) => b.text() === label)

async function expand(wrapper: VueWrapper, name: string): Promise<void> {
  await wrapper.get(`button[aria-label="แสดงหรือซ่อนหน่วยย่อยของ ${name}"]`).trigger('click')
}

async function toggle(wrapper: VueWrapper, name: string): Promise<void> {
  await wrapper.get(`input[aria-label="สลับสถานะ ${name}"]`).trigger('change')
  await flushPromises()
}

const isOn = (wrapper: VueWrapper, name: string): boolean =>
  (wrapper.get(`input[aria-label="สลับสถานะ ${name}"]`).element as HTMLInputElement).checked

async function acceptClose(): Promise<void> {
  await confirmAction.mock.calls[confirmAction.mock.calls.length - 1][0].accept()
  await flushPromises()
}

const lastToast = (): string => toastAdd.mock.calls[toastAdd.mock.calls.length - 1]?.[0].summary

describe('DivisionListPage', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    create.mockResolvedValue({})
    update.mockResolvedValue({})
    remove.mockResolvedValue({})
    rows.value = sampleRows()
  })

  test("lists the first open department's units and hides closed ones", async () => {
    const wrapper = mountPage()
    await flushPromises()

    expect(hasRow(wrapper, 'กองแรก')).toBe(true)
    expect(hasRow(wrapper, 'สำนักงานจังหวัดตัวอย่าง')).toBe(true)
    expect(hasRow(wrapper, 'กองของกรมสอง')).toBe(false)
    expect(hasRow(wrapper, 'กองที่ปิดแล้ว')).toBe(false)
    expect(row(wrapper, 'กองแรก').text()).toContain('(กร.)')
    expect(row(wrapper, 'สำนักงานจังหวัดตัวอย่าง').text()).toContain('สำนักงานจังหวัด')
  })

  test('switches to another department', async () => {
    const wrapper = mountPage()
    await flushPromises()

    await wrapper.get('select').setValue('3')

    expect(hasRow(wrapper, 'กองของกรมสอง')).toBe(true)
    expect(hasRow(wrapper, 'กองแรก')).toBe(false)
  })

  test('shows closed units on request', async () => {
    const wrapper = mountPage()
    await flushPromises()

    await wrapper.get('#unit-include-inactive').trigger('change')

    expect(row(wrapper, 'กองที่ปิดแล้ว').text()).toContain('ไม่ใช้งาน')
  })

  test('adds a กอง/สำนัก under the selected department', async () => {
    const wrapper = mountPage()
    await flushPromises()

    await button(wrapper, 'เพิ่มกอง/สำนัก')!.trigger('click')
    await wrapper.get('#unit-code').setValue('NEW')
    await wrapper.get('#unit-name').setValue('กองใหม่')
    await wrapper.get('form').trigger('submit')

    await vi.waitFor(() =>
      expect(create).toHaveBeenCalledWith(
        expect.objectContaining({ code: 'NEW', parent_id: 2, org_type: 'division', sort_order: 5 }),
      ),
    )
    await flushPromises()
    expect(lastToast()).toBe('เพิ่มกอง/สำนักสำเร็จ')
    expect(wrapper.find('form').exists()).toBe(false)
  })

  test('adds a sub-unit from its parent row', async () => {
    const wrapper = mountPage()
    await flushPromises()

    await button(row(wrapper, 'สำนักงานจังหวัดตัวอย่าง'), 'เพิ่มหน่วยย่อย')!.trigger('click')
    await wrapper.get('#unit-code').setValue('BR')
    await wrapper.get('#unit-name').setValue('สาขาใหม่')
    await wrapper.get('form').trigger('submit')

    await vi.waitFor(() =>
      expect(create).toHaveBeenCalledWith(expect.objectContaining({ parent_id: 12, org_type: 'office' })),
    )
  })

  test('offers no sub-unit button on a level 4 row', async () => {
    const wrapper = mountPage()
    await flushPromises()

    await expand(wrapper, 'กองแรก')
    await expand(wrapper, 'กลุ่มงานเอ')

    expect(button(row(wrapper, 'กลุ่มงานเอ'), 'เพิ่มหน่วยย่อย')).toBeDefined()
    expect(button(row(wrapper, 'งานลึกสุด'), 'เพิ่มหน่วยย่อย')).toBeUndefined()
  })

  test('edits a unit', async () => {
    const wrapper = mountPage()
    await flushPromises()

    await button(row(wrapper, 'กองถัดไป'), 'แก้ไข')!.trigger('click')
    await wrapper.get('#unit-abbr').setValue('กถ.')
    await wrapper.get('form').trigger('submit')

    await vi.waitFor(() =>
      expect(update).toHaveBeenCalledWith({
        id: 11,
        data: expect.objectContaining({ code: 'U-11', abbreviation: 'กถ.', parent_id: 2, is_active: true }),
      }),
    )
    await flushPromises()
    expect(lastToast()).toBe('แก้ไขกอง/สำนักสำเร็จ')
  })

  test('closes and reopens a unit from the table', async () => {
    const wrapper = mountPage()
    await flushPromises()

    await toggle(wrapper, 'กองถัดไป')
    await acceptClose()

    expect(update).toHaveBeenLastCalledWith({ id: 11, data: { is_active: false } })
    expect(lastToast()).toBe('ปิดใช้งานหน่วยงานแล้ว')

    await wrapper.get('#unit-include-inactive').trigger('change')
    await toggle(wrapper, 'กองที่ปิดแล้ว')

    expect(update).toHaveBeenLastCalledWith({ id: 13, data: { is_active: true } })
    expect(lastToast()).toBe('เปิดใช้งานหน่วยงานแล้ว')
    expect(confirmAction).toHaveBeenCalledTimes(1)
  })

  test('asks before closing and leaves the unit open when not confirmed', async () => {
    const wrapper = mountPage()
    await flushPromises()

    await toggle(wrapper, 'กองถัดไป')

    expect(confirmAction).toHaveBeenCalledWith(
      expect.objectContaining({ tone: 'danger', acceptLabel: 'ปิดใช้งาน', message: 'ยืนยันปิดใช้งาน "กองถัดไป"?' }),
    )
    expect(update).not.toHaveBeenCalled()
    expect(isOn(wrapper, 'กองถัดไป')).toBe(true)
  })

  test('says the sub-units are closed too when the unit had open ones', async () => {
    const wrapper = mountPage()
    await flushPromises()

    await toggle(wrapper, 'กองแรก')
    expect(confirmAction.mock.calls[0][0].message).toContain('หน่วยย่อยที่เปิดอยู่อีก 2 หน่วย')
    await acceptClose()

    expect(update).toHaveBeenLastCalledWith({ id: 10, data: { is_active: false } })
    expect(lastToast()).toBe('ปิดใช้งานหน่วยงานและหน่วยย่อยทั้งหมดแล้ว')
  })

  test('moves a unit among its siblings', async () => {
    const wrapper = mountPage()
    await flushPromises()

    const up = (name: string) => wrapper.get(`button[aria-label="เลื่อน ${name} ขึ้น"]`)
    const down = (name: string) => wrapper.get(`button[aria-label="เลื่อน ${name} ลง"]`)
    expect(up('กองแรก').attributes('disabled')).toBeDefined()
    expect(down('สำนักงานจังหวัดตัวอย่าง').attributes('disabled')).toBeDefined()

    await down('กองแรก').trigger('click')
    await flushPromises()

    expect(reorder).toHaveBeenCalledWith([
      { id: 11, sort_order: 1 },
      { id: 10, sort_order: 2 },
    ])
    expect(lastToast()).toBe('จัดลำดับกอง/สำนักสำเร็จ')
  })

  test('search opens the path to a match and stops reordering', async () => {
    const wrapper = mountPage()
    await flushPromises()

    await wrapper.get('input[aria-label="ค้นหาหน่วยงาน"]').setValue('ลึกสุด')
    await flushPromises()

    expect(hasRow(wrapper, 'งานลึกสุด')).toBe(true)
    expect(hasRow(wrapper, 'กองถัดไป')).toBe(false)
    expect(wrapper.get('button[aria-label="เลื่อน งานลึกสุด ขึ้น"]').attributes('disabled')).toBeDefined()
  })

  test('keeps search results open on the next page', async () => {
    rows.value = [
      ...sampleRows().slice(0, 3),
      // One row more than a page holds.
      ...Array.from({ length: 26 }, (_, i) => [
        org(1000 + i, 2, 'division', 2, { name_th: `กองที่ ${i}`, sort_order: i }),
        org(2000 + i, 1000 + i, 'section', 3, { name_th: `กลุ่มเป้าหมาย ${i}` }),
      ]).flat(),
    ]
    // The row widgets are irrelevant here and make 50 rows slow to render.
    const wrapper = mountPage({ RowActions: true, Button: true, Tag: true, ArrowUp: true, ArrowDown: true })
    await flushPromises()

    await wrapper.get('input[aria-label="ค้นหาหน่วยงาน"]').setValue('เป้าหมาย')
    await flushPromises()
    await wrapper.get('button[aria-label="Next Page"]').trigger('click')
    await flushPromises()

    expect(hasRow(wrapper, 'กลุ่มเป้าหมาย 25')).toBe(true)
  })

  test('deletes after confirmation', async () => {
    const wrapper = mountPage()
    await flushPromises()

    await button(row(wrapper, 'กองถัดไป'), 'ลบ')!.trigger('click')
    expect(remove).not.toHaveBeenCalled()
    await confirmDelete.mock.calls[0][0].accept()
    await flushPromises()

    expect(remove).toHaveBeenCalledWith(11)
    expect(lastToast()).toBe('ลบกอง/สำนักสำเร็จ')
  })
})
