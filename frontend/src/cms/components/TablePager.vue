<script setup lang="ts">
import type { Pages } from '../model'
import UiButton from './ui/UiButton.vue'

/** Which rows are shown, and buttons to the previous and the next page. */
defineProps<{ pages: Pages }>()
defineEmits<{ go: [page: number] }>()
</script>

<template>
  <nav class="pager" aria-label="Paginering">
    <span>{{ pages.from }} tot {{ pages.to }} van {{ pages.total }}</span>
    <div v-if="pages.last > 1" class="pager">
      <UiButton :disabled="pages.current <= 1" @click="$emit('go', pages.current - 1)"
        >‹ Vorige</UiButton
      >
      <span>Pagina {{ pages.current }} van {{ pages.last }}</span>
      <UiButton :disabled="pages.current >= pages.last" @click="$emit('go', pages.current + 1)"
        >Volgende ›</UiButton
      >
    </div>
  </nav>
</template>

<style scoped>
.pager {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 8px 12px;
  color: var(--color-text-muted);
  font-size: 13px;
}
</style>
