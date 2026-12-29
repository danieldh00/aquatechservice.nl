<script setup lang="ts">
/** A check box with its text, as in the old screen. */
defineProps<{ label: string; modelValue: boolean }>()

const emit = defineEmits<{ 'update:modelValue': [value: boolean] }>()

function update(event: Event): void {
  emit('update:modelValue', (event.target as HTMLInputElement).checked)
}
</script>

<template>
  <label class="sc-check">
    <input type="checkbox" :checked="modelValue" @change="update" />
    {{ label }}
  </label>
</template>
