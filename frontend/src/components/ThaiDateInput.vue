<script setup lang="ts">
import { computed, nextTick, ref, useId, watch } from 'vue'
import { CalendarDays, ChevronLeft, ChevronRight, ChevronsLeft, ChevronsRight } from '@lucide/vue'
import Button from 'primevue/button'
import InputText from 'primevue/inputtext'
import Popover from 'primevue/popover'
import {
  THAI_WEEKDAYS,
  calendarMonth,
  formatThaiDateInput,
  formatThaiDateLong,
  isIsoDate,
  isWithinBounds,
  parseThaiDateInput,
  shiftIsoDate,
  todayIsoDate,
  weekdayOf,
  type CalendarUnit,
} from '@/lib/date'

/**
 * Buddhist-era date field: type "dd/mm/BBBB" or pick a day from the popup
 * calendar (WAI-ARIA APG date picker dialog). v-model stays an ISO
 * `YYYY-MM-DD` (CE) string, and '' once the user clears the field.
 */
const props = withDefaults(
  defineProps<{
    modelValue?: string | null
    /** Id of the text input, so `<label for>` targets it. */
    inputId?: string
    placeholder?: string
    /** Inclusive ISO limits. */
    min?: string
    max?: string
    disabled?: boolean
    invalid?: boolean
    ariaDescribedby?: string
  }>(),
  {
    modelValue: '',
    inputId: undefined,
    placeholder: 'วว/ดด/ปปปป',
    min: undefined,
    max: undefined,
    disabled: false,
    invalid: false,
    ariaDescribedby: undefined,
  },
)
const emit = defineEmits<{ 'update:modelValue': [value: string] }>()

const uid = useId()
const fieldId = computed(() => props.inputId ?? `${uid}-input`)
const issueId = `${uid}-issue`
const headingId = `${uid}-heading`
const dialogId = `${uid}-calendar`

const bounds = computed(() => ({ min: props.min, max: props.max }))
const draft = ref(formatThaiDateInput(props.modelValue))
const issue = ref<string | null>(null)

watch(
  () => props.modelValue,
  (value) => {
    draft.value = formatThaiDateInput(value)
    issue.value = null
  },
)

const describedBy = computed(
  () => [props.ariaDescribedby, issue.value ? issueId : undefined].filter(Boolean).join(' ') || undefined,
)

function setValue(iso: string): void {
  issue.value = null
  draft.value = formatThaiDateInput(iso)
  emit('update:modelValue', iso)
}

/** False when the typed text is not a date; the model keeps its last valid value. */
function commitDraft(): boolean {
  if (draft.value === formatThaiDateInput(props.modelValue)) {
    issue.value = null
    return true
  }
  const result = parseThaiDateInput(draft.value, bounds.value)
  if (result.kind === 'invalid') {
    issue.value = result.message
    return false
  }
  setValue(result.kind === 'valid' ? result.iso : '')
  return true
}

defineExpose({ commitDraft })

function onInputEnter(event: KeyboardEvent): void {
  // Do not let the enclosing form submit a stale value.
  if (!commitDraft()) event.preventDefault()
}

const popover = ref<{ show(event: Event, target?: HTMLElement): void; hide(): void } | null>(null)
const toggleButton = ref<{ $el: HTMLElement } | null>(null)
const anchor = ref<HTMLElement | null>(null)
const grid = ref<HTMLElement | null>(null)

const open = ref(false)
const today = ref(todayIsoDate())
/** The focused day; the shown month is always the month of this day. */
const activeIso = ref(today.value)
const month = computed(() => calendarMonth(activeIso.value))
const selectedIso = computed(() => (isIsoDate(props.modelValue) ? props.modelValue : null))

function isSelectable(iso: string): boolean {
  return isWithinBounds(iso, bounds.value)
}

function dayTone(iso: string): string {
  if (!isSelectable(iso)) return 'cursor-not-allowed text-slate-600'
  if (iso === selectedIso.value) return 'cursor-pointer bg-primary-600 font-semibold text-white hover:bg-primary-700'
  if (iso === today.value) return 'cursor-pointer font-semibold text-primary-400 ring-1 ring-inset ring-primary-400/60 hover:bg-dark-border'
  return 'cursor-pointer text-dark-text hover:bg-dark-border'
}

function focusActiveDay(): void {
  grid.value?.querySelector<HTMLElement>(`[data-date="${activeIso.value}"]`)?.focus()
}

async function moveTo(iso: string, focusDay: boolean): Promise<void> {
  activeIso.value = iso
  if (!focusDay) return
  await nextTick()
  focusActiveDay()
}

function step(amount: number, unit: CalendarUnit): void {
  void moveTo(shiftIsoDate(activeIso.value, amount, unit), false)
}

function openCalendar(event: Event): void {
  today.value = todayIsoDate()
  activeIso.value = selectedIso.value ?? today.value
  open.value = true
  popover.value?.show(event, anchor.value ?? undefined)
  void nextTick(focusActiveDay)
}

function closeCalendar(): void {
  popover.value?.hide()
  open.value = false
  toggleButton.value?.$el.focus()
}

function toggleCalendar(event: Event): void {
  if (open.value) closeCalendar()
  else openCalendar(event)
}

function select(iso: string): void {
  if (!isSelectable(iso)) return
  setValue(iso)
  closeCalendar()
}

const GRID_MOVES: Record<string, (iso: string, shiftKey: boolean) => string> = {
  ArrowLeft: (iso) => shiftIsoDate(iso, -1, 'day'),
  ArrowRight: (iso) => shiftIsoDate(iso, 1, 'day'),
  ArrowUp: (iso) => shiftIsoDate(iso, -7, 'day'),
  ArrowDown: (iso) => shiftIsoDate(iso, 7, 'day'),
  Home: (iso) => shiftIsoDate(iso, -weekdayOf(iso), 'day'),
  End: (iso) => shiftIsoDate(iso, 6 - weekdayOf(iso), 'day'),
  PageUp: (iso, shiftKey) => shiftIsoDate(iso, -1, shiftKey ? 'year' : 'month'),
  PageDown: (iso, shiftKey) => shiftIsoDate(iso, 1, shiftKey ? 'year' : 'month'),
}

function onGridKeydown(event: KeyboardEvent): void {
  if (event.key === 'Enter' || event.key === ' ') {
    event.preventDefault()
    select(activeIso.value)
    return
  }
  const move = GRID_MOVES[event.key]
  if (!move) return
  event.preventDefault()
  void moveTo(move(activeIso.value, event.shiftKey), true)
}

function onPopupKeydown(event: KeyboardEvent): void {
  if (event.key !== 'Escape') return
  event.preventDefault()
  // An enclosing PrimeVue Dialog closes on a document-level Escape.
  event.stopPropagation()
  closeCalendar()
}
</script>

<template>
  <div class="flex w-full flex-col gap-1">
    <div ref="anchor" class="flex w-full items-stretch gap-2">
      <InputText
        :id="fieldId"
        v-model="draft"
        :placeholder="placeholder"
        :disabled="disabled"
        :invalid="invalid || issue !== null"
        :aria-describedby="describedBy"
        autocomplete="off"
        class="min-w-0 flex-1"
        @blur="commitDraft"
        @keydown.enter="onInputEnter"
      />
      <Button
        ref="toggleButton"
        type="button"
        severity="secondary"
        outlined
        :disabled="disabled"
        aria-label="เลือกจากปฏิทิน"
        aria-haspopup="dialog"
        :aria-expanded="open"
        :aria-controls="open ? dialogId : undefined"
        @click="toggleCalendar"
      >
        <template #icon><CalendarDays aria-hidden="true" class="h-4 w-4 shrink-0" /></template>
      </Button>
    </div>
    <small v-if="issue" :id="issueId" class="text-red-400" role="alert">{{ issue }}</small>

    <Popover :id="dialogId" ref="popover" :close-on-escape="false" aria-label="เลือกวันที่" @hide="open = false">
      <div class="w-72 space-y-2" @keydown="onPopupKeydown">
        <div class="flex items-center gap-1">
          <Button type="button" text rounded size="small" severity="secondary" aria-label="ปีก่อนหน้า" @click="step(-1, 'year')">
            <template #icon><ChevronsLeft aria-hidden="true" class="h-4 w-4" /></template>
          </Button>
          <Button type="button" text rounded size="small" severity="secondary" aria-label="เดือนก่อนหน้า" @click="step(-1, 'month')">
            <template #icon><ChevronLeft aria-hidden="true" class="h-4 w-4" /></template>
          </Button>
          <h2 :id="headingId" class="flex-1 text-center text-sm font-semibold text-dark-text" aria-live="polite">
            {{ month.title }}
          </h2>
          <Button type="button" text rounded size="small" severity="secondary" aria-label="เดือนถัดไป" @click="step(1, 'month')">
            <template #icon><ChevronRight aria-hidden="true" class="h-4 w-4" /></template>
          </Button>
          <Button type="button" text rounded size="small" severity="secondary" aria-label="ปีถัดไป" @click="step(1, 'year')">
            <template #icon><ChevronsRight aria-hidden="true" class="h-4 w-4" /></template>
          </Button>
        </div>

        <table ref="grid" role="grid" :aria-labelledby="headingId" class="w-full border-collapse text-center text-sm" @keydown="onGridKeydown">
          <thead>
            <tr>
              <th
                v-for="weekday in THAI_WEEKDAYS"
                :key="weekday.long"
                scope="col"
                :abbr="weekday.long"
                class="py-1 text-xs font-medium text-dark-muted"
              >
                {{ weekday.short }}
              </th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="(week, row) in month.weeks" :key="row">
              <template v-for="(iso, col) in week" :key="iso ?? `pad-${row}-${col}`">
                <td
                  v-if="iso"
                  :data-date="iso"
                  :tabindex="iso === activeIso ? 0 : -1"
                  :aria-label="formatThaiDateLong(iso)"
                  :aria-selected="iso === selectedIso ? 'true' : undefined"
                  :aria-current="iso === today ? 'date' : undefined"
                  :aria-disabled="isSelectable(iso) ? undefined : 'true'"
                  :class="['h-9 w-9 rounded-md outline-none focus:ring-2 focus:ring-primary-400', dayTone(iso)]"
                  @click="select(iso)"
                >
                  {{ Number(iso.slice(8)) }}
                </td>
                <td v-else />
              </template>
            </tr>
          </tbody>
        </table>
      </div>
    </Popover>
  </div>
</template>
