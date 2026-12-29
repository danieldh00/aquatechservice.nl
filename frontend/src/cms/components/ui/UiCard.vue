<script setup lang="ts">
/** Card with an optional title (h2) and an actions slot next to it. A folding card opens and closes on its title. */
defineProps<{ title?: string; folds?: boolean; startOpen?: boolean }>()
defineSlots<{ default(): unknown; actions?(): unknown }>()
</script>

<template>
  <details v-if="folds" class="ui-card" :open="startOpen">
    <summary class="ui-card__title ui-card__toggle">{{ title }}</summary>
    <div class="ui-card__body"><slot /></div>
  </details>
  <section v-else class="ui-card">
    <header v-if="title || $slots.actions" class="ui-card__head">
      <h2 v-if="title" class="ui-card__title">{{ title }}</h2>
      <div v-if="$slots.actions" class="ui-card__actions"><slot name="actions" /></div>
    </header>
    <div class="ui-card__body"><slot /></div>
  </section>
</template>

<style scoped>
.ui-card {
  min-width: 0;
  padding: 14px 16px;
  border: 1px solid var(--color-border);
  border-radius: var(--radius-md);
  background: var(--color-surface);
}

.ui-card__head {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 8px 12px;
  margin-bottom: 12px;
}

.ui-card__title {
  margin: 0;
  font-size: 15px;
  font-weight: 700;
}

.ui-card__toggle {
  min-height: 32px;
  line-height: 32px;
  cursor: pointer;
}

.ui-card[open] > .ui-card__toggle {
  margin-bottom: 12px;
}

.ui-card__body {
  display: flex;
  flex-direction: column;
  gap: 14px;
}

.ui-card__body > :deep(*) {
  margin-block: 0;
}

.ui-card__body > :deep(.ui-button) {
  align-self: flex-start;
}

.ui-card__actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}
</style>
