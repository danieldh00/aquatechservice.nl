<script setup lang="ts">
import { EMAIL, PHONE, PHONE_DISPLAY } from '../site/company'
import ContactBlock from './ContactBlock.vue'
import ContactForm from './ContactForm.vue'
</script>

<template>
  <div class="contact_banner">
    <div class="contact_banner_inner">
      <div class="left">
        <div class="sub_banner_title">
          <i class="fa-solid fa-chevron-right"></i>
          <p>Contact</p>
        </div>
        <h1>Laat je gegevens achter voor een vrijblijvend advies gesprek</h1>
        <ContactForm />
        <div class="contact_blocks">
          <div class="contact_blocks_inner">
            <ContactBlock
              :to="`tel:${PHONE}`"
              icon="fa-solid fa-phone"
              label="Bel naar:"
              :value="PHONE_DISPLAY"
            />
            <ContactBlock
              :to="`mailto:${EMAIL}`"
              icon="fa-regular fa-envelope"
              label="Mail naar:"
              :value="EMAIL"
            />
          </div>
        </div>
      </div>
      <div class="right">
        <img src="/img/about.jpg" alt="Contact opnemen" />
      </div>
    </div>
  </div>
</template>
