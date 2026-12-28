<script setup lang="ts">
import type { LandingProps } from '../site/model'
import { photoBackground } from '../site/background'
import ActionButton from './ActionButton.vue'
import RichHtml from './RichHtml.vue'

defineProps<{ between: LandingProps['between'] }>()
</script>

<template>
  <div
    class="between_block"
    :style="photoBackground(between.image, 'to bottom, rgb(0,0,0), rgba(0, 0, 0, 0)')"
  >
    <div class="between_block_inner">
      <h1>{{ between.title }}</h1>
      <RichHtml :text="between.text" />
      <ActionButton to="/contact">Meer informatie?</ActionButton>
    </div>
  </div>
</template>
