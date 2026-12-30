<script setup lang="ts">
import { onBeforeUnmount, watch } from 'vue'
import { useForm } from '@inertiajs/vue3'
import type { PhotoPage } from '../model'
import UiButton from './ui/UiButton.vue'
import UiField from './ui/UiField.vue'
import UiInput from './ui/UiInput.vue'

/** The alt text of a photo in the texts of one page. */
const props = defineProps<{ path: string; page: PhotoPage; savePath: string }>()
const form = useForm({ key: props.page.key, path: props.path, alt: props.page.alt ?? '' })
/** The screen asks once, for all photos, before unsaved texts are lost. */
const emit = defineEmits<{ dirty: [dirty: boolean] }>()
watch(
  () => form.isDirty,
  (dirty) => {
    emit('dirty', dirty)
  },
)
onBeforeUnmount(() => {
  emit('dirty', false)
})

function save(): void {
  form.post(props.savePath, {
    preserveScroll: true,
    onSuccess: () => {
      form.defaults()
    },
  })
}
</script>

<template>
  <form @submit.prevent="save">
    <UiField
      v-slot="{ id, describedBy, invalid }"
      label="Alt-tekst"
      :error="form.errors.alt ?? form.errors.path ?? form.errors.key"
    >
      <UiInput
        :id="id"
        v-model="form.alt"
        placeholder="Beschrijf kort wat je ziet"
        :described-by="describedBy"
        :invalid="invalid"
      />
    </UiField>
    <UiButton
      v-if="form.isDirty"
      type="submit"
      variant="primary"
      :busy="form.processing"
      :aria-label="`Alt-tekst opslaan voor ${page.label}`"
      >Opslaan</UiButton
    >
  </form>
</template>

<style scoped>
form {
  display: grid;
  gap: 6px;
  justify-items: start;
}

form > :first-child {
  width: 100%;
}
</style>
