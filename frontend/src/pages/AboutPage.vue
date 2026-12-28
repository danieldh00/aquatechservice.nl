<script setup lang="ts">
import type { Banner, Intro, RichText } from '../site/model'
import IntroBlock from '../components/IntroBlock.vue'
import PageBanner from '../components/PageBanner.vue'
import RichHtml from '../components/RichHtml.vue'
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
    <div class="home_about">
      <div class="home_about_inner">
        <div class="left">
          <img :src="about.image" alt="Over ons" />
        </div>
        <div class="right">
          <div class="text">
            <h5>{{ about.subtitle }}</h5>
            <h1>{{ about.title }}</h1>
            <RichHtml :text="about.text" />
            <br />
            <a href="/diensten" class="btn">Onze diensten</a>
          </div>
        </div>
      </div>
    </div>
    <IntroBlock :intro="intro">
      <br />
      <img :src="image" alt="Over AquaTech Service" />
    </IntroBlock>
  </SiteLayout>
</template>
