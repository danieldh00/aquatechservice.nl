<script setup lang="ts">
/** Select with v-model and a fixed list of options. Pair with UiField, which supplies id, describedBy and invalid. */
withDefaults(
  defineProps<{
    options: readonly { value: string; label: string }[]
    id?: string
    describedBy?: string
    invalid?: boolean
    disabled?: boolean
  }>(),
  { id: undefined, describedBy: undefined, invalid: false, disabled: false },
)

const model = defineModel<string>({ default: '' })
</script>

<template>
  <select
    :id="id"
    v-model="model"
    class="ui-select"
    :aria-describedby="describedBy"
    :aria-invalid="invalid ? 'true' : undefined"
    :disabled="disabled"
  >
    <option v-for="option in options" :key="option.value" :value="option.value">
      {{ option.label }}
    </option>
  </select>
</template>

<style scoped>
.ui-select {
  width: 100%;
  min-width: 0;
  padding: 7px 10px;
  border: 1px solid var(--color-border);
  border-radius: 6px;
  background: var(--color-surface);
  color: var(--color-text);
  font: inherit;
}

.ui-select[aria-invalid='true'] {
  border-color: var(--color-danger);
}

.ui-select:disabled {
  background: var(--color-column);
  color: var(--color-text-muted);
}
</style>
