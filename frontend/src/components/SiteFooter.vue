<script setup lang="ts">
import { photoBackground } from '../site/background'
import { useCompany } from '../site/company'
import { useMeasuring } from '../site/measuring'
import type { SharedProps } from '../site/model'
import FooterColumn from './FooterColumn.vue'
import FooterLinks from './FooterLinks.vue'
import SocialIcons from './SocialIcons.vue'

defineProps<{ footer: SharedProps['footer'] }>()

const company = useCompany()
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
        <a class="item_click" :href="`mailto:${company.email}`">{{ company.email }}</a>
        <a class="item_click" :href="`tel:${company.tel}`">{{ company.tel }}</a>
      </FooterColumn>
      <FooterColumn title="Diensten">
        <FooterLinks :links="footer.services" />
        <FooterLinks :links="footer.locations" />
      </FooterColumn>
      <FooterColumn title="Pagina's">
        <FooterLinks :links="company.pages" />
      </FooterColumn>
      <FooterColumn title="Bedrijf">
        <p class="item_click">Kvk. {{ company.kvk }}</p>
        <p class="item_click">
          {{ company.street }}, <br />
          {{ company.postcode }} {{ company.city }}
        </p>
        <FooterLinks :links="company.documents" />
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
      <p>&copy; {{ year }} copyright - Alle rechten voorbehouden</p>
    </div>
  </div>
</template>
