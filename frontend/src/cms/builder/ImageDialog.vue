<script setup lang="ts">
import { computed, ref, useTemplateRef } from 'vue'
import UiButton from '../components/ui/UiButton.vue'
import UiDialog from '../components/ui/UiDialog.vue'
import { ApiError, uploadImage } from './api'
import { imageUrl, nameOf } from './shown'

/** All images of the site to choose from, and uploading a new one; it is added to the list. */
const props = defineProps<{ title: string; uploadPath: string }>()
/** Paths inside /storage/, newest first. */
const images = defineModel<string[]>('images', { required: true })
const emit = defineEmits<{ choose: [path: string]; close: [] }>()

const search = ref('')
const uploading = ref(false)
const error = ref('')
const input = useTemplateRef<HTMLInputElement>('input')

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
    const path = await uploadImage(props.uploadPath, file)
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

<style scoped>
.live-images-bar {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}

.live-images-bar .input {
  flex: 1;
  min-width: 160px;
}

.live-images {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(140px, 1fr));
  gap: 10px;
  max-height: 55vh;
  overflow-y: auto;
}

.live-image {
  display: grid;
  gap: 4px;
  align-content: start;
  min-width: 0;
  padding: 4px;
  border: 2px solid var(--color-border);
  border-radius: 8px;
  background: var(--color-surface);
  color: inherit;
  font: inherit;
  font-size: 0.75rem;
  cursor: pointer;
}

.live-image:hover {
  border-color: var(--at-teal);
}

.live-image img {
  width: 100%;
  height: 100px;
  border-radius: 4px;
  object-fit: cover;
}

.live-image span {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}
</style>
