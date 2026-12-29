<script setup lang="ts">
import { useTemplateRef } from 'vue'
import type { LandingProps, Link } from '../site/model'
import { photoBackground } from '../site/background'
import { useEdit } from '../site/edit-context'
import { useSlider } from '../site/slider'
import ActionButton from './ActionButton.vue'
import RichHtml from './RichHtml.vue'

const { button = { path: '/contact', label: 'Contact opnemen' } } = defineProps<{
  hero: LandingProps['hero']
  /** Null for none. */
  button?: Link | null
}>()
const edit = useEdit()

useSlider(useTemplateRef<HTMLElement>('slider'), { slidesToShow: 1, arrows: false })
</script>

<template>
  <div class="banner">
    <div class="banner_inner">
      <div
        class="left"
        v-bind="edit.picture('image')"
        :style="photoBackground(hero.image, 'to right, rgb(0,0,0), rgba(0, 0, 0, 0)')"
      >
        <h1 class="animate__animated animate__fadeInUp" v-bind="edit.text('title', 'Kop')">
          {{ hero.title }}
        </h1>
        <RichHtml :text="hero.text" />
        <ActionButton
          v-if="button"
          :to="button.path"
          animation="animate__fadeInUp"
          v-bind="edit.text('button', 'Knop')"
          >{{ button.label }}</ActionButton
        >
      </div>
      <div ref="slider" class="right_slider animate__animated animate__fadeIn">
        <div
          v-for="(slide, index) in hero.slides"
          :key="index"
          class="right"
          v-bind="edit.picture(`items.${index}.image`)"
          :style="photoBackground(slide)"
        ></div>
      </div>
    </div>
  </div>
</template>
