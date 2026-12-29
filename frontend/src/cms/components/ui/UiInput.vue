<script setup lang="ts">
/** Text-like input with v-model. Pair with UiField, which supplies id, describedBy and invalid. */
withDefaults(
  defineProps<{
    type?: string
    autocomplete?: string
    inputmode?: 'none' | 'text' | 'decimal' | 'numeric' | 'tel' | 'search' | 'email' | 'url'
    id?: string
    describedBy?: string
    invalid?: boolean
    disabled?: boolean
    placeholder?: string
  }>(),
  {
    type: 'text',
    autocomplete: undefined,
    inputmode: undefined,
    id: undefined,
    describedBy: undefined,
    invalid: false,
    disabled: false,
    placeholder: undefined,
  },
)

const model = defineModel<string>({ default: '' })
</script>

<template>
  <input
    :id="id"
    v-model="model"
    class="ui-input"
    :type="type"
    :autocomplete="autocomplete"
    :inputmode="inputmode"
    :aria-describedby="describedBy"
    :aria-invalid="invalid ? 'true' : undefined"
    :disabled="disabled"
    :placeholder="placeholder"
  />
</template>

<style scoped>
.ui-input {
  width: 100%;
  min-width: 0;
  padding: 7px 10px;
  border: 1px solid var(--color-border);
  border-radius: 6px;
  background: var(--color-surface);
  color: var(--color-text);
  font: inherit;
}

.ui-input[aria-invalid='true'] {
  border-color: var(--color-danger);
}

.ui-input:disabled {
  background: var(--color-column);
  color: var(--color-text-muted);
}
</style>
