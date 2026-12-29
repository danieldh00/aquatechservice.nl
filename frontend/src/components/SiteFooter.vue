<script setup lang="ts">
import { photoBackground } from '../site/background'
import { DOCUMENTS, EMAIL, FOOTER_MENU, PHONE } from '../site/company'
import { useMeasuring } from '../site/measuring'
import type { SharedProps } from '../site/model'
import FooterColumn from './FooterColumn.vue'
import FooterLinks from './FooterLinks.vue'
import SocialIcons from './SocialIcons.vue'

defineProps<{ footer: SharedProps['footer'] }>()

const { services, ask } = useMeasuring()
const year = new Date().getFullYear()
</script>

<template>
  <div
    class="footer_img"
    :style="photoBackground('/img/banner.jpg', 'to top, #1a3769, rgba(0, 0, 0, 0)')"
  ></div>
  <div class="footer">
    <div class="footer_inner">
      <FooterColumn>
        <img src="/img/Logo-white.png" alt="Logo AquaTech Service footer" />
        <SocialIcons />
        <a class="item_click" :href="`mailto:${EMAIL}`">{{ EMAIL }}</a>
        <a class="item_click" :href="`tel:${PHONE}`">{{ PHONE }}</a>
      </FooterColumn>
      <FooterColumn title="Diensten">
        <FooterLinks :links="footer.services" />
        <FooterLinks :links="footer.locations" />
      </FooterColumn>
      <FooterColumn title="Pagina's">
        <FooterLinks :links="FOOTER_MENU" />
      </FooterColumn>
      <FooterColumn title="Bedrijf">
        <p class="item_click">Kvk. 88438252</p>
        <p class="item_click">
          Oenenburgweg 218, <br />
          8072 GP Nunspeet
        </p>
        <FooterLinks :links="DOCUMENTS" />
        <a
          v-if="services.length > 0"
          href="#"
          role="button"
          class="item_click cookies_change"
          @click.prevent="ask"
          >Cookies</a
        >
      </FooterColumn>
    </div>
  </div>
  <div class="footer_credit">
    <div class="footer_credit_inner">
      <p>
        &copy; {{ year }} copyright - Alle rechten voorbehouden - Realisatie door
        <a href="https://vgonlinemarketing.nl/" target="_BLANK">V&amp;G Online Marketing</a>
      </p>
    </div>
  </div>
</template>
