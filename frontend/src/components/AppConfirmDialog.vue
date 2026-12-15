<script setup lang="ts">
import { useId } from 'vue'
import ConfirmDialog from 'primevue/confirmdialog'
import Button from 'primevue/button'
import { AlertTriangle, Info } from '@lucide/vue'

const BOX_WIDTH = '28rem'
const BOX_BREAKPOINTS = { '575px': '90vw' }
const titleId = useId()
const descId = useId()

withDefaults(defineProps<{ group?: string; icon?: 'warning' | 'info' }>(), { icon: 'warning' })
</script>

<template>
  <ConfirmDialog
    :group="group"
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
          <span
            class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl ring-1"
            :class="icon === 'info' ? 'bg-sky-500/15 ring-sky-500/25' : 'bg-red-500/15 ring-red-500/25'"
          >
            <Info v-if="icon === 'info'" aria-hidden="true" class="h-5 w-5 text-sky-400" />
            <AlertTriangle v-else aria-hidden="true" class="h-5 w-5 text-red-400" />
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
            :label="message.rejectLabel || 'ยกเลิก'"
            :autofocus="message.defaultFocus === 'reject'"
            @click="rejectCallback"
          />
          <Button
            :severity="icon === 'info' ? 'primary' : 'danger'"
            :label="message.acceptLabel || 'ยืนยัน'"
            :autofocus="message?.defaultFocus !== 'reject'"
            @click="acceptCallback"
          />
        </div>
      </div>
    </template>
  </ConfirmDialog>
</template>
