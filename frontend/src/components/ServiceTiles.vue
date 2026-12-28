<script setup lang="ts">
import type { Tile } from '../site/model'
import PhotoTiles from './PhotoTiles.vue'

defineProps<{ tiles: Tile[] }>()
</script>

<template>
  <div class="service_block">
    <div class="service_block_inner">
      <PhotoTiles :tiles="tiles" />
    </div>
  </div>
</template>
