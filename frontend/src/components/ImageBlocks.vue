<script setup lang="ts">
import type { ImageBlock } from '../site/model'
import RichHtml from './RichHtml.vue'

defineProps<{
  blocks: ImageBlock[]
  alt: string
  /** Name of the lightbox gallery; with it, a click on a block opens its photo. */
  gallery?: string
}>()
</script>

<template>
  <div class="service_blocks_bottom">
    <div class="service_blocks_bottom_inner">
      <component
        :is="gallery === undefined ? 'div' : 'a'"
        v-for="(block, index) in blocks"
        :key="index"
        class="service_blocks_bottom_inner_item"
        :href="gallery === undefined ? undefined : block.image"
        :data-lightbox="gallery"
      >
        <img :src="block.image" :alt="alt" />
        <RichHtml :text="block.text" />
      </component>
    </div>
  </div>
</template>
