<script setup lang="ts">
import { useTemplateRef } from 'vue'
import type { Review } from '../site/model'
import { useEdit } from '../site/edit-context'
import { useSlider } from '../site/slider'
import SectionTitle from './SectionTitle.vue'

const { title = 'Tevreden klanten' } = defineProps<{ reviews: Review[]; title?: string }>()
const edit = useEdit()

useSlider(useTemplateRef<HTMLElement>('slider'), {
  slidesToShow: 1,
  prevArrow: '.arrow-prev',
  nextArrow: '.arrow-next',
})
</script>

<template>
  <SectionTitle>
    <h1 v-bind="edit.text('title', 'Kop')">{{ title }}</h1>
    <div class="arrows">
      <div class="arrow-prev">
        <i class="fa-solid fa-arrow-left arrow"></i>
      </div>
      <div class="arrow-next">
        <i class="fa-solid fa-arrow-right"></i>
      </div>
    </div>
  </SectionTitle>

  <div class="reviews">
    <div ref="slider" class="reviews_inner">
      <div v-for="(review, index) in reviews" :key="index" class="review">
        <h1>{{ review.text }}</h1>
        <p>{{ review.author }}</p>
      </div>
    </div>
  </div>
</template>
