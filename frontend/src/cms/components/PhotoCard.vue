<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3'
import type { Photo } from '../model'
import { useUnsavedGuard } from '../unsaved'
import { askDelete } from './ui/ask-confirm'
import HtmlEditor from './HtmlEditor.vue'
import UiButton from './ui/UiButton.vue'
import UiCard from './ui/UiCard.vue'

const { photo } = defineProps<{ photo: Photo }>()
const form = useForm({ text: photo.text })
useUnsavedGuard(() => form.isDirty)

function save(): void {
  form.post(photo.updatePath, {
    preserveScroll: true,
    onSuccess: () => {
      form.defaults()
    },
  })
}

async function remove(): Promise<void> {
  const confirmed = await askDelete('Foto', 'De foto en de tekst erbij verdwijnen van de site.')
  if (confirmed) router.delete(photo.destroyPath, { preserveScroll: true })
}
</script>

<template>
  <UiCard title="Foto bij dit project">
    <template #actions>
      <UiButton variant="primary" :busy="form.processing" @click="save">Bijwerken</UiButton>
      <UiButton variant="danger" @click="remove">Verwijderen</UiButton>
    </template>
    <div class="photo">
      <a :href="photo.image" target="_blank" rel="noopener"
        ><img :src="photo.image" alt="Foto bij dit project"
      /></a>
      <HtmlEditor :id="`photo-${photo.id}`" v-model="form.text" label="Tekst bij de foto" />
    </div>
    <p v-if="form.errors.text" class="field-error" role="alert">{{ form.errors.text }}</p>
  </UiCard>
</template>

<style scoped>
.photo {
  display: grid;
  grid-template-columns: 220px minmax(0, 1fr);
  gap: 16px;
  align-items: start;
}

img {
  display: block;
  width: 100%;
  border-radius: var(--radius-sm);
}

@media (max-width: 800px) {
  .photo {
    grid-template-columns: minmax(0, 1fr);
  }

  img {
    max-width: 220px;
  }
}
</style>
