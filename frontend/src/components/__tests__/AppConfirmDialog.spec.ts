// @vitest-environment happy-dom
import { afterEach, describe, expect, test } from 'vitest'
import { defineComponent, nextTick } from 'vue'
import { mount, flushPromises, type VueWrapper } from '@vue/test-utils'
import PrimeVue from 'primevue/config'
import ConfirmationService from 'primevue/confirmationservice'
import AppConfirmDialog from '../AppConfirmDialog.vue'
import { PRIMARY_CONFIRM_GROUP } from '@/composables/useAppConfirm'

const Harness = defineComponent({
  components: { AppConfirmDialog },
  setup: () => ({ PRIMARY_CONFIRM_GROUP }),
  template: '<div><AppConfirmDialog /><AppConfirmDialog :group="PRIMARY_CONFIRM_GROUP" icon="info" /></div>',
})

let wrapper: VueWrapper | undefined

async function open(options: { group?: string }): Promise<HTMLElement> {
  wrapper = mount(Harness, { attachTo: document.body, global: { plugins: [PrimeVue, ConfirmationService] } })
  const $confirm = wrapper.vm.$confirm as { require: (o: object) => void }
  $confirm.require({ header: 'h', message: 'm', ...options })
  await nextTick()
  await flushPromises()
  const dialogs = document.body.querySelectorAll<HTMLElement>('[role="alertdialog"]')
  expect(dialogs).toHaveLength(1)
  return dialogs[0]
}

afterEach(() => {
  wrapper?.unmount()
  wrapper = undefined
  document.body.innerHTML = ''
})

describe('AppConfirmDialog', () => {
  test('a confirm without a group shows the red warning icon', async () => {
    const dialog = await open({})

    expect(dialog.querySelector('svg.text-red-400')).not.toBeNull()
    expect(dialog.querySelector('svg.text-sky-400')).toBeNull()
  })

  test('a primary-group confirm shows the sky info icon', async () => {
    const dialog = await open({ group: PRIMARY_CONFIRM_GROUP })

    expect(dialog.querySelector('svg.text-sky-400')).not.toBeNull()
    expect(dialog.querySelector('svg.text-red-400')).toBeNull()
  })

  test('every confirm box has the same fixed width', async () => {
    const plain = await open({})
    expect(plain.style.width).toBe('28rem')

    wrapper?.unmount()
    document.body.innerHTML = ''

    const primary = await open({ group: PRIMARY_CONFIRM_GROUP })
    expect(primary.style.width).toBe('28rem')
  })

  test('renders custom labels and triggers accept/reject callbacks', async () => {
    let accepted = false
    const dialog = await open({
      acceptLabel: 'ลบเลย',
      rejectLabel: 'ไม่ลบ',
      accept: () => {
        accepted = true
      },
    } as { group?: string })

    const buttons = Array.from(dialog.querySelectorAll('button'))
    expect(buttons.map((b) => b.textContent?.trim())).toEqual(['ไม่ลบ', 'ลบเลย'])

    const labelledBy = dialog.getAttribute('aria-labelledby')
    expect(labelledBy).toBeTruthy()
    expect(document.getElementById(labelledBy!)?.textContent?.trim()).toBe('h')

    buttons[1].click()
    await nextTick()
    expect(accepted).toBe(true)
  })
})
