<script setup lang="ts">
import { useCompany } from '../site/company'
import { useEdit } from '../site/edit-context'
import ContactBlock from './ContactBlock.vue'
import ContactForm from './ContactForm.vue'

const {
  subtitle = 'Contact',
  title = 'Laat je gegevens achter voor een vrijblijvend advies gesprek',
  image = '/img/about.jpg',
} = defineProps<{ subtitle?: string; title?: string; image?: string }>()
const edit = useEdit()
const company = useCompany()
</script>

<template>
  <div class="contact_banner">
    <div class="contact_banner_inner">
      <div class="left">
        <div class="sub_banner_title">
          <i class="fa-solid fa-chevron-right"></i>
          <p v-bind="edit.text('subtitle', 'Kop')">{{ subtitle }}</p>
        </div>
        <h1 v-bind="edit.text('title', 'Kop')">{{ title }}</h1>
        <ContactForm />
        <div class="contact_blocks">
          <div class="contact_blocks_inner">
            <ContactBlock
              :to="`tel:${company.tel}`"
              icon="fa-solid fa-phone"
              label="Bel naar:"
              :value="company.phone"
            />
            <ContactBlock
              :to="`mailto:${company.email}`"
              icon="fa-regular fa-envelope"
              label="Mail naar:"
              :value="company.email"
            />
          </div>
        </div>
      </div>
      <div class="right">
        <img :src="image" alt="Contact opnemen" v-bind="edit.picture('image')" />
      </div>
    </div>
  </div>
</template>
