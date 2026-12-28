<script setup lang="ts">
/** A label with its input, or with the field in the slot. */
const { type = 'text' } = defineProps<{
  name: string
  label: string
  type?: string
  required?: boolean
}>()
</script>

<template>
  <div class="item">
    <label :for="name">{{ label }}</label>
    <slot><input :type="type" :name="name" value="" :required="required" /></slot>
  </div>
</template>
