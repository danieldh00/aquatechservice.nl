<script setup lang="ts">
import type { Banner, Intro, RichText } from '../site/model'
import ContactDetails from '../components/ContactDetails.vue'
import PageBanner from '../components/PageBanner.vue'
import SiteLayout from '../components/SiteLayout.vue'

// Both Contact and Offerte aanvragen.
defineProps<{
  banner: Banner
  intro: Intro
  details: { address: RichText; contact: RichText; openingHours: RichText }
  formTitle: string
}>()
</script>

<template>
  <SiteLayout>
    <PageBanner :banner="banner" />
    <ContactDetails :intro="intro" :details="details" :form-title="formTitle" />
  </SiteLayout>
</template>
