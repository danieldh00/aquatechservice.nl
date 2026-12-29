<script setup lang="ts">
import type { Intro } from '../site/model'
import { useEdit } from '../site/edit-context'
import RichHtml from './RichHtml.vue'

const { animation = 'animate__fadeInUp' } = defineProps<{ intro: Intro; animation?: string }>()

const edit = useEdit()
</script>

<template>
  <div class="text_block2 animate__animated" :class="animation">
    <div class="text_block2_inner">
      <div class="left">
        <h1><b v-bind="edit.rich('title')" v-html="intro.title"></b></h1>
      </div>
      <div class="right">
        <RichHtml :text="intro.text" />
        <slot />
      </div>
    </div>
  </div>
</template>
