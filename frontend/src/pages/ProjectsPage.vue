<script setup lang="ts">
import type { Banner, Intro, Tile } from '../site/model'
import ContentPage from '../components/ContentPage.vue'
import ServiceTiles from '../components/ServiceTiles.vue'

defineProps<{ banner: Banner; intro: Intro; projects: Tile[] }>()
</script>

<template>
  <ContentPage
    :banner="banner"
    :intro="intro"
    :button="{ path: '/contact', label: 'Contact opnemen' }"
  >
    <ServiceTiles :tiles="projects" />
  </ContentPage>
</template>
