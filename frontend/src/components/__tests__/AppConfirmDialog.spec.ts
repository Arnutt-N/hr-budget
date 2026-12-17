// @vitest-environment happy-dom
import { afterEach, describe, expect, test } from 'vitest'
import { defineComponent, nextTick } from 'vue'
import { mount, flushPromises, type VueWrapper } from '@vue/test-utils'
import PrimeVue from 'primevue/config'
import ConfirmationService from 'primevue/confirmationservice'
import AppConfirmDialog from '../AppConfirmDialog.vue'
import { useAppConfirm, type AppConfirmOptions } from '@/composables/useAppConfirm'

let confirmAction: ReturnType<typeof useAppConfirm>

const Harness = defineComponent({
  components: { AppConfirmDialog },
  setup() {
    confirmAction = useAppConfirm()
  },
  template: '<AppConfirmDialog />',
})

let wrapper: VueWrapper | undefined

async function open(options: Pick<AppConfirmOptions, 'tone'> & Partial<AppConfirmOptions>): Promise<HTMLElement> {
  wrapper = mount(Harness, { attachTo: document.body, global: { plugins: [PrimeVue, ConfirmationService] } })
  confirmAction({ header: 'h', message: 'm', accept: () => {}, ...options })
  await nextTick()
  await flushPromises()
  const dialogs = document.body.querySelectorAll<HTMLElement>('[role="alertdialog"]')
  expect(dialogs).toHaveLength(1)
  return dialogs[0]
}

function buttons(dialog: HTMLElement): HTMLButtonElement[] {
  return Array.from(dialog.querySelectorAll('button'))
}

// happy-dom has no button.autofocus property, so Vue writes autofocus="false" where a browser drops the attribute.
function autofocused(button: HTMLButtonElement): boolean {
  const value = button.getAttribute('autofocus')
  return value !== null && value !== 'false'
}

afterEach(() => {
  wrapper?.unmount()
  wrapper = undefined
  document.body.innerHTML = ''
})

describe('AppConfirmDialog', () => {
  test('a danger confirm shows the red warning icon and a red accept button, and autofocuses cancel', async () => {
    const dialog = await open({ tone: 'danger' })
    const [cancel, accept] = buttons(dialog)

    expect(dialog.querySelector('svg.text-red-400')).not.toBeNull()
    expect(dialog.querySelector('svg.text-sky-400')).toBeNull()
    expect(accept.classList).toContain('p-button-danger')
    expect(autofocused(cancel)).toBe(true)
    expect(autofocused(accept)).toBe(false)
  })

  test('a primary confirm shows the sky info icon and a primary accept button, and autofocuses accept', async () => {
    const dialog = await open({ tone: 'primary' })
    const [cancel, accept] = buttons(dialog)

    expect(dialog.querySelector('svg.text-sky-400')).not.toBeNull()
    expect(dialog.querySelector('svg.text-red-400')).toBeNull()
    expect(accept.classList).toContain('p-button-primary')
    expect(accept.classList).not.toContain('p-button-danger')
    expect(autofocused(accept)).toBe(true)
    expect(autofocused(cancel)).toBe(false)
  })

  test.each(['danger', 'primary'] as const)('a %s confirm box has the fixed width', async (tone) => {
    const dialog = await open({ tone })

    expect(dialog.style.width).toBe('28rem')
  })

  test('renders custom labels and triggers the accept callback', async () => {
    let accepted = false
    const dialog = await open({
      tone: 'danger',
      acceptLabel: 'ลบเลย',
      rejectLabel: 'ไม่ลบ',
      accept: () => {
        accepted = true
      },
    })

    expect(buttons(dialog).map((b) => b.textContent?.trim())).toEqual(['ไม่ลบ', 'ลบเลย'])
    const labelledBy = dialog.getAttribute('aria-labelledby')
    expect(labelledBy).toBeTruthy()
    expect(document.getElementById(labelledBy!)?.textContent?.trim()).toBe('h')

    buttons(dialog)[1].click()
    await nextTick()
    expect(accepted).toBe(true)
  })
})
