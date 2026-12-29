<script setup lang="ts">
/** The buttons for the ticked rows of a list. */
defineProps<{ active: boolean }>()
</script>

<template>
  <div class="selection" :class="{ active }"><slot /></div>
</template>

<style scoped>
.selection {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  justify-self: start;
  align-self: start;
}

/* Stays in sight while ticking down a long page. */
.selection.active {
  position: sticky;
  top: calc(var(--topbar-height) + 8px);
  z-index: 1;
}
</style>
