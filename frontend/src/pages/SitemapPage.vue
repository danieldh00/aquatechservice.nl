<script setup lang="ts">
import type { Banner } from '../site/model'
import PageBanner from '../components/PageBanner.vue'
import SiteLayout from '../components/SiteLayout.vue'

defineProps<{ banner: Banner; pages: { path: string; title: string; text: string }[] }>()
</script>

<template>
  <SiteLayout>
    <PageBanner :banner="banner" />
    <div class="sitemap">
      <div class="sitemap_inner">
        <a v-for="page in pages" :key="page.path" :href="page.path" class="item_click">
          <b>{{ page.title }}</b>
          <p>{{ page.text }}</p>
        </a>
      </div>
    </div>
  </SiteLayout>
</template>
