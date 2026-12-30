<script setup lang="ts">
import { computed } from 'vue'
import FormError from './FormError.vue'

/**
 * A label with its input, or with the field in the slot, which puts `field` on it. The input has no `value`: with one, Vue
 * empties what a visitor typed before it took over the page.
 */
const props = defineProps<{
  name: string
  label: string
  type?: string
  required?: boolean
  /** What the browser may fill in by itself. */
  autocomplete?: string
  error?: string
}>()

/** Links the field to its label and to what is wrong with it, also for a screen reader. A page has one form. */
const field = computed(() => ({
  id: props.name,
  name: props.name,
  required: props.required,
  autocomplete: props.autocomplete,
  'aria-invalid': props.error ? true : undefined,
  'aria-describedby': props.error ? `${props.name}_error` : undefined,
}))
</script>

<template>
  <div class="item">
    <label :for="name">{{ label }}</label>
    <slot :field="field"><input :type="type ?? 'text'" v-bind="field" /></slot>
    <FormError v-if="error" :id="`${name}_error`" :text="error" />
  </div>
</template>
