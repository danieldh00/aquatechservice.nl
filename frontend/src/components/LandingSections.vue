<script setup lang="ts">
import type { LandingProps } from '../site/model'
import ActionButton from './ActionButton.vue'
import BetweenBlock from './BetweenBlock.vue'
import ContactBanner from './ContactBanner.vue'
import HeroBanner from './HeroBanner.vue'
import IntroBlock from './IntroBlock.vue'
import ReviewSlider from './ReviewSlider.vue'
import RichHtml from './RichHtml.vue'
import SectionTitle from './SectionTitle.vue'
import ServiceTiles from './ServiceTiles.vue'
import UspCrumbs from './UspCrumbs.vue'
import WorkSteps from './WorkSteps.vue'

defineProps<LandingProps>()
</script>

<template>
  <HeroBanner :hero="hero" />
  <IntroBlock :intro="intro">
    <br />
    <ActionButton to="/over-ons" animation="animate__fadeIn">Meer over ons</ActionButton>
  </IntroBlock>
  <BetweenBlock :between="between" />
  <SectionTitle>
    <h1>{{ specialities.title }}</h1>
    <RichHtml :text="specialities.text" />
  </SectionTitle>
  <ServiceTiles :tiles="services" />
  <ReviewSlider :reviews="reviews" />
  <UspCrumbs />
  <WorkSteps :steps="steps" />
  <!-- Between the steps and the contact form: the projects on the homepage. -->
  <slot />
  <ContactBanner />
</template>
