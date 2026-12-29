<script setup lang="ts">
import { useEdit } from '../site/edit-context'
import type { Link, RichText } from '../site/model'
import BlockImage from './BlockImage.vue'
import RichHtml from './RichHtml.vue'

/** A photo on the left that overlaps a coloured block with text on the right. */
defineProps<{
  subtitle: string
  title: string
  text: RichText
  image: string
  alt: string
  /** Null for none. */
  button: Link | null
}>()

const edit = useEdit()
</script>

<template>
  <div class="home_about">
    <div class="home_about_inner">
      <div class="left">
        <BlockImage :src="image" :alt="alt" path="image" />
      </div>
      <div class="right">
        <div class="text">
          <h5 v-bind="edit.text('subtitle', 'Kleine kop')">{{ subtitle }}</h5>
          <h1 v-bind="edit.text('title', 'Kop')">{{ title }}</h1>
          <RichHtml :text="text" />
          <template v-if="button">
            <br />
            <a :href="button.path" class="btn" v-bind="edit.text('button', 'Knop')">{{
              button.label
            }}</a>
          </template>
        </div>
      </div>
    </div>
  </div>
</template>
