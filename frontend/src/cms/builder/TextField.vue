<script setup lang="ts">
/** A labelled text field or text box of the content editor, with an optional hint under it. */
withDefaults(
  defineProps<{
    label: string
    modelValue: string
    long?: boolean
    max?: number
    hint?: string
    placeholder?: string
  }>(),
  { long: false, max: 160, hint: '', placeholder: '' },
)

const emit = defineEmits<{ 'update:modelValue': [value: string] }>()

function update(event: Event): void {
  emit('update:modelValue', (event.target as HTMLInputElement | HTMLTextAreaElement).value)
}
</script>

<template>
  <label class="sc-field">
    {{ label }}
    <textarea v-if="long" :value="modelValue" :maxlength="max" rows="2" @input="update" />
    <input
      v-else
      :value="modelValue"
      :maxlength="max"
      :placeholder="placeholder || undefined"
      autocomplete="off"
      @input="update"
    />
    <span v-if="hint" class="sc-hint">{{ hint }}</span>
  </label>
</template>
