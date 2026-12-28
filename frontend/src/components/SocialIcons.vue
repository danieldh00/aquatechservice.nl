<script setup lang="ts">
import { SOCIAL } from '../site/company'
</script>

<template>
  <div class="social_icons">
    <div class="social_icons_inner">
      <div v-for="{ icon, url } in SOCIAL" :key="icon" class="icon">
        <a :href="url"><i class="fa-brands" :class="icon"></i></a>
      </div>
    </div>
  </div>
</template>
