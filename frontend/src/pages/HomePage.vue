<script setup lang="ts">
import type { LandingProps, Tile } from '../site/model'
import LandingSections from '../components/LandingSections.vue'
import ProjectSlider from '../components/ProjectSlider.vue'
import SiteLayout from '../components/SiteLayout.vue'

const { projects, ...landing } = defineProps<LandingProps & { projects: Tile[] }>()
</script>

<template>
  <SiteLayout>
    <LandingSections v-bind="landing">
      <ProjectSlider :projects="projects" />
    </LandingSections>
  </SiteLayout>
</template>
