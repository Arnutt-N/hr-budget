<script setup lang="ts">
import Button from 'primevue/button'

// The edit and delete buttons of a table row. Extra row buttons go in `before`.
withDefaults(defineProps<{ showEdit?: boolean; showDelete?: boolean }>(), {
  showEdit: true,
  showDelete: true,
})
defineEmits<{ edit: []; delete: [] }>()
</script>

<template>
  <div class="flex justify-end gap-1">
    <slot name="before" />
    <Button v-if="showEdit" label="แก้ไข" size="small" text @click="$emit('edit')" />
    <Button v-if="showDelete" label="ลบ" size="small" text severity="danger" @click="$emit('delete')" />
  </div>
</template>
