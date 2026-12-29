<script setup lang="ts">
import type { LocationLink } from '../site/blocks'

/** Links to the location pages. */
defineProps<{ locations: LocationLink[] }>()
</script>

<template>
  <div class="sitemap">
    <div class="sitemap_inner">
      <a v-for="page in locations" :key="page.path" :href="page.path" class="item_click">
        <b>{{ page.title }}</b>
        <p>{{ page.text }}</p>
      </a>
    </div>
  </div>
</template>
