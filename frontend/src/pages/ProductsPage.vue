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
    :button="{ path: '/diensten', label: 'Bekijk onze diensten' }"
  >
    <SectionTitle><h1 v-html="blocksTitle"></h1></SectionTitle>
    <ImageBlocks :blocks="blocks" alt="Service blok" />
  </ContentPage>
</template>
