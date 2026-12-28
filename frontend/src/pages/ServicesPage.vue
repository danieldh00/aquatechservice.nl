<script setup lang="ts">
import type { Banner, Intro, Step, Tile } from '../site/model'
import ContactBanner from '../components/ContactBanner.vue'
import ContentPage from '../components/ContentPage.vue'
import ServiceTiles from '../components/ServiceTiles.vue'
import WorkSteps from '../components/WorkSteps.vue'

defineProps<{ banner: Banner; intro: Intro; services: Tile[]; steps: Step[] }>()
</script>

<template>
  <ContentPage
    :banner="banner"
    :intro="intro"
    :button="{ path: '/over-ons', label: 'Meer over ons' }"
  >
    <ServiceTiles :tiles="services" />
    <WorkSteps :steps="steps" />
    <ContactBanner />
  </ContentPage>
</template>
