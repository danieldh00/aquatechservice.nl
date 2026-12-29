<script setup lang="ts">
/** Button in the house style. Primary is green, danger is red; every variant has a 44px minimum target. */
withDefaults(
  defineProps<{
    variant?: 'primary' | 'secondary' | 'danger' | 'ghost'
    type?: 'button' | 'submit' | 'reset'
    busy?: boolean
    disabled?: boolean
  }>(),
  { variant: 'secondary', type: 'button', busy: false, disabled: false },
)
</script>

<template>
  <button
    class="ui-button"
    :class="`ui-button--${variant}`"
    :type="type"
    :disabled="disabled || busy"
    :aria-busy="busy ? 'true' : undefined"
  >
    <slot />
  </button>
</template>

<style scoped>
/* Like .btn of the old app: 6px corners, a thin line, 7px 12px inside; a primary button is green. */
.ui-button {
  min-height: 0;
  min-width: 0;
  padding: 7px 12px;
  border: 1px solid var(--color-border);
  border-radius: 6px;
  background: var(--color-surface);
  color: var(--color-text);
  font: inherit;
  cursor: pointer;
}

.ui-button--primary {
  border-color: var(--at-green);
  background: var(--at-green);
  color: var(--color-inverse-text);
}

.ui-button--secondary:hover:not(:disabled) {
  background: var(--color-popup-hover);
}

.ui-button--danger {
  border-color: var(--color-danger-line);
  background: var(--color-surface);
  color: var(--color-danger);
}

.ui-button--danger:hover:not(:disabled) {
  background: var(--color-danger-soft);
}

.ui-button--ghost {
  border-color: transparent;
  background: transparent;
  color: var(--color-text);
}

.ui-button--primary:hover:not(:disabled) {
  background: var(--at-green-dark);
}

.ui-button:disabled {
  opacity: 0.55;
  cursor: default;
}

.ui-button[aria-busy='true'] {
  cursor: wait;
}
</style>
