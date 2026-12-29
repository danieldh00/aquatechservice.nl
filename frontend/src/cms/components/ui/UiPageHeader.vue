<script setup lang="ts">
/** Page title (h1) with an optional subtitle; the actions slot wraps under the title on a phone. */
defineProps<{ title: string; subtitle?: string }>()

defineSlots<{ actions?(): unknown }>()
</script>

<template>
  <header class="ui-page-header">
    <div class="ui-page-header__text">
      <h1>{{ title }}</h1>
      <p v-if="subtitle" class="ui-page-header__subtitle">
        {{ subtitle }}
      </p>
    </div>
    <div v-if="$slots.actions" class="ui-page-header__actions">
      <slot name="actions" />
    </div>
  </header>
</template>

<style scoped>
.ui-page-header {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-end;
  justify-content: space-between;
  gap: 12px 16px;
  margin-bottom: 20px;
}

.ui-page-header__text {
  min-width: 0;
}

.ui-page-header__subtitle {
  margin: 4px 0 0;
  color: var(--color-text-muted);
}

.ui-page-header__actions {
  align-items: center;
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}
</style>
