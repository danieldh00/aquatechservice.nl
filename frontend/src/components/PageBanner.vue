<script setup lang="ts">
import type { Banner, Link } from '../site/model'
import { photoBackground } from '../site/background'
import { useEdit } from '../site/edit-context'

defineProps<{
  banner: Banner
  /** The page between Home and this one in the breadcrumb. */
  parent?: Link
}>()

const edit = useEdit()
</script>

<template>
  <div
    class="page_banner"
    v-bind="edit.picture('image')"
    :style="photoBackground(banner.image, 'to right, #242422, rgba(0, 0, 0, 0)')"
  >
    <div class="page_banner_inner animate__animated animate__fadeIn">
      <p>
        <a href="/">Home</a>
        &nbsp; / &nbsp;
        <template v-if="parent">
          <a :href="parent.path">{{ parent.label }}</a>
          &nbsp; / &nbsp;
        </template>
        <a href="" class="active">{{ banner.title }}</a>
      </p>
      <h1 v-bind="edit.text('title', 'Kop')">{{ banner.title }}</h1>
    </div>
  </div>
</template>
