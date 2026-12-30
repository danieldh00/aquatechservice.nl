<script setup lang="ts">
import { useCompany } from '../site/company'

const company = useCompany()
</script>

<template>
  <div v-if="company.social.length > 0" class="social_icons">
    <div class="social_icons_inner">
      <div v-for="{ icon, name, url } in company.social" :key="icon" class="icon">
        <a :href="url" :aria-label="name"><i class="fa-brands" :class="icon"></i></a>
      </div>
    </div>
  </div>
</template>
