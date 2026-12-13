<script setup lang="ts">
import ConfirmDialog from 'primevue/confirmdialog'
import { AlertTriangle, Info } from '@lucide/vue'

// One fixed width for every confirm box (it used to follow the message length).
const BOX_WIDTH = '28rem'
const BOX_BREAKPOINTS = { '575px': '90vw' }

// PrimeVue gives the icon slot only its own class, never the per-call `icon`
// option, so the icon is chosen per instance: a `group` routes each box here.
withDefaults(defineProps<{ group?: string; icon?: 'warning' | 'info' }>(), { icon: 'warning' })
</script>

<template>
  <ConfirmDialog :group="group" :style="{ width: BOX_WIDTH }" :breakpoints="BOX_BREAKPOINTS">
    <template #icon>
      <Info v-if="icon === 'info'" aria-hidden="true" class="h-6 w-6 text-primary-400" />
      <AlertTriangle v-else aria-hidden="true" class="h-6 w-6 text-amber-400" />
    </template>
  </ConfirmDialog>
</template>
