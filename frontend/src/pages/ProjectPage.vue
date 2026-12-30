<script setup lang="ts">
import type { Banner, ImageBlock, Intro } from '../site/model'
import { usePhotoViewer } from '../site/photo-viewer'
import ContentPage from '../components/ContentPage.vue'
import ImageBlocks from '../components/ImageBlocks.vue'

defineProps<{ banner: Banner; intro: Intro; photos: ImageBlock[] }>()

usePhotoViewer()
</script>

<template>
  <ContentPage
    :banner="banner"
    :intro="intro"
    :parent="{ path: '/diensten', label: 'Diensten' }"
    :button="{ path: '/contact', label: 'Contact opnemen' }"
  >
    <ImageBlocks :blocks="photos" :alt="banner.title" gallery="project-gallery" />
  </ContentPage>
</template>
