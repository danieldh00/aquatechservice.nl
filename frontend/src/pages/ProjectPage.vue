<script setup lang="ts">
import { onMounted } from 'vue'
import type { Banner, ImageBlock, Intro } from '../site/model'
import ContentPage from '../components/ContentPage.vue'
import ImageBlocks from '../components/ImageBlocks.vue'

defineProps<{ banner: Banner; intro: Intro; photos: ImageBlock[] }>()

// The library listens to every link with data-lightbox by itself.
onMounted(() => import('lightbox2'))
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
