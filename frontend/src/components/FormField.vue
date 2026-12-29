<script setup lang="ts">
import FormError from './FormError.vue'

/**
 * A label with its input, or with the field in the slot. The input has no `value`: with one, Vue empties what a visitor typed
 * before it took over the page.
 */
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
    <slot><input :type="type ?? 'text'" :name="name" :required="required" /></slot>
    <FormError v-if="error" :text="error" />
  </div>
</template>
