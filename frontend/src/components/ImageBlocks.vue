<script setup lang="ts">
import type { PhotoBlock } from '../site/blocks'
import BlockImage from './BlockImage.vue'
import RichHtml from './RichHtml.vue'

defineProps<{
  blocks: PhotoBlock[]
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
        <BlockImage
          v-if="block.alt !== undefined"
          :src="block.image"
          :alt="block.alt"
          :path="`items.${index}.image`"
        />
        <img v-else :src="block.image" :alt="alt" />
        <RichHtml :text="block.text" :path="`items.${index}.html`" />
      </component>
    </div>
  </div>
</template>
