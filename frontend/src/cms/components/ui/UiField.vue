<script setup lang="ts">
import { computed, useId } from 'vue'

/** Label above a control, with an optional hint and error. The caller places its own control via the slot props. */
const props = defineProps<{
  label: string
  hint?: string
  error?: string
  required?: boolean
  /** A short explanation behind an ⓘ next to the label (tooltip and screen reader text). */
  info?: string
}>()

defineSlots<{
  default(props: { id: string; describedBy: string | undefined; invalid: boolean }): unknown
}>()

const id = useId()
const hintId = `${id}-hint`
const errorId = `${id}-error`
const invalid = computed(() => Boolean(props.error))
const describedBy = computed(() => {
  const ids = [props.hint ? hintId : '', props.error ? errorId : ''].filter(Boolean)
  return ids.length > 0 ? ids.join(' ') : undefined
})
</script>

<template>
  <div class="ui-field">
    <label class="ui-field__label" :for="id">
      {{ label }}
      <span
        v-if="info"
        class="ui-field__info"
        role="img"
        tabindex="0"
        :title="info"
        :aria-label="info"
        >ⓘ</span
      >
      <span v-if="required" class="ui-field__required" aria-hidden="true">*</span>
    </label>
    <slot :id="id" :described-by="describedBy" :invalid="invalid" />
    <p v-if="hint" :id="hintId" class="ui-field__hint">
      {{ hint }}
    </p>
    <p v-if="error" :id="errorId" class="ui-field__error" role="alert">
      {{ error }}
    </p>
  </div>
</template>

<style scoped>
.ui-field {
  display: flex;
  flex-direction: column;
  gap: 4px;
  min-width: 0;
}

.ui-field__label {
  font-size: 0.875rem;
  font-weight: 500;
  color: var(--color-text);
}

.ui-field__info {
  margin-left: 4px;
  color: var(--color-text-muted);
  cursor: help;
}

.ui-field__required {
  margin-left: 2px;
  color: var(--color-danger);
}

.ui-field__hint,
.ui-field__error {
  margin: 0;
  font-size: 0.8125rem;
}

.ui-field__hint {
  color: var(--color-text-muted);
}

.ui-field__error {
  color: var(--color-danger);
}
</style>
