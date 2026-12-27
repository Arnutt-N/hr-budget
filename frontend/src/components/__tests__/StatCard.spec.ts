// @vitest-environment happy-dom
import { describe, it, expect } from 'vitest'
import { mount } from '@vue/test-utils'
import fs from 'node:fs'
import path from 'node:path'
import { fileURLToPath } from 'node:url'
import { Landmark } from '@lucide/vue'
import StatCard from '../StatCard.vue'

describe('StatCard', () => {
  it('renders value in the default sky accent color and subtitle in muted text', () => {
    const wrapper = mount(StatCard, {
      props: {
        label: 'คงเหลือ',
        value: '1,000.00',
        sub: 'ปกติ',
      },
    })

    const [labelEl, valueEl, subEl] = wrapper.findAll('p')
    expect(labelEl.attributes('title')).toBeUndefined()
    expect(valueEl.attributes('title')).toBeUndefined()
    expect(subEl.attributes('title')).toBeUndefined()
    expect(valueEl.classes()).toContain('text-sky-400')
    expect(valueEl.classes()).not.toContain('text-white')
    expect(valueEl.classes()).not.toContain('text-red-400')
    expect(valueEl.classes()).toContain('whitespace-nowrap')
    expect(valueEl.classes()).toContain('truncate')
    expect(wrapper.classes()).toContain('stat-card-container')
    // happy-dom drops cqw lengths from rendered styles, so pin the clamp on the component source instead.
    const here = path.dirname(fileURLToPath(import.meta.url))
    const statCardSource = fs.readFileSync(path.join(here, '../StatCard.vue'), 'utf8')
    expect(statCardSource).toMatch(/92 \/ \(Math\.max\(props\.value\.length, 1\) \* 0\.64\)/)
    expect(statCardSource).toMatch(/clamp\(0\.75rem, .*cqw, 1\.75rem\)/)
    const styleSource = fs.readFileSync(path.join(here, '../../style.css'), 'utf8')
    expect(styleSource).toMatch(/\.stat-card-container \{[^}]*container-type: inline-size/)
    expect(subEl.classes()).toContain('text-dark-muted')
  })

  it('renders value and subtitle in red when danger is true', () => {
    const wrapper = mount(StatCard, {
      props: {
        label: 'คงเหลือ',
        value: '-15,818,004.94',
        sub: 'คงเหลือติดลบ (เกินวงเงินที่ได้รับ)',
        accent: 'rose',
        danger: true,
      },
    })

    const valueEl = wrapper.findAll('p')[1]
    const subEl = wrapper.findAll('p')[2]
    expect(valueEl.classes()).toContain('text-red-400')
    expect(valueEl.classes()).not.toContain('text-white')
    expect(subEl.classes()).toContain('text-red-300')
  })

  it('renders value in emerald when accent is emerald', () => {
    const wrapper = mount(StatCard, {
      props: {
        label: 'เบิกจ่ายแล้ว',
        value: '2,000.00',
        accent: 'emerald',
      },
    })

    const valueEl = wrapper.findAll('p')[1]
    expect(valueEl.classes()).toContain('text-emerald-400')
    expect(valueEl.classes()).not.toContain('text-sky-400')
  })

  it('renders value in white when hero is true, keeping the accent chip color', () => {
    const wrapper = mount(StatCard, {
      props: {
        label: 'งบประมาณทั้งหมด',
        value: '12,345,678.00',
        accent: 'sky',
        hero: true,
        icon: Landmark,
      },
    })

    const valueEl = wrapper.findAll('p')[1]
    expect(valueEl.classes()).toContain('text-white')
    expect(valueEl.classes()).not.toContain('text-sky-400')
    expect(valueEl.classes()).not.toContain('text-red-400')
    const chipEl = wrapper.find('span')
    expect(chipEl.classes()).toContain('bg-sky-500/15')
    expect(chipEl.classes()).toContain('text-sky-400')
  })

  it('renders value in red when both danger and hero are true', () => {
    const wrapper = mount(StatCard, {
      props: {
        label: 'คงเหลือ',
        value: '-1,000.00',
        accent: 'sky',
        hero: true,
        danger: true,
      },
    })

    const valueEl = wrapper.findAll('p')[1]
    expect(valueEl.classes()).toContain('text-red-400')
    expect(valueEl.classes()).not.toContain('text-white')
  })

  it('renders value in cyan when accent is cyan', () => {
    const wrapper = mount(StatCard, {
      props: {
        label: 'รายจ่ายประจำ vs รายจ่ายลงทุน',
        value: '฿1,000.00 (50%)',
        accent: 'cyan',
      },
    })

    const valueEl = wrapper.findAll('p')[1]
    expect(valueEl.classes()).toContain('text-cyan-400')
    expect(valueEl.classes()).not.toContain('text-sky-400')
  })

  it('opens its details for the mouse and the keyboard, and closes them with Escape', async () => {
    const wrapper = mount(StatCard, {
      props: { label: 'งบสุทธิ', value: '1,000.00' },
      slots: { details: 'ที่มาของยอด' },
    })
    const isOpen = () => wrapper.find('[role="tooltip"]').exists()
    const button = wrapper.get('button')
    expect(isOpen()).toBe(false)

    await wrapper.trigger('mouseenter')
    expect(wrapper.get('[role="tooltip"]').text()).toBe('ที่มาของยอด')
    await wrapper.trigger('mouseleave')
    expect(isOpen()).toBe(false)

    await button.trigger('focus')
    expect(button.attributes('aria-describedby')).toBe(wrapper.get('[role="tooltip"]').attributes('id'))
    window.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }))
    await wrapper.vm.$nextTick()
    expect(isOpen()).toBe(false)
    wrapper.unmount()
  })

  it('puts the details button on the line under the value', () => {
    const wrapper = mount(StatCard, {
      props: { label: 'งบสุทธิ', value: '1,000.00', icon: Landmark },
      slots: { details: 'ที่มาของยอด' },
    })
    const button = wrapper.get('button')
    expect(button.text()).toBe('รายละเอียด')
    expect(button.find('svg').exists()).toBe(true)
    expect(button.attributes('aria-label')).toBe('รายละเอียดงบสุทธิ')
    expect(button.element.previousElementSibling?.textContent).toBe('1,000.00')
    expect(button.classes()).toEqual(expect.arrayContaining(['justify-between', 'text-xs', 'text-dark-muted']))
  })

  it('shows a share of the whole as a bar that stops at its end and turns red past it', () => {
    const progress = (part: number, whole: number) =>
      mount(StatCard, {
        props: { label: 'ใช้ไปแล้ว', value: '1.00', accent: 'emerald', progress: { label: 'อัตราการใช้จ่าย', part, whole } },
      }).get('[data-test="progress"]')
    const width = (part: number, whole: number) =>
      progress(part, whole).get('[data-test="progress-fill"]').attributes('style')

    expect(progress(40, 100).text()).toBe('อัตราการใช้จ่าย 40.00%')
    expect(progress(40, 100).classes()).toContain('text-emerald-400')
    expect(width(40, 100)).toContain('width: 40%')
    expect(progress(120, 100).classes()).toContain('text-red-400')
    expect(width(120, 100)).toContain('width: 100%')
    expect(width(40, 0)).toContain('width: 0%')
  })

  it('ends the bar with the details button instead of adding a third line', async () => {
    const wrapper = mount(StatCard, {
      props: { label: 'ใช้ไปแล้ว', value: '1.00', progress: { label: 'อัตราการใช้จ่าย', part: 40, whole: 100 } },
      slots: { details: 'ที่มาของยอด' },
    })
    expect(wrapper.findAll('button')).toHaveLength(1)
    const button = wrapper.get('[data-test="progress"] > button:last-child')
    expect(button.text()).toBe('')
    expect(button.attributes('aria-label')).toBe('รายละเอียดใช้ไปแล้ว')
    await button.trigger('focus')
    expect(wrapper.get('[role="tooltip"]').text()).toBe('ที่มาของยอด')
  })

  it('has nothing to open without details', async () => {
    const wrapper = mount(StatCard, { props: { label: 'คงเหลือ', value: '1,000.00' } })
    await wrapper.trigger('mouseenter')
    expect(wrapper.find('[role="tooltip"]').exists()).toBe(false)
    expect(wrapper.find('button').exists()).toBe(false)
  })
})
