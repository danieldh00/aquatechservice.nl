<script setup lang="ts">
import type { Banner, Intro, RichText } from '../site/model'
import ContactForm from '../components/ContactForm.vue'
import ContactItems from '../components/ContactItems.vue'
import IntroBlock from '../components/IntroBlock.vue'
import PageBanner from '../components/PageBanner.vue'
import SiteLayout from '../components/SiteLayout.vue'

// Both Contact and Offerte aanvragen.
const { details, formTitle } = defineProps<{
  banner: Banner
  intro: Intro
  details: { address: RichText; contact: RichText; openingHours: RichText }
  formTitle: string
}>()

const items = [
  { icon: 'fa-solid fa-location-dot', title: ' Afspraak maken', text: details.address },
  { icon: 'fa-solid fa-phone', title: ' Contact opnemen', text: details.contact },
  { icon: 'fa-regular fa-clock', title: ' Openingstijden', text: details.openingHours, wide: true },
]
const formHeading = [{ icon: 'fa-regular fa-address-book', title: formTitle }]
</script>

<template>
  <SiteLayout>
    <PageBanner :banner="banner" />
    <IntroBlock :intro="intro" animation="animate__fadeIn" style="margin-bottom: 50px">
      <ContactItems :items="items" />
      <ContactItems :items="formHeading" />
      <ContactForm />
    </IntroBlock>
  </SiteLayout>
</template>
