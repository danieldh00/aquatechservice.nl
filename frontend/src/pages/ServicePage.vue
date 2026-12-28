<script setup lang="ts">
import type { Banner, ImageBlock, Intro } from '../site/model'
import ContentPage from '../components/ContentPage.vue'
import ImageBlocks from '../components/ImageBlocks.vue'
import SectionTitle from '../components/SectionTitle.vue'

defineProps<{ banner: Banner; intro: Intro; blocksTitle: string; blocks: ImageBlock[] }>()
</script>

<template>
  <ContentPage
    :banner="banner"
    :intro="intro"
    :parent="{ path: '/diensten', label: 'Diensten' }"
    :button="{ path: '/contact', label: 'Contact opnemen' }"
  >
    <!-- Empty on every page of the old site. Its photos follow once the CMS shows what belongs here. -->
    <div class="project_images">
      <div class="project_images_inner"></div>
    </div>
    <SectionTitle><h1 v-html="blocksTitle"></h1></SectionTitle>
    <ImageBlocks :blocks="blocks" alt="Service blok" />
  </ContentPage>
</template>
