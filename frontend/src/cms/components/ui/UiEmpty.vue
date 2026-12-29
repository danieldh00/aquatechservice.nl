<script setup lang="ts">
/** Empty state: a short text and an optional action. */
defineSlots<{ default(): unknown; action?(): unknown }>()
</script>

<template>
  <div class="ui-empty">
    <p class="ui-empty__text">
      <slot />
    </p>
    <div v-if="$slots.action" class="ui-empty__action">
      <slot name="action" />
    </div>
  </div>
</template>

<style scoped>
.ui-empty {
  padding: 24px 16px;
  text-align: center;
  color: var(--color-text-muted);
}

.ui-empty__text {
  margin: 0;
}

.ui-empty__action {
  margin-top: 12px;
}
</style>
