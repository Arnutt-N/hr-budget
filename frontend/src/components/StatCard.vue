<script setup lang="ts">
import { computed, ref, useId, useSlots } from 'vue'
import type { Component } from 'vue'
import { Info } from '@lucide/vue'
import vTooltip from 'primevue/tooltip'
import { useEscapeClose } from '@/composables/useEscapeClose'

type Accent = 'sky' | 'emerald' | 'amber' | 'violet' | 'rose' | 'cyan'

interface Props {
  label: string
  value: string
  accent?: Accent
  sub?: string
  icon?: Component
  danger?: boolean
  // Baseline/hero card (the first card on each page): value stays neutral white, chip keeps `accent`.
  hero?: boolean
  // Repeat the texts of the card in a tooltip, for when they are cut off.
  tooltips?: boolean
}

const props = withDefaults(defineProps<Props>(), { accent: 'sky', danger: false, hero: false, tooltips: true })

// The `details` slot opens over the page while the card is pointed at or its info button has focus.
const slots = useSlots()
const detailsId = useId()
const detailsOpen = ref(false)
function toggleDetails(open: boolean): void {
  detailsOpen.value = open && !!slots.details
}
useEscapeClose(detailsOpen, () => toggleDetails(false))
const hasTooltips = computed(() => props.tooltips && !slots.details)

const ACCENTS: Record<Accent, string> = {
  sky: 'bg-sky-500/15 text-sky-400',
  emerald: 'bg-emerald-500/15 text-emerald-400',
  amber: 'bg-amber-500/15 text-amber-400',
  violet: 'bg-violet-500/15 text-violet-400',
  rose: 'bg-rose-500/15 text-rose-400',
  cyan: 'bg-cyan-500/15 text-cyan-400',
}

const VALUE_COLORS: Record<Accent, string> = {
  sky: 'text-sky-400',
  emerald: 'text-emerald-400',
  amber: 'text-amber-400',
  violet: 'text-violet-400',
  rose: 'text-rose-400',
  cyan: 'text-cyan-400',
}

// cqw sizes the value against the card container, so long values shrink with the card instead of overflowing it.
const valueFontSize = computed(() => {
  const coef = Math.round(Math.min(11, 92 / (Math.max(props.value.length, 1) * 0.64)) * 100) / 100
  return `clamp(0.75rem, ${coef}cqw, 1.75rem)`
})
</script>

<template>
  <div
    class="stat-card-container relative flex h-full flex-col rounded-xl border border-dark-border bg-dark-card p-4 shadow-sm transition hover:border-slate-600 hover:shadow-md sm:p-5"
    :class="{ 'z-30': detailsOpen }"
    @mouseenter="toggleDetails(true)"
    @mouseleave="toggleDetails(false)"
  >
    <div class="flex items-center gap-3">
      <p v-tooltip.top="{ value: label, showDelay: 150, disabled: !hasTooltips }" :tabindex="hasTooltips ? 0 : undefined" :aria-label="label" class="min-w-0 flex-1 truncate rounded-sm text-sm text-dark-muted outline-none focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-400">{{ label }}</p>
      <button
        v-if="$slots.details"
        type="button"
        class="-m-1 shrink-0 rounded p-1 text-dark-muted hover:text-white focus-visible:outline-2 focus-visible:outline-primary-400"
        :aria-label="`ดูที่มาของ${label}`"
        :aria-describedby="detailsOpen ? detailsId : undefined"
        @focus="toggleDetails(true)"
        @blur="toggleDetails(false)"
        @click="toggleDetails(true)"
      >
        <Info aria-hidden="true" class="h-4 w-4" />
      </button>
      <span
        v-if="icon"
        class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg"
        :class="ACCENTS[accent]"
      >
        <component :is="icon" class="h-5 w-5" />
      </span>
    </div>
    <p v-tooltip.top="{ value: value, showDelay: 150, disabled: !hasTooltips }" :tabindex="hasTooltips ? 0 : undefined" :aria-label="value" class="mt-3 w-full max-w-full truncate whitespace-nowrap rounded-sm text-xl font-bold tabular-nums leading-tight outline-none focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-400" :class="danger ? 'text-red-400' : hero ? 'text-white' : VALUE_COLORS[accent]" :style="{ fontSize: valueFontSize }">{{ value }}</p>
    <p v-if="sub" v-tooltip.top="{ value: sub, showDelay: 150, disabled: !hasTooltips }" :tabindex="hasTooltips ? 0 : undefined" :aria-label="sub" class="mt-1.5 truncate rounded-sm text-xs outline-none focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-400" :class="danger ? 'text-red-300' : 'text-dark-muted'">{{ sub }}</p>
    <div
      v-if="detailsOpen"
      class="absolute inset-x-0 top-full pt-2 sm:left-auto sm:w-96 xl:left-0 xl:right-auto"
    >
      <div :id="detailsId" role="tooltip" class="rounded-xl border border-slate-600 bg-dark-bg p-4 text-sm shadow-2xl">
        <slot name="details" />
      </div>
    </div>
  </div>
</template>
