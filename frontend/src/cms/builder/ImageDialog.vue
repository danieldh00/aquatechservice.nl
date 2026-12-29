<script setup lang="ts">
import { computed, inject, ref, useTemplateRef } from 'vue'
import UiButton from '../components/ui/UiButton.vue'
import UiDialog from '../components/ui/UiDialog.vue'
import { ApiError, uploadImage } from './api'
import { EDITOR_KEY } from './editor-key'
import { imageUrl } from './shown'

/** All images of the site to choose from, and uploading a new one. */
defineProps<{ title: string }>()
const emit = defineEmits<{ choose: [path: string]; close: [] }>()

const editor = inject(EDITOR_KEY)
if (editor === undefined) throw new Error('ImageDialog stands outside the page builder')
const { images, uploadPath } = editor

const search = ref('')
const uploading = ref(false)
const error = ref('')
const input = useTemplateRef<HTMLInputElement>('input')

/** Without the folder and the times that the old site put in front. */
const nameOf = (path: string): string => path.replace(/^images\/(?:\d{9,}_)*/, '')
const found = computed(() => {
  const words = search.value.toLowerCase().split(/\s+/)
  return images.value.filter((path) => {
    const name = nameOf(path).toLowerCase()
    return words.every((word) => name.includes(word))
  })
})

function choose(path: string): void {
  emit('choose', path)
  emit('close')
}

async function upload(): Promise<void> {
  const field = input.value
  const file = field?.files?.[0]
  if (!field || !file || uploading.value) return
  uploading.value = true
  error.value = ''
  try {
    const path = await uploadImage(uploadPath, file)
    images.value = [path, ...images.value]
    choose(path)
  } catch (problem) {
    error.value = problem instanceof ApiError ? problem.message : 'Uploaden is mislukt.'
  } finally {
    uploading.value = false
    field.value = ''
  }
}
</script>

<template>
  <UiDialog open wide :title="title" @update:open="emit('close')">
    <div class="live-images-bar">
      <input
        v-model="search"
        class="input"
        type="search"
        placeholder="Zoek op naam"
        aria-label="Zoek op naam"
      />
      <UiButton variant="primary" :busy="uploading" @click="input?.click()"
        >Uploaden vanaf je computer…</UiButton
      >
      <input
        ref="input"
        type="file"
        accept="image/jpeg,image/png,image/webp,image/gif"
        hidden
        @change="upload"
      />
    </div>
    <p v-if="error" class="field-error" role="alert">{{ error }}</p>
    <div class="live-images">
      <button
        v-for="path in found"
        :key="path"
        type="button"
        class="live-image"
        :title="nameOf(path)"
        @click="choose(path)"
      >
        <img :src="imageUrl(path)" :alt="nameOf(path)" loading="lazy" />
        <span>{{ nameOf(path) }}</span>
      </button>
    </div>
    <p v-if="found.length === 0">Geen afbeelding gevonden.</p>
    <template #actions>
      <UiButton @click="emit('close')">Annuleren</UiButton>
    </template>
  </UiDialog>
</template>
