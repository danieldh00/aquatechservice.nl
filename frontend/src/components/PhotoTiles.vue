<script setup lang="ts">
import type { Tile } from '../site/model'
import { photoBackground } from '../site/background'

defineProps<{ tiles: Tile[] }>()
</script>

<template>
  <a
    v-for="tile in tiles"
    :key="tile.path"
    :href="tile.path"
    class="service_block_item animate__animated animate__fadeInUp"
    :style="photoBackground(tile.image, 'to top, #242422, rgba(0, 0, 0, 0)')"
  >
    <h1>{{ tile.title }}</h1>
    <div class="button">Informatie <i class="fa-solid fa-arrow-right-long"></i></div>
  </a>
</template>
