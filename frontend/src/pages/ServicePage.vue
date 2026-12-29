<script setup lang="ts">
import { onMounted } from 'vue'
import type { Banner, ImageBlock, Intro } from '../site/model'
import ContentPage from '../components/ContentPage.vue'
import ImageBlocks from '../components/ImageBlocks.vue'
import SectionTitle from '../components/SectionTitle.vue'

defineProps<{
  banner: Banner
  intro: Intro
  photos: string[]
  blocksTitle: string
  blocks: ImageBlock[]
}>()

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
    <div class="project_images">
      <div class="project_images_inner">
        <a v-for="photo in photos" :key="photo" :href="photo" data-lightbox="project-gallery">
          <img :src="photo" :alt="banner.title" />
        </a>
      </div>
    </div>
    <SectionTitle><h1 v-html="blocksTitle"></h1></SectionTitle>
    <ImageBlocks :blocks="blocks" alt="Service blok" />
  </ContentPage>
</template>
