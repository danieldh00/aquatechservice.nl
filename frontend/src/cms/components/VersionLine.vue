<script setup lang="ts">
import type { Version } from '../model'
import { moment } from '../updates'

/** One version of the site: its number, when it came and what it brought. */
defineProps<{ label: string; version: Version }>()
</script>

<template>
  <div class="version">
    <span class="version__label">{{ label }}</span>
    <strong>{{
      version.number ? `Versie ${version.number}` : 'Versienummer volgt binnen een kwartier'
    }}</strong>
    <span class="version__meta">{{ moment(version.date) }} · {{ version.title }}</span>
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
