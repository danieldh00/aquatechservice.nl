<script setup lang="ts">
import FormError from './FormError.vue'

/** A label with its input, or with the field in the slot. */
defineProps<{
  name: string
  label: string
  type?: string
  required?: boolean
  error?: string
}>()
</script>

<template>
  <div class="item">
    <label :for="name">{{ label }}</label>
    <slot><input :type="type ?? 'text'" :name="name" value="" :required="required" /></slot>
    <FormError v-if="error" :text="error" />
  </div>
</template>
