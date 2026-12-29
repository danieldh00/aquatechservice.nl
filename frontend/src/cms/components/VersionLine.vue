<script setup lang="ts">
import type { Version } from '../model'
import { moment } from '../updates'

/** One version of the site: what it brought, when, and its commit. */
defineProps<{ label: string; version: Version }>()
</script>

<template>
  <div class="version">
    <span class="version__label">{{ label }}</span>
    <strong>{{ version.title }}</strong>
    <span class="version__meta"
      >{{ moment(version.date) }} · <template v-if="version.pull">PR {{ version.pull }} · </template
      ><code>{{ version.commit.slice(0, 7) }}</code></span
    >
  </div>
</template>

<style scoped>
.version {
  display: flex;
  flex-direction: column;
  gap: 2px;
}

.version__label,
.version__meta {
  color: var(--color-text-muted);
  font-size: 0.875rem;
}
</style>
