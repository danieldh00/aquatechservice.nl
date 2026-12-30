<script setup lang="ts">
import { useEdit } from '../site/edit-context'

/** The image of a block; the page builder shows a place to click when there is none yet. */
defineProps<{ src: string; alt: string; path: string }>()
const edit = useEdit()
</script>

<template>
  <img v-if="src" :src="src" :alt="alt" v-bind="edit.picture(path)" />
  <div v-else-if="edit.on" class="edit-no-picture" v-bind="edit.picture(path)">
    Klik om een afbeelding te kiezen
  </div>
</template>
