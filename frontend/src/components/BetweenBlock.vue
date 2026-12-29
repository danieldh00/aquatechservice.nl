<script setup lang="ts">
import type { LandingProps, Link } from '../site/model'
import { photoBackground } from '../site/background'
import { useEdit } from '../site/edit-context'
import ActionButton from './ActionButton.vue'
import RichHtml from './RichHtml.vue'

const { button = { path: '/contact', label: 'Meer informatie?' } } = defineProps<{
  between: LandingProps['between']
  /** Null for none. */
  button?: Link | null
}>()
const edit = useEdit()
</script>

<template>
  <div
    class="between_block"
    v-bind="edit.picture('image')"
    :style="photoBackground(between.image, 'to bottom, rgb(0,0,0), rgba(0, 0, 0, 0)')"
  >
    <div class="between_block_inner">
      <h1 v-bind="edit.text('title', 'Kop')">{{ between.title }}</h1>
      <RichHtml :text="between.text" />
      <ActionButton v-if="button" :to="button.path" v-bind="edit.text('button', 'Knop')">{{
        button.label
      }}</ActionButton>
    </div>
  </div>
</template>
