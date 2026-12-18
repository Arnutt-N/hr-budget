// @vitest-environment happy-dom
import { defineComponent, nextTick, ref } from 'vue'
import { mount, type VueWrapper } from '@vue/test-utils'
import PrimeVue from 'primevue/config'
import { afterEach, describe, expect, test, vi } from 'vitest'
import ThaiDateInput from '../ThaiDateInput.vue'

const Host = defineComponent({
  components: { ThaiDateInput },
  props: {
    initial: { type: String, default: '' },
    min: { type: String, default: undefined },
    max: { type: String, default: undefined },
    disabled: { type: Boolean, default: false },
  },
  setup(props) {
    return { value: ref(props.initial) }
  },
  template: `
    <form @submit.prevent="$emit('submitted')">
      <label for="due">วันที่</label>
      <ThaiDateInput v-model="value" input-id="due" :min="min" :max="max" :disabled="disabled" />
    </form>
  `,
})

type HostProps = { initial?: string; min?: string; max?: string; disabled?: boolean }
type HostWrapper = VueWrapper<InstanceType<typeof Host>>

let wrapper: HostWrapper | null = null

function mountHost(props: HostProps = {}): HostWrapper {
  wrapper = mount(Host, {
    props,
    attachTo: document.body,
    global: { plugins: [PrimeVue], stubs: { transition: false } },
  }) as HostWrapper
  return wrapper
}

function model(host: HostWrapper): string {
  return (host.vm as unknown as { value: string }).value
}

function textInput(host: HostWrapper) {
  return host.find<HTMLInputElement>('input#due')
}

function toggleButton(host: HostWrapper) {
  return host.find<HTMLButtonElement>('button[aria-haspopup="dialog"]')
}

function popup(): HTMLElement | null {
  return document.body.querySelector<HTMLElement>('[role="dialog"]')
}

function cell(label: string): HTMLElement {
  const found = popup()?.querySelector<HTMLElement>(`td[aria-label="${label}"]`)
  if (!found) throw new Error(`no day cell labelled ${label}`)
  return found
}

function focusedLabel(): string | null {
  return document.activeElement?.getAttribute('aria-label') ?? null
}

async function press(key: string, init: KeyboardEventInit = {}): Promise<KeyboardEvent> {
  const target = document.activeElement ?? document.body
  const event = new KeyboardEvent('keydown', { key, bubbles: true, cancelable: true, ...init })
  target.dispatchEvent(event)
  await nextTick()
  await nextTick()
  return event
}

async function openPopup(host: HostWrapper): Promise<void> {
  await toggleButton(host).trigger('click')
  await nextTick()
  await nextTick()
}

afterEach(() => {
  wrapper?.unmount()
  wrapper = null
  vi.useRealTimers()
})

describe('ThaiDateInput typing', () => {
  test('shows the ISO model value as dd/mm/BBBB', () => {
    const host = mountHost({ initial: '2026-12-17' })

    expect(textInput(host).element.value).toBe('17/12/2569')
  })

  test('typing a BE date and leaving the field sets the model to the CE ISO date', async () => {
    const host = mountHost()

    await textInput(host).setValue('17/12/2569')
    await textInput(host).trigger('blur')

    expect(model(host)).toBe('2026-12-17')
  })

  test('Enter commits the typed date and shows it normalised', async () => {
    const host = mountHost()

    await textInput(host).setValue('1/2/2569')
    await textInput(host).trigger('keydown', { key: 'Enter' })

    expect(model(host)).toBe('2026-02-01')
    expect(textInput(host).element.value).toBe('01/02/2569')
  })

  test('clearing the text empties the model to an empty string', async () => {
    const host = mountHost({ initial: '2026-12-17' })

    await textInput(host).setValue('')
    await textInput(host).trigger('blur')

    expect(model(host)).toBe('')
  })

  test('invalid text shows a Thai message tied to the input and keeps the last valid date', async () => {
    const host = mountHost({ initial: '2026-12-17' })

    await textInput(host).setValue('31/02/2569')
    await textInput(host).trigger('blur')

    expect(model(host)).toBe('2026-12-17')
    const input = textInput(host)
    expect(input.attributes('aria-invalid')).toBe('true')
    const message = document.getElementById(input.attributes('aria-describedby') ?? '')
    expect(message?.textContent).toContain('ไม่มีวันที่')
    expect(message?.getAttribute('role')).toBe('alert')
  })

  test('a CE year shows the BE year to type and does not change the model', async () => {
    const host = mountHost()

    await textInput(host).setValue('17/12/2026')
    await textInput(host).trigger('blur')

    expect(model(host)).toBe('')
    expect(host.text()).toContain('2569')
  })

  test('Enter on invalid text blocks the form submit', async () => {
    const host = mountHost()
    await textInput(host).setValue('99/99/2569')

    const event = new KeyboardEvent('keydown', { key: 'Enter', bubbles: true, cancelable: true })
    textInput(host).element.dispatchEvent(event)

    expect(event.defaultPrevented).toBe(true)
  })

  test('fixing the text clears the message', async () => {
    const host = mountHost()
    await textInput(host).setValue('31/02/2569')
    await textInput(host).trigger('blur')

    await textInput(host).setValue('28/02/2569')
    await textInput(host).trigger('blur')

    expect(model(host)).toBe('2026-02-28')
    expect(textInput(host).attributes('aria-describedby')).toBeUndefined()
    expect(host.find('[role="alert"]').exists()).toBe(false)
  })
})

describe('ThaiDateInput label and state', () => {
  test('the label targets the text input', () => {
    const host = mountHost()
    const label = host.find<HTMLLabelElement>('label').element

    expect(document.getElementById(label.htmlFor)).toBe(textInput(host).element)
  })

  test('disabled disables both the text input and the calendar button', () => {
    const host = mountHost({ disabled: true })

    expect(textInput(host).element.disabled).toBe(true)
    expect(toggleButton(host).element.disabled).toBe(true)
  })
})

describe('ThaiDateInput popup calendar', () => {
  test('opens on the model month with a Thai month name, BE year and Sunday-first Thai weekdays', async () => {
    const host = mountHost({ initial: '2026-12-17' })

    await openPopup(host)

    expect(toggleButton(host).attributes('aria-expanded')).toBe('true')
    expect(popup()?.textContent).toContain('ธันวาคม 2569')
    const headers = Array.from(popup()?.querySelectorAll('th') ?? [])
    expect(headers[0]?.getAttribute('abbr')).toBe('อาทิตย์')
    expect(headers[6]?.getAttribute('abbr')).toBe('เสาร์')
    expect(cell('17 ธันวาคม 2569').getAttribute('aria-selected')).toBe('true')
    expect(focusedLabel()).toBe('17 ธันวาคม 2569')
  })

  test('with no value it opens on today, marked as the current date', async () => {
    vi.useFakeTimers({ toFake: ['Date'] })
    vi.setSystemTime(new Date(2026, 11, 17, 9, 0, 0))
    const host = mountHost()

    await openPopup(host)

    expect(focusedLabel()).toBe('17 ธันวาคม 2569')
    expect(cell('17 ธันวาคม 2569').getAttribute('aria-current')).toBe('date')
  })

  test('clicking a day sets the ISO date, fills the text and closes the popup', async () => {
    const host = mountHost({ initial: '2026-12-17' })
    await openPopup(host)

    cell('20 ธันวาคม 2569').click()
    await nextTick()
    await nextTick()

    expect(model(host)).toBe('2026-12-20')
    expect(textInput(host).element.value).toBe('20/12/2569')
    await vi.waitFor(() => expect(popup()).toBeNull())
  })

  test('arrow keys, Home/End and PageUp/PageDown move the focused day', async () => {
    const host = mountHost({ initial: '2026-12-17' })
    await openPopup(host)

    await press('ArrowRight')
    expect(focusedLabel()).toBe('18 ธันวาคม 2569')
    await press('ArrowLeft')
    await press('ArrowLeft')
    expect(focusedLabel()).toBe('16 ธันวาคม 2569')
    await press('ArrowDown')
    expect(focusedLabel()).toBe('23 ธันวาคม 2569')
    await press('ArrowUp')
    expect(focusedLabel()).toBe('16 ธันวาคม 2569')
    await press('Home')
    expect(focusedLabel()).toBe('13 ธันวาคม 2569')
    await press('End')
    expect(focusedLabel()).toBe('19 ธันวาคม 2569')
    await press('PageDown')
    expect(focusedLabel()).toBe('19 มกราคม 2570')
    expect(popup()?.textContent).toContain('มกราคม 2570')
    await press('PageUp', { shiftKey: true })
    expect(focusedLabel()).toBe('19 มกราคม 2569')
    expect(model(host)).toBe('2026-12-17')
  })

  test('Enter and Space select the focused day and return focus to the calendar button', async () => {
    const host = mountHost({ initial: '2026-12-17' })
    await openPopup(host)

    await press('ArrowRight')
    await press('Enter')

    expect(model(host)).toBe('2026-12-18')
    await vi.waitFor(() => expect(popup()).toBeNull())
    expect(document.activeElement).toBe(toggleButton(host).element)

    await openPopup(host)
    await press('ArrowRight')
    await press(' ')

    expect(model(host)).toBe('2026-12-19')
  })

  test('Escape closes without changing the value, returns focus to the button and does not reach an outer dialog', async () => {
    const outerEscape = vi.fn()
    const outerDialog = (event: KeyboardEvent): void => {
      if (event.key === 'Escape') outerEscape()
    }
    const host = mountHost({ initial: '2026-12-17' })
    document.addEventListener('keydown', outerDialog)
    await openPopup(host)

    await press('ArrowRight')
    await press('Escape')
    document.removeEventListener('keydown', outerDialog)

    await vi.waitFor(() => expect(popup()).toBeNull())
    expect(model(host)).toBe('2026-12-17')
    expect(document.activeElement).toBe(toggleButton(host).element)
    expect(toggleButton(host).attributes('aria-expanded')).toBe('false')
    expect(outerEscape).not.toHaveBeenCalled()
  })

  test('the month buttons change the shown month', async () => {
    const host = mountHost({ initial: '2026-12-17' })
    await openPopup(host)

    popup()?.querySelector<HTMLButtonElement>('button[aria-label="เดือนถัดไป"]')?.click()
    await nextTick()
    expect(popup()?.textContent).toContain('มกราคม 2570')

    popup()?.querySelector<HTMLButtonElement>('button[aria-label="ปีก่อนหน้า"]')?.click()
    await nextTick()
    expect(popup()?.textContent).toContain('มกราคม 2569')
  })
})

describe('ThaiDateInput min and max', () => {
  test('days outside min/max are disabled and cannot be picked by click or keyboard', async () => {
    const host = mountHost({ initial: '2026-12-15', min: '2026-12-10', max: '2026-12-20' })
    await openPopup(host)

    expect(cell('9 ธันวาคม 2569').getAttribute('aria-disabled')).toBe('true')
    expect(cell('21 ธันวาคม 2569').getAttribute('aria-disabled')).toBe('true')
    expect(cell('10 ธันวาคม 2569').getAttribute('aria-disabled')).toBeNull()

    cell('9 ธันวาคม 2569').click()
    await nextTick()
    expect(model(host)).toBe('2026-12-15')

    await press('ArrowDown')
    expect(focusedLabel()).toBe('22 ธันวาคม 2569')
    await press('Enter')
    expect(model(host)).toBe('2026-12-15')
    expect(toggleButton(host).attributes('aria-expanded')).toBe('true')
  })

  test('the calendar rejects the same out-of-range years as the text field', async () => {
    const host = mountHost({ initial: '1856-01-01' })
    await openPopup(host)
    await press('ArrowLeft')

    expect(cell('31 ธันวาคม 2398').getAttribute('aria-disabled')).toBe('true')
    await press('Enter')
    expect(model(host)).toBe('1856-01-01')
    expect(toggleButton(host).attributes('aria-expanded')).toBe('true')
  })

  test('typing a date outside min/max shows a message and keeps the value', async () => {
    const host = mountHost({ initial: '2026-12-15', min: '2026-12-10', max: '2026-12-20' })

    await textInput(host).setValue('25/12/2569')
    await textInput(host).trigger('blur')

    expect(model(host)).toBe('2026-12-15')
    expect(host.text()).toContain('10/12/2569')
  })
})
