// @vitest-environment happy-dom
import { describe, expect, test } from 'vitest'
import { mount } from '@vue/test-utils'
import PrimeVue from 'primevue/config'
import RowActions from '../RowActions.vue'

function mountActions(props: Record<string, unknown> = {}, slots: Record<string, string> = {}) {
  return mount(RowActions, { props, slots, global: { plugins: [PrimeVue] } })
}

function buttonLabels(wrapper: ReturnType<typeof mountActions>): string[] {
  return wrapper.findAll('button').map((b) => b.text())
}

describe('RowActions', () => {
  test('shows edit and delete by default, edit first', () => {
    expect(buttonLabels(mountActions())).toEqual(['แก้ไข', 'ลบ'])
  })

  test('emits edit and delete from their own buttons', async () => {
    const wrapper = mountActions()
    const [edit, remove] = wrapper.findAll('button')

    await edit.trigger('click')
    expect(wrapper.emitted('edit')).toHaveLength(1)
    expect(wrapper.emitted('delete')).toBeUndefined()

    await remove.trigger('click')
    expect(wrapper.emitted('delete')).toHaveLength(1)
    expect(wrapper.emitted('edit')).toHaveLength(1)
  })

  test('showEdit=false leaves a delete-only row', () => {
    expect(buttonLabels(mountActions({ showEdit: false }))).toEqual(['ลบ'])
  })

  test('showDelete=false leaves an edit-only row', () => {
    expect(buttonLabels(mountActions({ showDelete: false }))).toEqual(['แก้ไข'])
  })

  test('the before slot renders extra buttons ahead of edit and delete', () => {
    const wrapper = mountActions({}, { before: '<button type="button">ตั้งเป็นปีปัจจุบัน</button>' })

    expect(buttonLabels(wrapper)).toEqual(['ตั้งเป็นปีปัจจุบัน', 'แก้ไข', 'ลบ'])
  })

  test('the delete button is the danger one', () => {
    const remove = mountActions().findAll('button')[1]

    expect(remove.classes()).toContain('p-button-danger')
  })
})
