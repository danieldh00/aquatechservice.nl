<script setup lang="ts">
import { Link } from '@inertiajs/vue3'
import { periodName } from '../kpi'

/** Chooses the period of everything below it. The slot tells which days that are. */
defineProps<{ path: string; periods: number[]; days: number; only?: string[] }>()
</script>

<template>
  <nav class="periods" aria-label="Periode">
    <Link
      v-for="period in periods"
      :key="period"
      :href="`${path}?periode=${String(period)}`"
      :only="only ?? []"
      :aria-current="period === days ? 'true' : undefined"
      preserve-scroll
      preserve-state
      replace
      >{{ periodName(period) }}</Link
    >
    <span class="hint"><slot /></span>
  </nav>
</template>

<style scoped>
.periods {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  align-items: center;
}

.periods a {
  padding: 6px 14px;
  border: 1px solid var(--color-border-strong);
  border-radius: var(--radius-pill);
  background: var(--color-surface);
  color: var(--color-text);
  font-size: 14px;
  text-decoration: none;
}

.periods a:hover {
  border-color: var(--at-green);
}

.periods a[aria-current] {
  border-color: var(--at-navy);
  background: var(--at-navy);
  color: var(--color-inverse-text);
}
</style>
