import { defineComponent, h, type PropType } from 'vue'

/** Renders in place so specs can query the form without teleport handling. */
export const DialogStub = defineComponent({
  props: { visible: { type: Boolean, default: false }, header: { type: String, default: '' } },
  setup(props, { slots }) {
    return () => (props.visible ? h('div', { role: 'dialog' }, [h('h2', props.header), slots.default?.()]) : null)
  },
})

type Option = Record<string, unknown>

/** PrimeVue Select as a native <select>, so specs can read options and pick one. */
export const SelectStub = defineComponent({
  props: {
    modelValue: { type: [String, Number], default: null },
    options: { type: Array as PropType<Option[]>, default: () => [] },
    labelId: { type: String, default: undefined },
    optionLabel: { type: String, default: 'label' },
    optionValue: { type: String, default: 'value' },
    optionGroupChildren: { type: String, default: undefined },
  },
  emits: ['update:modelValue'],
  setup(props, { emit }) {
    const flat = (): Option[] => {
      const children = props.optionGroupChildren
      return children ? props.options.flatMap((group) => group[children] as Option[]) : props.options
    }
    function onChange(event: Event): void {
      const picked = (event.target as HTMLSelectElement).value
      emit('update:modelValue', flat().find((option) => String(option[props.optionValue]) === picked)?.[props.optionValue] ?? null)
    }
    return () =>
      h(
        'select',
        { id: props.labelId, value: String(props.modelValue ?? ''), onChange },
        flat().map((option) => h('option', { value: String(option[props.optionValue]) }, String(option[props.optionLabel]))),
      )
  },
})
