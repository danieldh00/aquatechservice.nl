<script setup lang="ts">
import { inject, ref } from 'vue'
import UiButton from '../components/ui/UiButton.vue'
import { EDITOR_KEY } from './editor-key'
import ImageDialog from './ImageDialog.vue'
import { imageUrl } from './shown'

/** The chosen image of a block, with a button to choose another one. */
defineProps<{ modelValue: string; label: string }>()
const emit = defineEmits<{ 'update:modelValue': [path: string] }>()

const editor = inject(EDITOR_KEY)
if (editor === undefined) throw new Error('ImagePicker stands outside the page builder')
const { images, uploadPath } = editor

const choosing = ref(false)
</script>

<template>
  <span class="sc-picker">
    <img v-if="modelValue" class="sc-thumb" :src="imageUrl(modelValue)" alt="" />
    <UiButton @click="choosing = true">{{
      modelValue ? 'Andere afbeelding…' : 'Afbeelding kiezen…'
    }}</UiButton>
    <UiButton v-if="modelValue" variant="ghost" @click="emit('update:modelValue', '')"
      >Weghalen</UiButton
    >
    <ImageDialog
      v-if="choosing"
      v-model:images="images"
      :upload-path="uploadPath"
      :title="label"
      @close="choosing = false"
      @choose="emit('update:modelValue', $event)"
    />
  </span>
</template>
