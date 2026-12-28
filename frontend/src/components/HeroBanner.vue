<script setup lang="ts">
import { useTemplateRef } from 'vue'
import type { LandingProps } from '../site/model'
import { photoBackground } from '../site/background'
import { useSlider } from '../site/slider'
import ActionButton from './ActionButton.vue'
import RichHtml from './RichHtml.vue'

defineProps<{ hero: LandingProps['hero'] }>()

useSlider(useTemplateRef<HTMLElement>('slider'), { slidesToShow: 1, arrows: false })
</script>

<template>
  <div class="banner">
    <div class="banner_inner">
      <div
        class="left"
        :style="photoBackground(hero.image, 'to right, rgb(0,0,0), rgba(0, 0, 0, 0)')"
      >
        <h1 class="animate__animated animate__fadeInUp">{{ hero.title }}</h1>
        <RichHtml :text="hero.text" />
        <ActionButton to="/contact" animation="animate__fadeInUp">Contact opnemen</ActionButton>
      </div>
      <div ref="slider" class="right_slider animate__animated animate__fadeIn">
        <div
          v-for="slide in hero.slides"
          :key="slide"
          class="right"
          :style="photoBackground(slide)"
        ></div>
      </div>
    </div>
  </div>
</template>
