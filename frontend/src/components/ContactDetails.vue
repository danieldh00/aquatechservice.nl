<script setup lang="ts">
import { computed } from 'vue'
import type { Intro, RichText } from '../site/model'
import ContactForm from './ContactForm.vue'
import ContactItems from './ContactItems.vue'
import IntroBlock from './IntroBlock.vue'

/** The heading with a text, the address, phone and opening hours, and the contact form. */
const { details, formTitle } = defineProps<{
  intro: Intro
  details: { address: RichText; contact: RichText; openingHours: RichText }
  formTitle: string
}>()

const items = computed(() => [
  {
    icon: 'fa-solid fa-location-dot',
    title: ' Afspraak maken',
    text: details.address,
    path: 'address',
  },
  {
    icon: 'fa-solid fa-phone',
    title: ' Contact opnemen',
    text: details.contact,
    path: 'contact',
  },
  {
    icon: 'fa-regular fa-clock',
    title: ' Openingstijden',
    text: details.openingHours,
    wide: true,
    path: 'hours',
  },
])
const formHeading = computed(() => [
  { icon: 'fa-regular fa-address-book', title: formTitle, path: 'formTitle' },
])
</script>

<template>
  <IntroBlock :intro="intro" animation="animate__fadeIn" style="margin-bottom: 50px">
    <ContactItems :items="items" />
    <ContactItems :items="formHeading" />
    <ContactForm />
  </IntroBlock>
</template>
