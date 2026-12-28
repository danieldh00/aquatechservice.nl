<script setup lang="ts">
import type { LandingProps } from '../site/model'
import LandingSections from '../components/LandingSections.vue'
import SiteLayout from '../components/SiteLayout.vue'

defineProps<LandingProps>()
</script>

<template>
  <SiteLayout>
    <LandingSections v-bind="$props" />
  </SiteLayout>
</template>
