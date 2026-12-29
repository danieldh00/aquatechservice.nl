<script setup lang="ts">
import { useTemplateRef } from 'vue'
import type { Tile } from '../site/model'
import { useEdit } from '../site/edit-context'
import { useSlider } from '../site/slider'
import PhotoTiles from './PhotoTiles.vue'

const { title = 'Bekijk onze projecten!' } = defineProps<{ projects: Tile[]; title?: string }>()
const edit = useEdit()

useSlider(useTemplateRef<HTMLElement>('slider'), {
  slidesToShow: 2,
  responsive: [{ breakpoint: 800, settings: { slidesToShow: 1, slidesToScroll: 1 } }],
})
</script>

<template>
  <div class="contact_banner" style="padding: 0; margin-top: 50px">
    <div class="contact_banner_inner">
      <div class="left">
        <h1 v-bind="edit.text('title', 'Kop')">{{ title }}</h1>
      </div>
    </div>
  </div>

  <div class="service_block" style="padding-top: 0">
    <div ref="slider" class="service_block_inner works_inner">
      <PhotoTiles :tiles="projects" />
    </div>
  </div>
</template>
