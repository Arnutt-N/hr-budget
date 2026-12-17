<script setup lang="ts">
import { useId } from 'vue'
import ConfirmDialog from 'primevue/confirmdialog'
import Button from 'primevue/button'
import type { ConfirmationOptions } from 'primevue/confirmationoptions'
import { AlertTriangle, Info } from '@lucide/vue'
import type { AppConfirmation, ConfirmTone } from '@/composables/useAppConfirm'

const BOX_WIDTH = '28rem'
const BOX_BREAKPOINTS = { '575px': '90vw' }
const TONE_STYLES = {
  danger: { badge: 'bg-red-500/15 ring-red-500/25', icon: AlertTriangle, iconColor: 'text-red-400', severity: 'danger', focus: 'reject' },
  primary: { badge: 'bg-sky-500/15 ring-sky-500/25', icon: Info, iconColor: 'text-sky-400', severity: 'primary', focus: 'accept' },
} as const satisfies Record<ConfirmTone, object>
const titleId = useId()
const descId = useId()

function toneStyle(message: ConfirmationOptions) {
  return TONE_STYLES[(message as AppConfirmation).tone]
}
</script>

<template>
  <ConfirmDialog
    :style="{ width: BOX_WIDTH }"
    :breakpoints="BOX_BREAKPOINTS"
    :pt="{
      root: { class: '!border-0 !bg-transparent !shadow-none !p-0', 'aria-labelledby': titleId, 'aria-describedby': descId },
      mask: { class: 'backdrop-blur-sm !bg-slate-950/70' },
    }"
  >
    <template #container="{ message, acceptCallback, rejectCallback }">
      <div class="overflow-hidden rounded-2xl border border-slate-700/80 bg-slate-900 text-slate-100 shadow-2xl shadow-black/60">
        <div class="flex items-start gap-4 p-6">
          <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl ring-1" :class="toneStyle(message).badge">
            <component :is="toneStyle(message).icon" aria-hidden="true" class="h-5 w-5" :class="toneStyle(message).iconColor" />
          </span>
          <div class="min-w-0 flex-1">
            <h2 :id="titleId" class="text-base font-semibold leading-6 text-white">{{ message.header }}</h2>
            <p :id="descId" class="mt-1.5 text-sm leading-relaxed text-slate-300">{{ message.message }}</p>
          </div>
        </div>
        <div class="flex items-center justify-end gap-2.5 border-t border-slate-800 bg-slate-950/50 px-6 py-4">
          <Button
            severity="secondary"
            outlined
            :label="message.rejectLabel"
            :autofocus="toneStyle(message).focus === 'reject'"
            @click="rejectCallback"
          />
          <Button
            :severity="toneStyle(message).severity"
            :label="message.acceptLabel"
            :autofocus="toneStyle(message).focus === 'accept'"
            @click="acceptCallback"
          />
        </div>
      </div>
    </template>
  </ConfirmDialog>
</template>
