<script setup lang="ts">
import type { Banner, Intro, Link } from '../site/model'
import ActionButton from './ActionButton.vue'
import IntroBlock from './IntroBlock.vue'
import PageBanner from './PageBanner.vue'
import SiteLayout from './SiteLayout.vue'

/** The common page: header, banner with breadcrumb, a text with a button, and below that what differs per page. */
defineProps<{
  banner: Banner
  intro: Intro
  /** The page between Home and this one in the breadcrumb. */
  parent?: Link
  button: Link
}>()
</script>

<template>
  <SiteLayout>
    <PageBanner :banner="banner" :parent="parent" />
    <IntroBlock :intro="intro">
      <br />
      <ActionButton :to="button.path" animation="animate__fadeIn">{{ button.label }}</ActionButton>
    </IntroBlock>
    <slot />
  </SiteLayout>
</template>
