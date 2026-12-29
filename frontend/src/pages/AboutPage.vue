<script setup lang="ts">
import type { Banner, Intro, RichText } from '../site/model'
import IntroBlock from '../components/IntroBlock.vue'
import PageBanner from '../components/PageBanner.vue'
import PhotoText from '../components/PhotoText.vue'
import SiteLayout from '../components/SiteLayout.vue'

defineProps<{
  banner: Banner
  about: { subtitle: string; title: string; text: RichText; image: string }
  intro: Intro
  image: string
}>()
</script>

<template>
  <SiteLayout>
    <PageBanner :banner="banner" />
    <PhotoText
      v-bind="about"
      alt="Over ons"
      :button="{ path: '/diensten', label: 'Onze diensten' }"
    />
    <IntroBlock :intro="intro">
      <br />
      <img :src="image" alt="Over AquaTech Service" />
    </IntroBlock>
  </SiteLayout>
</template>
