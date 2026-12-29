<script setup lang="ts">
import { useForm } from '@inertiajs/vue3'
import type { Photo } from '../model'
import { useUnsavedGuard } from '../unsaved'
import HtmlEditor from './HtmlEditor.vue'
import ImageInput from './ImageInput.vue'
import PhotoCard from './PhotoCard.vue'
import UiButton from './ui/UiButton.vue'
import UiCard from './ui/UiCard.vue'
import UiField from './ui/UiField.vue'

/** The photos with a text on the page of a project. Each one is saved by itself, as in the old CMS. */
const { storePath, items } = defineProps<{ storePath: string; items: Photo[] }>()

const form = useForm<{ image: File | null; text: string }>({ image: null, text: '' })
useUnsavedGuard(() => form.isDirty)

function add(): void {
  form.post(storePath, {
    forceFormData: true,
    preserveScroll: true,
    onSuccess: () => {
      form.reset()
    },
  })
}
</script>

<template>
  <PhotoCard v-for="photo in items" :key="photo.id" :photo="photo" />
  <UiCard title="Foto toevoegen">
    <form class="form" @submit.prevent="add">
      <UiField v-slot="field" label="Foto" :error="form.errors.image" required>
        <ImageInput
          :id="field.id"
          v-model="form.image"
          :current="null"
          :described-by="field.describedBy"
          :invalid="field.invalid"
        />
      </UiField>
      <UiField v-slot="field" label="Tekst" :error="form.errors.text">
        <!-- A new editor after saving: it starts empty again. -->
        <HtmlEditor
          :id="field.id"
          :key="items.length"
          v-model="form.text"
          label="Tekst bij de foto"
        />
      </UiField>
      <div>
        <UiButton type="submit" variant="primary" :busy="form.processing">Toevoegen</UiButton>
      </div>
    </form>
  </UiCard>
</template>
