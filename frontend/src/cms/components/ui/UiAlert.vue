<script setup lang="ts">
import { computed } from 'vue'

/** Message box. Errors and warnings are announced at once (role alert), the rest politely (role status). */
const props = withDefaults(defineProps<{ tone?: 'info' | 'success' | 'warning' | 'error' }>(), {
  tone: 'info',
})

const role = computed(() =>
  props.tone === 'error' || props.tone === 'warning' ? 'alert' : 'status',
)
</script>

<template>
  <div class="ui-alert" :class="`ui-alert--${tone}`" :role="role">
    <slot />
  </div>
</template>

<style scoped>
.ui-alert {
  padding: 10px 14px;
  border: 1px solid var(--tone, var(--color-border-strong));
  border-left-width: 4px;
  border-radius: var(--radius-sm);
  background: color-mix(in srgb, var(--tone) 10%, var(--color-surface));
  color: var(--color-text);
}

.ui-alert--info {
  --tone: var(--at-teal);
}

.ui-alert--success {
  --tone: var(--at-green);
}

.ui-alert--warning {
  --tone: var(--color-warning);
}

.ui-alert--error {
  --tone: var(--color-danger);
}
</style>
