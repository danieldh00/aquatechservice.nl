<script setup lang="ts">
import { computed } from 'vue'
import type { SeoCheck } from '../model'
import { LEVELS } from '../seo'

/** What one SEO check says: how sure it is, why it matters and the page of Google it comes from. */
const { check } = defineProps<{ check: SeoCheck }>()
const level = computed(() => LEVELS[check.level])
</script>

<template>
  <div class="seo-tip" :class="`seo-tip--${check.level}`">
    <p class="seo-tip__head">
      <span class="seo-tip__level" :title="level.hint">{{ level.label }}</span>
      <strong>{{ check.title }}</strong>
    </p>
    <slot />
    <p class="hint">
      {{ check.advice }}
      <a v-if="check.source" :href="check.source" target="_blank" rel="noopener"
        >Uitleg van Google</a
      >
    </p>
  </div>
</template>

<style scoped>
.seo-tip {
  display: flex;
  flex-direction: column;
  gap: 6px;
  padding-left: 12px;
  border-left: 4px solid var(--tone);
}

.seo-tip--error {
  --tone: var(--color-danger);
}

.seo-tip--advice {
  --tone: var(--color-warning);
}

.seo-tip--rule {
  --tone: var(--at-teal);
}

.seo-tip__head {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 4px 8px;
  margin: 0;
}

.seo-tip__level {
  padding: 1px 8px;
  border-radius: 999px;
  background: color-mix(in srgb, var(--tone) 14%, var(--color-surface));
  font-size: 12px;
  font-weight: 600;
}

.hint {
  max-width: 90ch;
}
</style>
