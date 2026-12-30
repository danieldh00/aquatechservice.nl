<script setup lang="ts">
import type { LocationLink } from '../site/blocks'
import type { Banner } from '../site/model'
import LocationList from '../components/LocationList.vue'
import PageBanner from '../components/PageBanner.vue'
import SiteLayout from '../components/SiteLayout.vue'

defineProps<{ banner: Banner; pages: LocationLink[] }>()
</script>

<template>
  <SiteLayout>
    <PageBanner :banner="banner" />
    <LocationList :locations="pages" />
  </SiteLayout>
</template>
