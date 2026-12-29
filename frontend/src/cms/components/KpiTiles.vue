<script setup lang="ts">
import { Link } from '@inertiajs/vue3'
import type { Tile } from '../kpi'

/** A row of figures; one with a path opens that screen. */
defineProps<{ tiles: Tile[] }>()
</script>

<template>
  <div class="tiles">
    <component
      :is="tile.path ? Link : 'div'"
      v-for="tile in tiles"
      :key="tile.label"
      :href="tile.path"
      class="tile"
    >
      <span>{{ tile.label }}</span>
      <strong>{{ tile.value }}</strong>
      <span class="hint">{{ tile.hint }}</span>
    </component>
  </div>
</template>

<style scoped>
.tiles {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
  gap: 16px;
}

.tile {
  display: flex;
  flex-direction: column;
  padding: 14px 16px;
  border: 1px solid var(--color-border);
  border-radius: var(--radius-md);
  background: var(--color-surface);
  color: var(--color-text);
  text-decoration: none;
}

a.tile:hover {
  border-color: var(--at-green);
}

.tile strong {
  color: var(--at-navy);
  font-size: 30px;
}
</style>
